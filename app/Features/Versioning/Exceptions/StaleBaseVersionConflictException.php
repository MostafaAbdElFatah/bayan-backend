<?php

declare(strict_types=1);

namespace App\Features\Versioning\Exceptions;

use App\Shared\Localization\TranslationService;
use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class StaleBaseVersionConflictException extends RuntimeException implements ShouldntReport
{
    public const string ERROR_CODE = 'STALE_BASE_VERSION';

    public const string TRANSLATION_KEY = 'common.stale_base_version';

    public function __construct(
        public readonly ?int $versionId = null,
        public readonly ?int $baseVersionId = null,
        public readonly ?int $latestApprovedVersionId = null,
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
     * @return array{error_code: string, version_id: int|null, base_version_id: int|null, latest_approved_version_id: int|null}
     */
    public function context(): array
    {
        return [
            'error_code' => self::ERROR_CODE,
            'version_id' => $this->versionId,
            'base_version_id' => $this->baseVersionId,
            'latest_approved_version_id' => $this->latestApprovedVersionId,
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
