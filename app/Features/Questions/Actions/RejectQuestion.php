<?php

declare(strict_types=1);

namespace App\Features\Questions\Actions;

use App\Features\Questions\Models\Question;
use App\Features\Questions\Models\QuestionTranslation;
use App\Features\Users\Models\User;
use App\Features\Versioning\Enums\VersionCommentType;
use App\Features\Versioning\Models\Version;
use App\Features\Versioning\Models\VersionComment;
use App\Features\Versioning\Notifications\SubmissionReviewedNotification;
use App\Shared\Enums\ContentStatus;
use App\Shared\Enums\VersionStatus;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class RejectQuestion
{
    /**
     * Reject a pending question submission with mandatory reviewer feedback and notify its author.
     *
     * @throws AuthorizationException
     * @throws HttpException
     * @throws ModelNotFoundException<Question>
     * @throws ValidationException
     */
    public function handle(
        User $actor,
        Question $question,
        VersionCommentType $commentType,
        string $body,
    ): Question {
        $trimmedBody = trim($body);

        if (! in_array($commentType, [VersionCommentType::ChangeRequest, VersionCommentType::Rejection], true)) {
            throw ValidationException::withMessages([
                'comment_type' => [__('validation.in', ['attribute' => __('validation.attributes.comment_type')])],
            ]);
        }

        if ($trimmedBody === '' || mb_strlen($trimmedBody) < 10) {
            throw ValidationException::withMessages([
                'body' => [__('validation.min.string', ['attribute' => __('validation.attributes.body'), 'min' => 10])],
            ]);
        }

        return DB::transaction(static function () use ($actor, $question, $commentType, $trimmedBody): Question {
            $lockedQuestion = Question::query()
                ->withTrashed()
                ->whereKey($question->id)
                ->lockForUpdate()
                ->first();

            if (! $lockedQuestion instanceof Question || $lockedQuestion->trashed()) {
                throw (new ModelNotFoundException)->setModel(Question::class, [$question->id]);
            }

            Gate::forUser($actor)->authorize('moderate', $lockedQuestion);

            if ($lockedQuestion->status !== ContentStatus::Pending) {
                throw new HttpException(HttpResponse::HTTP_CONFLICT, 'Only pending questions can be rejected.');
            }

            $lockedQuestion->load(['categories', 'tags', 'author']);

            $now = now();

            $lockedQuestion->update([
                'status' => ContentStatus::Rejected,
                'reviewed_by' => $actor->id,
                'reviewed_at' => $now,
            ]);

            $pendingTranslationIds = QuestionTranslation::query()
                ->where('question_id', $lockedQuestion->id)
                ->where('status', ContentStatus::Pending->value)
                ->pluck('id')
                ->all();

            if ($pendingTranslationIds !== []) {
                QuestionTranslation::query()
                    ->whereIn('id', $pendingTranslationIds)
                    ->update([
                        'status' => ContentStatus::Rejected->value,
                        'reviewed_by' => $actor->id,
                        'reviewed_at' => $now,
                    ]);
            }

            $questionVersion = Version::query()
                ->where('versionable_type', $lockedQuestion->getMorphClass())
                ->where('versionable_id', $lockedQuestion->id)
                ->where('status', VersionStatus::Pending->value)
                ->orderByDesc('version_number')
                ->lockForUpdate()
                ->first();

            if ($questionVersion instanceof Version) {
                $questionVersion->update([
                    'status' => VersionStatus::Rejected,
                    'reviewed_by' => $actor->id,
                    'reviewed_at' => $now,
                ]);
            } else {
                $highestVersionNumber = (int) Version::query()
                    ->where('versionable_type', $lockedQuestion->getMorphClass())
                    ->where('versionable_id', $lockedQuestion->id)
                    ->max('version_number');

                /** @var list<int> $categoryIds */
                $categoryIds = $lockedQuestion->categories
                    ->pluck('id')
                    ->map(static fn (mixed $id): int => (int) $id)
                    ->sort()
                    ->values()
                    ->all();

                /** @var list<int> $tagIds */
                $tagIds = $lockedQuestion->tags
                    ->pluck('id')
                    ->map(static fn (mixed $id): int => (int) $id)
                    ->sort()
                    ->values()
                    ->all();

                $questionVersion = Version::query()->create([
                    'versionable_type' => $lockedQuestion->getMorphClass(),
                    'versionable_id' => $lockedQuestion->id,
                    'version_number' => $highestVersionNumber + 1,
                    'base_version_id' => null,
                    'snapshot' => [
                        'category_ids' => $categoryIds,
                        'tag_ids' => $tagIds,
                    ],
                    'status' => VersionStatus::Rejected,
                    'submitted_by' => $lockedQuestion->user_id,
                    'reviewed_by' => $actor->id,
                    'reviewed_at' => $now,
                ]);
            }

            if ($pendingTranslationIds !== []) {
                Version::query()
                    ->where('versionable_type', 'question_translation')
                    ->whereIn('versionable_id', $pendingTranslationIds)
                    ->where('status', VersionStatus::Pending->value)
                    ->update([
                        'status' => VersionStatus::Rejected->value,
                        'reviewed_by' => $actor->id,
                        'reviewed_at' => $now,
                    ]);
            }

            VersionComment::query()->create([
                'version_id' => $questionVersion->id,
                'user_id' => $actor->id,
                'comment_type' => $commentType,
                'body' => $trimmedBody,
            ]);

            $author = $lockedQuestion->author;

            if ($author instanceof User && $author->isActive()) {
                $author->notify(new SubmissionReviewedNotification(
                    versionableType: $lockedQuestion->getMorphClass(),
                    versionableId: $lockedQuestion->id,
                    versionNumber: $questionVersion->version_number,
                    decision: VersionStatus::Rejected,
                    reviewerName: $actor->name,
                    versionId: $questionVersion->id,
                    commentType: $commentType,
                    commentBody: $trimmedBody,
                ));
            }

            $question->setRawAttributes($lockedQuestion->getAttributes(), true);

            return $lockedQuestion;
        });
    }
}
