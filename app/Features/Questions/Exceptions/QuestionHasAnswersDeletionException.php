<?php

declare(strict_types=1);

namespace App\Features\Questions\Exceptions;

use App\Shared\Localization\TranslationService;
use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class QuestionHasAnswersDeletionException extends RuntimeException implements ShouldntReport
{
    public const string ERROR_CODE = 'QUESTION_HAS_ANSWERS';

    public const string TRANSLATION_KEY = 'questions.has_answers_deletion_protected';

    public function __construct(
        public readonly ?int $questionId = null,
        ?string $message = null,
        ?Throwable $previous = null,
        private readonly TranslationService $translator = new TranslationService,
    ) {
        parent::__construct(
            $message ?? $this->translator->translate(self::TRANSLATION_KEY),
            Response::HTTP_CONFLICT,
            $previous,
        );
    }

    /**
     * @return array{error_code: string, question_id: int|null}
     */
    public function context(): array
    {
        return [
            'error_code' => self::ERROR_CODE,
            'question_id' => $this->questionId,
        ];
    }

    public function render(Request $request): JsonResponse|false
    {
        if (! $request->is('api/*') && ! $request->expectsJson()) {
            return false;
        }

        return response()->json([
            'code' => self::ERROR_CODE,
            'message' => $this->getMessage(),
        ], Response::HTTP_CONFLICT);
    }
}
