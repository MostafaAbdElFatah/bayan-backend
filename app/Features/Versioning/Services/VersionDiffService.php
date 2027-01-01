<?php

declare(strict_types=1);

namespace App\Features\Versioning\Services;

use App\Features\Answers\Models\Answer;
use App\Features\Answers\Models\AnswerTranslation;
use App\Features\Answers\Models\ResponseMethodologyStep;
use App\Features\Answers\Models\ResponseMethodologyStepTranslation;
use App\Features\Answers\Services\EnsureAnswerPublishableService;
use App\Features\Versioning\DTOs\VersionDiffData;
use App\Features\Versioning\DTOs\VersionSnapshotSchema;
use App\Features\Versioning\Models\Version;
use App\Shared\Enums\ContentStatus;
use App\Shared\Enums\VersionStatus;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;

/**
 * Computes field-level bilingual snapshot diffs, Q2 stale `base_version_id` conflict flags,
 * soft-delete status, and non-mutating Q5 answer publishability previews (`FR-012`).
 *
 * @phpstan-import-type FieldDiffEntry from VersionDiffData
 */
final class VersionDiffService
{
    public function __construct(
        private readonly EnsureAnswerPublishableService $ensureAnswerPublishable = new EnsureAnswerPublishableService,
    ) {}

    /**
     * Build a complete field-level comparison between a `Version`'s `baseVersion`, `snapshot`, and latest approved state.
     */
    public function compare(Version $version): VersionDiffData
    {
        $baseVersion = $this->resolveBaseVersion($version);
        $latestApprovedVersion = $this->resolveLatestApprovedVersion($version);
        $target = $this->resolveTargetIncludingTrashed($version);

        $baseSnapshot = $baseVersion?->snapshot;
        $proposedSnapshot = $version->snapshot;
        $latestApprovedSnapshot = $latestApprovedVersion?->snapshot;

        $isTargetDeleted = true;
        $answerMissingRequirements = null;

        if ($target instanceof Model && ! VersionSnapshotSchema::isTargetOrAncestorSoftDeleted($target)) {
            $isTargetDeleted = false;
            $answerMissingRequirements = $this->previewAnswerMissingRequirements(
                $target,
                $version->versionable_type,
                $proposedSnapshot,
            );
        }

        $hasBaseConflict = $this->detectBaseConflict($version, $latestApprovedVersion);

        $fieldDiffs = $this->computeFieldDiffs(
            versionableType: $version->versionable_type,
            baseSnapshot: $baseSnapshot,
            proposedSnapshot: $proposedSnapshot,
            latestApprovedSnapshot: $latestApprovedSnapshot,
            hasBaseConflict: $hasBaseConflict,
        );

        return new VersionDiffData(
            versionId: $version->id,
            versionableType: $version->versionable_type,
            versionableId: $version->versionable_id,
            versionNumber: $version->version_number,
            status: $version->status,
            baseVersionId: $version->base_version_id,
            baseVersionNumber: $baseVersion?->version_number,
            latestApprovedVersionId: $latestApprovedVersion?->id,
            latestApprovedVersionNumber: $latestApprovedVersion?->version_number,
            hasBaseConflict: $hasBaseConflict,
            isTargetDeleted: $isTargetDeleted,
            baseSnapshot: $baseSnapshot,
            proposedSnapshot: $proposedSnapshot,
            latestApprovedSnapshot: $latestApprovedSnapshot,
            fieldDiffs: $fieldDiffs,
            answerMissingRequirements: $answerMissingRequirements,
        );
    }

    private function resolveBaseVersion(Version $version): ?Version
    {
        if ($version->base_version_id === null) {
            return null;
        }

        if ($version->relationLoaded('baseVersion')) {
            $loadedBase = $version->getRelation('baseVersion');

            return $loadedBase instanceof Version ? $loadedBase : null;
        }

        return Version::query()->find($version->base_version_id);
    }

