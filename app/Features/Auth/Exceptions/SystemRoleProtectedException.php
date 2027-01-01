<?php

declare(strict_types=1);

namespace App\Features\Auth\Exceptions;

use App\Shared\Exceptions\DomainHttpException;
use App\Shared\Localization\TranslationService;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class SystemRoleProtectedException extends DomainHttpException
{
    public const string ERROR_CODE = 'SYSTEM_ROLE_PROTECTED';

    public const string TRANSLATION_KEY = 'auth.system_role_protected';

    public function __construct(
        public readonly ?string $roleName = null,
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
     * @return array{error_code: string, role_name: string|null}
     */
    public function context(): array
    {
        return [
            'error_code' => self::ERROR_CODE,
            'role_name' => $this->roleName,
        ];
    }
}
