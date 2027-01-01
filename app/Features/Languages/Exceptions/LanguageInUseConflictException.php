<?php

declare(strict_types=1);

namespace App\Features\Languages\Exceptions;

use App\Shared\Exceptions\DomainHttpException;
use App\Shared\Localization\TranslationService;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class LanguageInUseConflictException extends DomainHttpException
{
    public const string ERROR_CODE = 'LANGUAGE_IN_USE';

    public const string TRANSLATION_KEY = 'common.language_in_use';

    public function __construct(
        public readonly ?int $languageId = null,
        public readonly ?string $languageCode = null,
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
}
