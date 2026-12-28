<?php

declare(strict_types=1);

namespace App\Features\Languages\Exceptions;

use App\Shared\Localization\TranslationService;
use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class DefaultLanguageProtectedException extends RuntimeException implements ShouldntReport
{
    public const string ERROR_CODE = 'DEFAULT_LANGUAGE_PROTECTED';

    public const string TRANSLATION_KEY = 'common.default_language_protected';

    public function __construct(
        public readonly ?int $languageId = null,
        public readonly ?string $languageCode = null,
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
     * @return array{error_code: string, language_id: int|null, language_code: string|null}
     */
    public function context(): array
    {
        return [
            'error_code' => self::ERROR_CODE,
            'language_id' => $this->languageId,
            'language_code' => $this->languageCode,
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
