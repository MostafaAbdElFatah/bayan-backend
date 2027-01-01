<?php

declare(strict_types=1);

namespace App\Features\Versioning\DTOs;

use App\Shared\Enums\VersionStatus;

/**
 * Immutable side-by-side comparison payload for Editorial Diff Studio (`FR-012`, Q2, Q5).
 *
 * @phpstan-type FieldDiffEntry array{
 *     field: string,
 *     before: mixed,
 *     after: mixed,
 *     current_live: mixed,
 *     changed: bool,
 *     conflicted: bool,
 * }
 */
final readonly class VersionDiffData
{
    /**
     * @param  array<string, mixed>|null  $baseSnapshot
     * @param  array<string, mixed>  $proposedSnapshot
     * @param  array<string, mixed>|null  $latestApprovedSnapshot
     * @param  list<FieldDiffEntry>  $fieldDiffs
     * @param  list<string>|null  $answerMissingRequirements
     */
    public function __construct(
        public int $versionId,
        public string $versionableType,
        public int $versionableId,
        public int $versionNumber,
        public VersionStatus $status,
        public ?int $baseVersionId,
        public ?int $baseVersionNumber,
        public ?int $latestApprovedVersionId,
        public ?int $latestApprovedVersionNumber,
        public bool $hasBaseConflict,
        public bool $isTargetDeleted,
        public ?array $baseSnapshot,
        public array $proposedSnapshot,
        public ?array $latestApprovedSnapshot,
        public array $fieldDiffs,
        public ?array $answerMissingRequirements = null,
    ) {}
}
