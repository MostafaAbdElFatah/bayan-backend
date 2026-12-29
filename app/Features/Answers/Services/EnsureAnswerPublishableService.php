<?php

declare(strict_types=1);

namespace App\Features\Answers\Services;

use App\Features\Answers\Enums\MethodologyType;
use App\Features\Answers\Exceptions\UnpublishableAnswerException;
use App\Features\Answers\Models\Answer;
use App\Features\Answers\Models\AnswerTranslation;
use App\Features\Answers\Models\ResponseMethodologyStep;
use App\Features\Answers\Models\ResponseMethodologyStepTranslation;
use Illuminate\Database\Eloquent\Collection;
use ValueError;

/**
 * Enforces the Clarification Q5 Answer Publication Completeness Gate (FR-004, FR-010).
 *
 * An answer is publishable only when at least one target language possesses:
 * 1. A non-blank `short_answer`,
 * 2. A non-blank `detailed_answer`, and
 * 3. At least one valid `ResponseMethodologyStep` (`methodology_type` in 1..7, unique `step_order >= 1`)
 *    with non-blank translated `name` and `description` in that same language (and no half-blank step
 *    translations in that language).
 */
final class EnsureAnswerPublishableService
{
    public const string REQUIREMENT_SHORT_ANSWER = 'short_answer';

    public const string REQUIREMENT_DETAILED_ANSWER = 'detailed_answer';

    public const string REQUIREMENT_METHODOLOGY_STEPS = 'methodology_steps';

    /**
     * Assert that the answer meets publication completeness requirements, throwing HTTP 422 otherwise.
     *
     * @throws UnpublishableAnswerException
     */
    public function ensurePublishable(Answer $answer, ?int $languageId = null): void
    {
        $missingRequirements = $this->missingRequirements($answer, $languageId);

        if ($missingRequirements !== []) {
            $answerKey = $answer->getKey();

            throw new UnpublishableAnswerException(
                missingRequirements: $missingRequirements,
                answerId: is_int($answerKey) ? $answerKey : null,
            );
        }
    }

    /**
     * Determine which publication requirements are missing for the answer (optionally scoped to one language).
     *
     * @return list<string>
     */
    public function missingRequirements(Answer $answer, ?int $languageId = null): array
    {
        $translations = $this->resolveAnswerTranslations($answer);
        $steps = $this->resolveMethodologySteps($answer);

        if ($languageId !== null) {
            $targetTranslation = $translations->first(
                static fn (AnswerTranslation $translation): bool => (int) $translation->language_id === $languageId,
            );

            return $this->evaluateCandidate($targetTranslation, $steps, $languageId);
        }

        if ($translations->isEmpty()) {
            return [
                self::REQUIREMENT_SHORT_ANSWER,
                self::REQUIREMENT_DETAILED_ANSWER,
                self::REQUIREMENT_METHODOLOGY_STEPS,
            ];
        }

        $bestMissing = null;

        foreach ($translations as $translation) {
            $candidateMissing = $this->evaluateCandidate(
                $translation,
                $steps,
                (int) $translation->language_id,
            );

            if ($candidateMissing === []) {
                return [];
            }

            if ($bestMissing === null || count($candidateMissing) < count($bestMissing)) {
                $bestMissing = $candidateMissing;
            }
        }

        return $bestMissing;
    }

    /**
     * Evaluate missing publication requirements for a specific target language and its answer translation.
     *
     * @param  Collection<int, ResponseMethodologyStep>  $steps
     * @return list<string>
     */
    private function evaluateCandidate(
        ?AnswerTranslation $translation,
        Collection $steps,
        int $languageId,
    ): array {
        $missing = [];

        if ($translation === null || $this->isBlank($translation->short_answer)) {
            $missing[] = self::REQUIREMENT_SHORT_ANSWER;
        }

        if ($translation === null || $this->isBlank($translation->detailed_answer)) {
            $missing[] = self::REQUIREMENT_DETAILED_ANSWER;
        }

        if (! $this->hasPublishableStepsForLanguage($steps, $languageId)) {
            $missing[] = self::REQUIREMENT_METHODOLOGY_STEPS;
        }

        return $missing;
    }

