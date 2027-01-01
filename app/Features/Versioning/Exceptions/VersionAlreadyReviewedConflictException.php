<?php

declare(strict_types=1);

namespace App\Features\Versioning\Exceptions;

use App\Shared\Exceptions\DomainHttpException;
use App\Shared\Localization\TranslationService;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class VersionAlreadyReviewedConflictException extends DomainHttpException
{
    public const string ERROR_CODE = 'VERSION_NOT_PENDING';

    public const string TRANSLATION_KEY = 'common.version_not_pending';

    public function __construct(
        public readonly ?int $versionId = null,
        public readonly ?string $currentStatus = null,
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
     * @return array{error_code: string, version_id: int|null, current_status: string|null}
     */
    public function context(): array
    {
        return [
            'error_code' => self::ERROR_CODE,
            'version_id' => $this->versionId,
            'current_status' => $this->currentStatus,
        ];
    }
}