    private function resolveLatestApprovedVersion(Version $version): ?Version
    {
        return Version::query()
            ->where('versionable_type', $version->versionable_type)
            ->where('versionable_id', $version->versionable_id)
            ->where('status', VersionStatus::Approved->value)
            ->orderByDesc('version_number')
            ->orderByDesc('id')
            ->first();
    }

    private function resolveTargetIncludingTrashed(Version $version): ?Model
    {
        if (! VersionSnapshotSchema::isSupportedType($version->versionable_type)) {
            return null;
        }

        $modelClass = VersionSnapshotSchema::modelClassFor($version->versionable_type);
        $query = $modelClass::query();

        if ($modelClass::isSoftDeletable()) {
            $query->withoutGlobalScope(SoftDeletingScope::class);
        }

        return $query->find($version->versionable_id);
    }

    private function detectBaseConflict(Version $version, ?Version $latestApprovedVersion): bool
    {
        if ($version->status !== VersionStatus::Pending) {
            return false;
        }

        if ($version->base_version_id === null) {
            return $latestApprovedVersion !== null;
        }

        return $latestApprovedVersion === null
            || $latestApprovedVersion->id !== $version->base_version_id;
    }

    /**
     * @param  array<string, mixed>|null  $baseSnapshot
     * @param  array<string, mixed>  $proposedSnapshot
     * @param  array<string, mixed>|null  $latestApprovedSnapshot
     * @return list<FieldDiffEntry>
     */
    private function computeFieldDiffs(
        string $versionableType,
        ?array $baseSnapshot,
        array $proposedSnapshot,
        ?array $latestApprovedSnapshot,
        bool $hasBaseConflict,
    ): array {
        $canonicalFields = VersionSnapshotSchema::isSupportedType($versionableType)
            ? VersionSnapshotSchema::allowedKeysFor($versionableType)
            : [];

        $discoveredFields = array_values(array_unique([
            ...$canonicalFields,
            ...array_keys($baseSnapshot ?? []),
            ...array_keys($proposedSnapshot),
            ...array_keys($latestApprovedSnapshot ?? []),
        ]));

        $diffs = [];

        foreach ($discoveredFields as $field) {
            $before = $baseSnapshot !== null ? ($baseSnapshot[$field] ?? null) : null;
            $after = $proposedSnapshot[$field] ?? null;
            $currentLive = $latestApprovedSnapshot !== null ? ($latestApprovedSnapshot[$field] ?? null) : $before;

            $changed = $baseSnapshot === null
                ? ($after !== null)
                : ! $this->valuesAreIdentical($before, $after);

            $conflicted = $hasBaseConflict
                && ! $this->valuesAreIdentical($before, $currentLive)
                && ! $this->valuesAreIdentical($currentLive, $after);

            $diffs[] = [
                'field' => $field,
                'before' => $before,
                'after' => $after,
                'current_live' => $currentLive,
                'changed' => $changed,
                'conflicted' => $conflicted,
            ];
        }

        return $diffs;
    }

    private function valuesAreIdentical(mixed $left, mixed $right): bool
    {
        if (is_array($left) && is_array($right)) {
            return $left === $right;
        }

        return $left === $right;
    }

