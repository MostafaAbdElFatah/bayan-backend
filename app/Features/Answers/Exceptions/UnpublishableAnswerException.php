<?php

declare(strict_types=1);

namespace App\Features\Answers\Exceptions;

use App\Shared\Localization\TranslationService;
use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class UnpublishableAnswerException extends RuntimeException implements ShouldntReport
{
    public const string ERROR_CODE = 'UNPUBLISHABLE_ANSWER';

    public const string TRANSLATION_KEY = 'answers.unpublishable';

    /**
     * @param  list<string>  $missingRequirements
     */
    public function __construct(
        public readonly array $missingRequirements = [],
        public readonly ?int $answerId = null,
        ?string $message = null,
        ?Throwable $previous = null,
        private readonly TranslationService $translator = new TranslationService,
    ) {
        parent::__construct(
            $message ?? $this->translator->translate(self::TRANSLATION_KEY),
            Response::HTTP_UNPROCESSABLE_ENTITY,
            $previous,
        );
    }

    /**
     * @return array{error_code: string, answer_id: int|null, missing_requirements: list<string>}
     */
    public function context(): array
    {
        return [
            'error_code' => self::ERROR_CODE,
            'answer_id' => $this->answerId,
            'missing_requirements' => $this->missingRequirements,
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
            'errors' => [
                'answer' => $this->missingRequirements,
            ],
        ], Response::HTTP_UNPROCESSABLE_ENTITY);
    }
}