    /**
     * Verify structural step invariants (distinct positive step_order, methodology_type 1..7)
     * and confirm >= 1 complete translated step exists for the target language with no blank translations.
     *
     * @param  Collection<int, ResponseMethodologyStep>  $steps
     */
    private function hasPublishableStepsForLanguage(Collection $steps, int $languageId): bool
    {
        if ($steps->isEmpty()) {
            return false;
        }

        /** @var array<int, true> $seenOrders */
        $seenOrders = [];
        $validTranslatedSteps = 0;

        foreach ($steps as $step) {
            $stepOrder = $step->getAttribute('step_order');

            if (! is_int($stepOrder) || $stepOrder < 1 || isset($seenOrders[$stepOrder])) {
                return false;
            }

            if (! $this->hasValidMethodologyType($step)) {
                return false;
            }

            $seenOrders[$stepOrder] = true;

            $stepTranslation = $this->findStepTranslationForLanguage($step, $languageId);

            if ($stepTranslation === null) {
                continue;
            }

            if ($this->isBlank($stepTranslation->name) || $this->isBlank($stepTranslation->description)) {
                return false;
            }

            $validTranslatedSteps++;
        }

        return $validTranslatedSteps >= 1;
    }

    /**
     * Confirm that the step's methodology_type resolves cleanly to one of the 7 MethodologyType enum cases.
     */
    private function hasValidMethodologyType(ResponseMethodologyStep $step): bool
    {
        try {
            return $step->getAttribute('methodology_type') instanceof MethodologyType;
        } catch (ValueError) {
            return false;
        }
    }

    /**
     * Retrieve loaded or persisted AnswerTranslation records without triggering N+1 queries.
     *
     * @return Collection<int, AnswerTranslation>
     */
    private function resolveAnswerTranslations(Answer $answer): Collection
    {
        if (! $answer->relationLoaded('translations')) {
            if (! $answer->exists) {
                return new Collection;
            }

            $answer->loadMissing('translations');
        }

        /** @var Collection<int, AnswerTranslation> $translations */
        $translations = $answer->getRelation('translations');

        return $translations;
    }

    /**
     * Retrieve loaded or persisted ResponseMethodologyStep records (with translations) without N+1 queries.
     *
     * @return Collection<int, ResponseMethodologyStep>
     */
    private function resolveMethodologySteps(Answer $answer): Collection
    {
        if (! $answer->relationLoaded('methodologySteps')) {
            if (! $answer->exists) {
                return new Collection;
            }

            $answer->loadMissing('methodologySteps.translations');
        }

        /** @var Collection<int, ResponseMethodologyStep> $steps */
        $steps = $answer->getRelation('methodologySteps');

        $hasUnloadedPersistedStep = $steps->contains(
            static fn (ResponseMethodologyStep $step): bool => $step->exists && ! $step->relationLoaded('translations'),
        );

        if ($hasUnloadedPersistedStep) {
            $steps->loadMissing('translations');
        }

        return $steps;
    }

    /**
     * Find the ResponseMethodologyStepTranslation matching the target language from an already-resolved step.
     */
    private function findStepTranslationForLanguage(
        ResponseMethodologyStep $step,
        int $languageId,
    ): ?ResponseMethodologyStepTranslation {
        if (! $step->relationLoaded('translations')) {
            return null;
        }

        /** @var Collection<int, ResponseMethodologyStepTranslation> $translations */
        $translations = $step->getRelation('translations');

        return $translations->first(
            static fn (ResponseMethodologyStepTranslation $translation): bool => (int) $translation->language_id === $languageId,
        );
    }

    /**
     * Determine whether a string is null, empty, or composed solely of ASCII/Unicode whitespace.
     */
    private function isBlank(?string $value): bool
    {
        if ($value === null) {
            return true;
        }

        return preg_match('/\A\s*\z/u', $value) === 1;
    }
}
