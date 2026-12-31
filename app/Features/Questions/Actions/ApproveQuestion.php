<?php

declare(strict_types=1);

namespace App\Features\Questions\Actions;

use App\Features\Questions\Models\Question;
use App\Features\Questions\Models\QuestionTranslation;
use App\Features\Users\Models\User;
use App\Features\Versioning\Models\Version;
use App\Features\Versioning\Notifications\SubmissionReviewedNotification;
use App\Shared\Enums\ContentStatus;
use App\Shared\Enums\VersionStatus;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class ApproveQuestion
{
    /**
     * Approve a pending question submission, optionally applying reviewer-assigned taxonomy and language overrides.
     *
     * @param  array{
     *     category_ids?: array<int, int|string>,
     *     tag_ids?: array<int, int|string>,
     *     language_id?: int|string|null,
     * }  $attributes
     *
     * @throws AuthorizationException
     * @throws HttpException
     * @throws ModelNotFoundException<Question>
     */
    public function handle(User $actor, Question $question, array $attributes = []): Question
    {
        $hasCategoryIds = array_key_exists('category_ids', $attributes);
        $hasTagIds = array_key_exists('tag_ids', $attributes);
        $categoryIds = $hasCategoryIds ? $this->normalizeIds($attributes['category_ids']) : null;
        $tagIds = $hasTagIds ? $this->normalizeIds($attributes['tag_ids']) : null;
        $overrideLanguageId = isset($attributes['language_id']) && (int) $attributes['language_id'] > 0
            ? (int) $attributes['language_id']
            : null;

        return DB::transaction(static function () use (
            $actor,
            $question,
            $categoryIds,
            $tagIds,
            $overrideLanguageId,
        ): Question {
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
                throw new HttpException(HttpResponse::HTTP_CONFLICT, 'Only pending questions can be approved.');
            }

            $now = now();

            if ($categoryIds !== null) {
                $lockedQuestion->categories()->sync($categoryIds);
            }

            if ($tagIds !== null) {
                $lockedQuestion->tags()->sync($tagIds);
            }

            $pendingTranslations = QuestionTranslation::query()
                ->where('question_id', $lockedQuestion->id)
                ->where('status', ContentStatus::Pending->value)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $overriddenTranslationId = null;

            if ($overrideLanguageId !== null && $pendingTranslations->isNotEmpty()) {
                $initialTranslation = $pendingTranslations->first();

                if ($initialTranslation->language_id !== $overrideLanguageId) {
                    $duplicateExists = QuestionTranslation::query()
                        ->where('question_id', $lockedQuestion->id)
                        ->where('language_id', $overrideLanguageId)
                        ->whereKeyNot($initialTranslation->id)
                        ->exists();

                    if ($duplicateExists) {
                        throw new HttpException(
                            HttpResponse::HTTP_CONFLICT,
                            'A translation for the target language already exists on this question.',
                        );
                    }

                    $initialTranslation->update([
                        'language_id' => $overrideLanguageId,
                    ]);

                    $overriddenTranslationId = $initialTranslation->id;
                }
            }

            $lockedQuestion->update([
                'status' => ContentStatus::Approved,
                'reviewed_by' => $actor->id,
                'reviewed_at' => $now,
            ]);

            $pendingTranslationIds = $pendingTranslations->pluck('id')->all();

            if ($pendingTranslationIds !== []) {
                QuestionTranslation::query()
                    ->whereIn('id', $pendingTranslationIds)
                    ->update([
                        'status' => ContentStatus::Approved->value,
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
                $versionUpdates = [
                    'status' => VersionStatus::Approved,
                    'reviewed_by' => $actor->id,
                    'reviewed_at' => $now,
                ];

                if ($categoryIds !== null || $tagIds !== null) {
                    $snapshot = $questionVersion->snapshot;

                    if ($categoryIds !== null) {
                        $snapshot['category_ids'] = $categoryIds;
                    }

                    if ($tagIds !== null) {
                        $snapshot['tag_ids'] = $tagIds;
                    }

                    $versionUpdates['snapshot'] = $snapshot;
                }

                $questionVersion->update($versionUpdates);
            }

            if ($pendingTranslationIds !== []) {
                if ($overriddenTranslationId !== null) {
                    $overriddenVersion = Version::query()
                        ->where('versionable_type', 'question_translation')
                        ->where('versionable_id', $overriddenTranslationId)
                        ->where('status', VersionStatus::Pending->value)
                        ->orderByDesc('version_number')
                        ->lockForUpdate()
                        ->first();

                    if ($overriddenVersion instanceof Version) {
                        $translationSnapshot = $overriddenVersion->snapshot;
                        $translationSnapshot['language_id'] = $overrideLanguageId;

                        $overriddenVersion->update([
                            'snapshot' => $translationSnapshot,
                            'status' => VersionStatus::Approved,
                            'reviewed_by' => $actor->id,
                            'reviewed_at' => $now,
                        ]);
                    }
                }

                Version::query()
                    ->where('versionable_type', 'question_translation')
                    ->whereIn('versionable_id', $pendingTranslationIds)
                    ->where('status', VersionStatus::Pending->value)
                    ->update([
                        'status' => VersionStatus::Approved->value,
                        'reviewed_by' => $actor->id,
                        'reviewed_at' => $now,
                    ]);
            }

            $author = $lockedQuestion->author;

            if ($author instanceof User && $author->isActive()) {
                $author->notify(new SubmissionReviewedNotification(
                    versionableType: $lockedQuestion->getMorphClass(),
                    versionableId: $lockedQuestion->id,
                    versionNumber: $questionVersion !== null ? $questionVersion->version_number : 1,
                    decision: VersionStatus::Approved,
                    reviewerName: $actor->name,
                    versionId: $questionVersion?->id,
                ));
            }

            $question->setRawAttributes($lockedQuestion->getAttributes(), true);

            return $lockedQuestion->load(['author', 'translations', 'categories', 'tags']);
        });
    }

    /**
     * Normalize a list of numeric identifiers into sorted unique positive integers.
     *
     * @param  array<int, int|string>  $ids
     * @return list<int>
     */
    private function normalizeIds(array $ids): array
    {
        $normalized = [];

        foreach ($ids as $id) {
            $parsed = (int) $id;

            if ($parsed > 0) {
                $normalized[$parsed] = $parsed;
            }
        }

        $values = array_values($normalized);
        sort($values);

        return $values;
    }
}
