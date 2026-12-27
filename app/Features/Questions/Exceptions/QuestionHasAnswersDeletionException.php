<?php

declare(strict_types=1);

namespace App\Features\Questions\Exceptions;

use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class QuestionHasAnswersDeletionException extends RuntimeException implements ShouldntReport
{
    public const string ERROR_CODE = 'QUESTION_HAS_ANSWERS';

    public function __construct(
        public readonly ?int $questionId = null,
        string $message = 'Questions with existing answers cannot be deleted by their author.',
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, Response::HTTP_CONFLICT, $previous);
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
