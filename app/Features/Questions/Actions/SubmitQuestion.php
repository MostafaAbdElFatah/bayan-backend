<?php

declare(strict_types=1);

namespace App\Features\Questions\Actions;

use App\Features\Questions\Models\Question;
use App\Features\Questions\Models\QuestionTranslation;
use App\Features\Questions\Services\QuestionLanguageDetectorService;
use App\Features\Users\Models\User;
use App\Features\Versioning\Models\Version;
use App\Features\Versioning\Notifications\SubmissionQueuedForReviewNotification;
use App\Shared\Enums\ContentStatus;
use App\Shared\Enums\VersionStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;

final class SubmitQuestion
{
    public function __construct(
        private readonly QuestionLanguageDetectorService $languageDetector = new QuestionLanguageDetectorService,
    ) {}

    /**
     * Persist a newly submitted question, its initial localized translation, taxonomy links, and Version #1 audit snapshots.
     *
     * Regular contributors submit only `title` and `body`: `language_id` is detected dynamically from the inquiry text
     * (falling back to `$fallbackLanguageId` and the platform default language), while `category_ids` and `tag_ids`
     * remain empty for editorial assignment during review. Actors holding `questions.moderate` or `questions.publish`
     * may assign `category_ids`, `tag_ids`, and an explicit `language_id` override (or omit `language_id` for auto-detection).
     * Actors holding `questions.publish` who pass `publish_immediately = true` publish directly as `approved`.
     *
     * @param  array{
     *     language_id?: int|null,
     *     title: string,
     *     body: string,
     *     category_ids?: array<int, int|string>,
     *     tag_ids?: array<int, int|string>,
     *     publish_immediately?: bool,
     * }  $attributes
     */
    public function handle(User $actor, array $attributes, ?int $fallbackLanguageId = null): Question
    {
        $canPublishImmediately = Gate::forUser($actor)->allows('publish', Question::class);
        $canAssignEditorialMetadata = $canPublishImmediately
            || Gate::forUser($actor)->allows('moderate', Question::class);

        $shouldPublishImmediately = ($attributes['publish_immediately'] ?? false) === true
            && $canPublishImmediately;

        $contentStatus = $shouldPublishImmediately ? ContentStatus::Approved : ContentStatus::Pending;
        $versionStatus = $shouldPublishImmediately ? VersionStatus::Approved : VersionStatus::Pending;
        $reviewedBy = $shouldPublishImmediately ? $actor->id : null;
        $reviewedAt = $shouldPublishImmediately ? now() : null;

        $title = $attributes['title'];
        $body = $attributes['body'];

        $explicitLanguageId = $canAssignEditorialMetadata && isset($attributes['language_id'])
            ? (int) $attributes['language_id']
            : null;
        $languageId = ($explicitLanguageId !== null && $explicitLanguageId > 0)
            ? $explicitLanguageId
            : $this->languageDetector->resolveLanguageId($title, $body, $fallbackLanguageId);

        $categoryIds = $canAssignEditorialMetadata
            ? $this->normalizeIds($attributes['category_ids'] ?? [])
            : [];
        $tagIds = $canAssignEditorialMetadata
            ? $this->normalizeIds($attributes['tag_ids'] ?? [])
            : [];

        return DB::transaction(static function () use (
            $actor,
            $shouldPublishImmediately,
            $contentStatus,
            $versionStatus,
            $reviewedBy,
            $reviewedAt,
            $languageId,
            $title,
            $body,
            $categoryIds,
            $tagIds,
        ): Question {
            $question = Question::query()->create([
                'user_id' => $actor->id,
                'status' => $contentStatus,
                'reviewed_by' => $reviewedBy,
                'reviewed_at' => $reviewedAt,
            ]);

            $translation = QuestionTranslation::query()->create([
                'question_id' => $question->id,
                'language_id' => $languageId,
                'title' => $title,
                'body' => $body,
                'status' => $contentStatus,
                'translated_by' => $actor->id,
                'reviewed_by' => $reviewedBy,
                'reviewed_at' => $reviewedAt,
            ]);

            if ($categoryIds !== []) {
                $question->categories()->sync($categoryIds);
            }

            if ($tagIds !== []) {
                $question->tags()->sync($tagIds);
            }

            $questionVersion = Version::query()->create([
                'versionable_type' => $question->getMorphClass(),
                'versionable_id' => $question->id,
                'version_number' => 1,
                'base_version_id' => null,
                'snapshot' => [
                    'category_ids' => $categoryIds,
                    'tag_ids' => $tagIds,
                ],
                'status' => $versionStatus,
                'submitted_by' => $actor->id,
                'reviewed_by' => $reviewedBy,
                'reviewed_at' => $reviewedAt,
            ]);

            Version::query()->create([
                'versionable_type' => $translation->getMorphClass(),
                'versionable_id' => $translation->id,
                'version_number' => 1,
                'base_version_id' => null,
                'snapshot' => [
                    'language_id' => $languageId,
                    'title' => $title,
                    'body' => $body,
                ],
                'status' => $versionStatus,
                'submitted_by' => $actor->id,
                'reviewed_by' => $reviewedBy,
                'reviewed_at' => $reviewedAt,
            ]);

            if (! $shouldPublishImmediately) {
                $recipients = SubmissionQueuedForReviewNotification::resolveRecipients(
                    $question->getMorphClass(),
                    $actor->id,
                );

                if ($recipients->isNotEmpty()) {
                    Notification::send(
                        $recipients,
                        new SubmissionQueuedForReviewNotification(
                            versionableType: $question->getMorphClass(),
                            versionableId: $question->id,
                            versionNumber: 1,
                            submittedByName: $actor->name,
                            versionId: $questionVersion->id,
                            summary: $title,
                        ),
                    );
                }
            }

            $question->setRelation('author', $actor);

            return $question;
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
