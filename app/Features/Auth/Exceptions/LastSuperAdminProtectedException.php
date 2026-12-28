<?php

declare(strict_types=1);

namespace App\Features\Auth\Exceptions;

use App\Shared\Localization\TranslationService;
use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class LastSuperAdminProtectedException extends RuntimeException implements ShouldntReport
{
    public const string ERROR_CODE = 'LAST_SUPER_ADMIN_PROTECTED';

    public const string TRANSLATION_KEY = 'auth.last_super_admin_protected';

    public function __construct(
        public readonly ?int $userId = null,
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
     * @return array{error_code: string, user_id: int|null}
     */
    public function context(): array
    {
        return [
            'error_code' => self::ERROR_CODE,
            'user_id' => $this->userId,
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
