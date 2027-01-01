<?php

declare(strict_types=1);

namespace App\Features\Versioning\Services;

use App\Features\Answers\Models\Answer;
use App\Features\Answers\Models\AnswerTranslation;
use App\Features\Answers\Models\ResponseMethodologyStep;
use App\Features\Answers\Models\ResponseMethodologyStepTranslation;
use App\Features\Categories\Models\CategoryTranslation;
use App\Features\Comments\Models\Comment;
use App\Features\Questions\Models\Question;
use App\Features\Questions\Models\QuestionTranslation;
use App\Features\Tags\Models\TagTranslation;
use App\Features\Users\Models\User;
use App\Features\Versioning\DTOs\VersionSnapshotSchema;
use App\Features\Versioning\Models\Version;
use App\Shared\Enums\VersionStatus;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\Gate;

/**
 * Cohesive read service resolving permission-scoped revision history lineages for both API v1 and Inertia views.
 */
final class VersionHistoryService
{
    /**
     * Resolve a versionable target model and enforce `VersionPolicy::viewHistory`, aborting 404 when unauthorized.
     */
    public function resolveAuthorizedTarget(?User $viewer, string $versionableType, int $versionableId): Model
    {
        if (! VersionSnapshotSchema::isSupportedType($versionableType)) {
            abort(404);
        }

        $modelClass = VersionSnapshotSchema::modelClassFor($versionableType);
        $targetQuery = $modelClass::query();

        if ($modelClass::isSoftDeletable()) {
            $targetQuery->withoutGlobalScope(SoftDeletingScope::class);
        }

        $target = $targetQuery->find($versionableId);

        abort_if(! $target instanceof Model, 404);
        abort_unless(Gate::forUser($viewer)->allows('viewHistory', [Version::class, $target]), 404);

        return $target;
    }

    /**
     * Paginate visible `Version` revisions for `$target` according to the viewer's ownership and moderation scope (`FR-015`).
     *
     * @return LengthAwarePaginator<int, Version>
     */
    public function paginateVisibleHistory(?User $viewer, Model $target, int $perPage): LengthAwarePaginator
    {
        $versionableType = $target->getMorphClass();
        $canReviewAll = $viewer !== null
            && Gate::forUser($viewer)->allows('review', [Version::class, $versionableType]);

        $query = Version::query()
            ->where('versionable_type', $versionableType)
            ->where('versionable_id', $target->getKey())
            ->with([
                'submitter:id,name',
                'reviewer:id,name',
                'comments' => static function (HasMany $commentQuery): void {
                    $commentQuery
                        ->orderBy('created_at')
                        ->orderBy('id')
                        ->with('author:id,name');
                },
            ]);

        if (! $canReviewAll) {
            if ($viewer !== null && $viewer->isActive()) {
                $query->where(static function (Builder $visibilityQuery) use ($viewer): void {
                    $visibilityQuery
                        ->where('status', VersionStatus::Approved->value)
                        ->orWhere('submitted_by', $viewer->id);
                });
            } else {
                $query->where('status', VersionStatus::Approved->value);
            }
        }

        return $query
            ->orderByDesc('version_number')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Build target context metadata for the Inertia revision timeline header and back-navigation link.
     *
     * @return array{
     *     versionable_type: string,
     *     versionable_id: int,
     *     is_deleted: bool,
     *     question_id: int|null,
     *     label: string|null,
     * }
     */
    public function describeTarget(Model $target): array
    {
        return [
            'versionable_type' => $target->getMorphClass(),
            'versionable_id' => (int) $target->getKey(),
            'is_deleted' => VersionSnapshotSchema::isTargetOrAncestorSoftDeleted($target),
            'question_id' => $this->resolveOwningQuestionId($target),
            'label' => $this->resolveTargetLabel($target),
        ];
    }

    private function resolveOwningQuestionId(Model $target): ?int
    {
        if ($target instanceof Question) {
            return $target->trashed() ? null : $target->id;
        }

        if ($target instanceof QuestionTranslation || $target instanceof Answer || $target instanceof Comment) {
            $question = Question::query()->find($target->question_id);

            return $question?->id;
        }

        if ($target instanceof AnswerTranslation || $target instanceof ResponseMethodologyStep) {
            $answer = Answer::query()->find($target->answer_id);
            $question = $answer !== null ? Question::query()->find($answer->question_id) : null;

            return $question?->id;
        }

        if ($target instanceof ResponseMethodologyStepTranslation) {
            $step = ResponseMethodologyStep::query()->find($target->step_id);
            $answer = $step !== null ? Answer::query()->find($step->answer_id) : null;
            $question = $answer !== null ? Question::query()->find($answer->question_id) : null;

            return $question?->id;
        }

        return null;
    }

    private function resolveTargetLabel(Model $target): ?string
    {
        if ($target instanceof QuestionTranslation) {
            return $target->title;
        }

        if ($target instanceof AnswerTranslation) {
            return $this->truncate($target->short_answer);
        }

        if (
            $target instanceof ResponseMethodologyStepTranslation
            || $target instanceof CategoryTranslation
            || $target instanceof TagTranslation
        ) {
            return $target->name;
        }

        if ($target instanceof Comment) {
            return $this->truncate($target->body);
        }

        return null;
    }

    private function truncate(string $value): string
    {
        return mb_strlen($value) > 120
            ? mb_substr($value, 0, 117).'...'
            : $value;
    }
}
