<?php

declare(strict_types=1);

namespace App\Features\Versioning\Exceptions;

use App\Shared\Exceptions\DomainHttpException;
use App\Shared\Localization\TranslationService;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class TargetDeletedConflictException extends DomainHttpException
{
    public const string ERROR_CODE = 'TARGET_DELETED';

    public const string TRANSLATION_KEY = 'common.target_deleted';

    public function __construct(
        public readonly ?int $versionId = null,
        public readonly ?string $versionableType = null,
        public readonly ?int $versionableId = null,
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
     * @return array{error_code: string, version_id: int|null, versionable_type: string|null, versionable_id: int|null}
     */
    public function context(): array
    {
        return [
            'error_code' => self::ERROR_CODE,
            'version_id' => $this->versionId,
            'versionable_type' => $this->versionableType,
            'versionable_id' => $this->versionableId,
        ];
    }
}
