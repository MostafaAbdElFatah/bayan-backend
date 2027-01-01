<?php

declare(strict_types=1);

namespace App\Features\Answers\Exceptions;

use App\Shared\Exceptions\DomainHttpException;
use App\Shared\Localization\TranslationService;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class UnpublishableAnswerException extends DomainHttpException
{
    public const string ERROR_CODE = 'UNPUBLISHABLE_ANSWER';

    public const string TRANSLATION_KEY = 'answers.unpublishable';

    /**
     * @param  list<string>  $missingRequirements
     */
    public function __construct(
        public readonly array $missingRequirements = [],
        public readonly ?int $answerId = null,
        ?string $message = null,
        ?Throwable $previous = null,
        TranslationService $translator = new TranslationService,
    ) {
        parent::__construct(
            self::TRANSLATION_KEY,
            Response::HTTP_UNPROCESSABLE_ENTITY,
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
     * @return array{error_code: string, answer_id: int|null, missing_requirements: list<string>}
     */
    public function context(): array
    {
        return [
            'error_code' => self::ERROR_CODE,
            'answer_id' => $this->answerId,
            'missing_requirements' => $this->missingRequirements,
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    protected function errors(): array
    {
        return [
            'answer' => $this->missingRequirements,
        ];
    }
}
