<?php

declare(strict_types=1);

namespace App\Shared\Exceptions;

use App\Shared\Localization\TranslationService;
use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Base HTTP-aware domain exception providing unified JSON API responses,
 * Inertia redirect/toast error handling, and accurate HTTP status codes on web requests.
 */
abstract class DomainHttpException extends RuntimeException implements HttpExceptionInterface, ShouldntReport
{
    public function __construct(
        string $translationKey,
        private readonly int $statusCode,
        ?string $message = null,
        ?Throwable $previous = null,
        private readonly TranslationService $translator = new TranslationService,
    ) {
        parent::__construct(
            $message ?? $this->translator->translate($translationKey),
            $statusCode,
            $previous,
        );
    }

    /**
     * Stable machine-readable domain error code.
     */
    abstract public function errorCode(): string;

    /**
     * Structured diagnostic context associated with this domain exception.
     *
     * @return array<string, mixed>
     */
    abstract public function context(): array;

    /**
     * Optional field-keyed validation/domain errors included in 422 JSON payloads and Inertia error bags.
     *
     * @return array<string, list<string>>
     */
    protected function errors(): array
    {
        return [];
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    /**
     * @return array<string, string>
     */
    public function getHeaders(): array
    {
        return [];
    }

    public function render(Request $request): JsonResponse|RedirectResponse|false
    {
        if ($request->is('api/*') || $request->expectsJson()) {
            $payload = [
                'code' => $this->errorCode(),
                'message' => $this->getMessage(),
            ];

            $errors = $this->errors();

            if ($errors !== []) {
                $payload['errors'] = $errors;
            }

            return response()->json($payload, $this->statusCode);
        }

        if ($request->headers->has('X-Inertia') && $request->hasSession()) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => $this->getMessage(),
            ]);

            $errors = $this->errors();

            return back()->withErrors(
                $errors !== [] ? $errors : ['domain' => $this->getMessage()],
            );
        }

        return false;
    }
}
