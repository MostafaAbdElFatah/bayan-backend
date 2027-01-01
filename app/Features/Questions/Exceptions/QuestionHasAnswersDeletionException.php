<?php

declare(strict_types=1);

namespace App\Features\Questions\Exceptions;

use App\Shared\Exceptions\DomainHttpException;
use App\Shared\Localization\TranslationService;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class QuestionHasAnswersDeletionException extends DomainHttpException
{
    public const string ERROR_CODE = 'QUESTION_HAS_ANSWERS';

    public const string TRANSLATION_KEY = 'questions.has_answers_deletion_protected';

    public function __construct(
        public readonly ?int $questionId = null,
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
     * @return array{error_code: string, question_id: int|null}
     */
    public function context(): array
    {
        return [
            'error_code' => self::ERROR_CODE,
            'question_id' => $this->questionId,
        ];
    }
}
