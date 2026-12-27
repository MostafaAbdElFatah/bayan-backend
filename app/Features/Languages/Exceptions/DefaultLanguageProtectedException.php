<?php

declare(strict_types=1);

namespace App\Features\Languages\Exceptions;

use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class DefaultLanguageProtectedException extends RuntimeException implements ShouldntReport
{
    public const string ERROR_CODE = 'DEFAULT_LANGUAGE_PROTECTED';

    public function __construct(
        public readonly ?int $languageId = null,
        public readonly ?string $languageCode = null,
        string $message = 'The default platform language cannot be deactivated or deleted.',
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, Response::HTTP_CONFLICT, $previous);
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
