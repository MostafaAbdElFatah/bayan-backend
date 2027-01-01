<?php

declare(strict_types=1);

namespace App\Features\Categories\Exceptions;

use App\Shared\Exceptions\DomainHttpException;
use App\Shared\Localization\TranslationService;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class CategoryHasChildrenConflictException extends DomainHttpException
{
    public const string ERROR_CODE = 'CATEGORY_HAS_CHILDREN';

    public const string TRANSLATION_KEY = 'common.category_has_children';

    public function __construct(
        public readonly ?int $categoryId = null,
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
     * @return array{error_code: string, category_id: int|null}
     */
    public function context(): array
    {
        return [
            'error_code' => self::ERROR_CODE,
            'category_id' => $this->categoryId,
        ];
    }
}