    /**
     * Simulate applying `$proposedSnapshot` in memory on an isolated `Answer` graph to preview Q5 completeness.
     *
     * @param  array<string, mixed>  $proposedSnapshot
     * @return list<string>|null
     */
    private function previewAnswerMissingRequirements(
        Model $target,
        string $versionableType,
        array $proposedSnapshot,
    ): ?array {
        if (! in_array($versionableType, [
            'answer',
            'answer_translation',
            'methodology_step',
            'methodology_step_translation',
        ], true)) {
            return null;
        }

        $answerId = $this->resolveAnswerId($target);

        if ($answerId === null) {
            return null;
        }

        $previewAnswer = Answer::query()
            ->with(['translations', 'methodologySteps.translations'])
            ->find($answerId);

        if (! $previewAnswer instanceof Answer) {
            return null;
        }

        if ($target instanceof AnswerTranslation) {
            /** @var EloquentCollection<int, AnswerTranslation> $translations */
            $translations = $previewAnswer->getRelation('translations');
            $matchingTranslation = $translations->first(
                static fn (AnswerTranslation $item): bool => $item->id === $target->id,
            );

            if ($matchingTranslation instanceof AnswerTranslation) {
                $matchingTranslation->fill([
                    'short_answer' => is_string($proposedSnapshot['short_answer'] ?? null)
                        ? $proposedSnapshot['short_answer']
                        : $matchingTranslation->short_answer,
                    'detailed_answer' => is_string($proposedSnapshot['detailed_answer'] ?? null)
                        ? $proposedSnapshot['detailed_answer']
                        : $matchingTranslation->detailed_answer,
                ]);
            }

            return $this->ensureAnswerPublishable->missingRequirements($previewAnswer, $target->language_id);
        }

        if ($target instanceof ResponseMethodologyStep) {
            /** @var EloquentCollection<int, ResponseMethodologyStep> $steps */
            $steps = $previewAnswer->getRelation('methodologySteps');
            $matchingStep = $steps->first(
                static fn (ResponseMethodologyStep $item): bool => $item->id === $target->id,
            );

            if ($matchingStep instanceof ResponseMethodologyStep) {
                $matchingStep->fill([
                    'methodology_type' => $proposedSnapshot['methodology_type'] ?? $matchingStep->methodology_type,
                    'step_order' => is_int($proposedSnapshot['step_order'] ?? null)
                        ? $proposedSnapshot['step_order']
                        : $matchingStep->step_order,
                ]);
            }

            return $this->ensureAnswerPublishable->missingRequirements($previewAnswer);
        }

        if ($target instanceof ResponseMethodologyStepTranslation) {
            /** @var EloquentCollection<int, ResponseMethodologyStep> $steps */
            $steps = $previewAnswer->getRelation('methodologySteps');

            foreach ($steps as $step) {
                /** @var EloquentCollection<int, ResponseMethodologyStepTranslation> $stepTranslations */
                $stepTranslations = $step->getRelation('translations');
                $matchingStepTranslation = $stepTranslations->first(
                    static fn (ResponseMethodologyStepTranslation $item): bool => $item->id === $target->id,
                );

                if ($matchingStepTranslation instanceof ResponseMethodologyStepTranslation) {
                    $matchingStepTranslation->fill([
                        'name' => is_string($proposedSnapshot['name'] ?? null)
                            ? $proposedSnapshot['name']
                            : $matchingStepTranslation->name,
                        'description' => is_string($proposedSnapshot['description'] ?? null)
                            ? $proposedSnapshot['description']
                            : $matchingStepTranslation->description,
                    ]);
                    break;
                }
            }

            /** @var EloquentCollection<int, AnswerTranslation> $answerTranslations */
            $answerTranslations = $previewAnswer->getRelation('translations');
            $hasApprovedAnswerInLanguage = $answerTranslations->contains(
                static fn (AnswerTranslation $item): bool => $item->language_id === $target->language_id
                    && $item->status === ContentStatus::Approved,
            );

            return $hasApprovedAnswerInLanguage
                ? $this->ensureAnswerPublishable->missingRequirements($previewAnswer, $target->language_id)
                : ($previewAnswer->status === ContentStatus::Approved
                    ? $this->ensureAnswerPublishable->missingRequirements($previewAnswer)
                    : []);
        }

        return $this->ensureAnswerPublishable->missingRequirements($previewAnswer);
    }

    private function resolveAnswerId(Model $target): ?int
    {
        if ($target instanceof Answer) {
            return $target->id;
        }

        if ($target instanceof AnswerTranslation || $target instanceof ResponseMethodologyStep) {
            return $target->answer_id;
        }

        if ($target instanceof ResponseMethodologyStepTranslation) {
            $step = ResponseMethodologyStep::query()->find($target->step_id);

            return $step?->answer_id;
        }

        return null;
    }
}
