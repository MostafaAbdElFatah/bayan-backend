<?php

declare(strict_types=1);

namespace App\Features\Versioning\Exceptions;

use App\Shared\Exceptions\DomainHttpException;
use App\Shared\Localization\TranslationService;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class StaleBaseVersionConflictException extends DomainHttpException
{
    public const string ERROR_CODE = 'STALE_BASE_VERSION';

    public const string TRANSLATION_KEY = 'common.stale_base_version';

    public function __construct(
        public readonly ?int $versionId = null,
        public readonly ?int $baseVersionId = null,
        public readonly ?int $latestApprovedVersionId = null,
        ?string $message = null,
        ?Throwable $previous = null,
        TranslationService $translator = new TranslationService,
    ) {
        parent::__construct(
            self::TRANSLATION_KEY,
            Response::HTTP_CONFLICT,
            $message,
            $previous,
            $translator,
        );
    }

    public function errorCode(): string
    {
        return self::ERROR_CODE;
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
}
