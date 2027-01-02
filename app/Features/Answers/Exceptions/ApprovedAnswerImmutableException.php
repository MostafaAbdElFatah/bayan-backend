<?php

declare(strict_types=1);

namespace App\Features\Answers\Exceptions;

use App\Shared\Exceptions\DomainHttpException;
use App\Shared\Localization\TranslationService;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class ApprovedAnswerImmutableException extends DomainHttpException
{
    public const string ERROR_CODE = 'ANSWER_ALREADY_APPROVED';

    public const string TRANSLATION_KEY = 'answers.already_approved';

    public function __construct(
        public readonly ?int $answerId = null,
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
     * @return array{error_code: string, answer_id: int|null}
     */
    public function context(): array
    {
        return [
            'error_code' => self::ERROR_CODE,
            'answer_id' => $this->answerId,
        ];
    }
}
