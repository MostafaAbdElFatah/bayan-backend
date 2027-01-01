<?php

declare(strict_types=1);

namespace App\Features\Auth\Exceptions;

use App\Shared\Exceptions\DomainHttpException;
use App\Shared\Localization\TranslationService;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class LastSuperAdminProtectedException extends DomainHttpException
{
    public const string ERROR_CODE = 'LAST_SUPER_ADMIN_PROTECTED';

    public const string TRANSLATION_KEY = 'auth.last_super_admin_protected';

    public function __construct(
        public readonly ?int $userId = null,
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
     * @return array{error_code: string, user_id: int|null}
     */
    public function context(): array
    {
        return [
            'error_code' => self::ERROR_CODE,
            'user_id' => $this->userId,
        ];
    }
}
