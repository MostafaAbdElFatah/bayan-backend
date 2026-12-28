<?php

declare(strict_types=1);

namespace App\Shared\Middleware;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ensure the authenticated user has an active account.
 *
 * Blocks deactivated or anonymized users from accessing
 * authenticated endpoints.
 */
final class EnsureUserIsActive
{
    private const string INACTIVE_MESSAGE_KEY = 'auth.account_inactive';

    private const string INACTIVE_CODE = 'ACCOUNT_INACTIVE';

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof Model || $user->getAttribute('is_active') !== false) {
            return $next($request);
        }

        $this->logout($request);

        return $this->isJsonRequest($request)
            ? $this->jsonResponse()
            : $this->redirectResponse();
    }

    private function logout(Request $request): void
    {
        Auth::logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }
    }

    private function isJsonRequest(Request $request): bool
    {
        return $request->is('api/*') || $request->expectsJson();
    }

    private function jsonResponse(): JsonResponse
    {
        return response()->json([
            'message' => $this->inactiveMessage(),
            'code' => self::INACTIVE_CODE,
        ], Response::HTTP_FORBIDDEN);
    }

    private function redirectResponse(): RedirectResponse
    {
        return redirect()
            ->route('login')
            ->withErrors([
                'email' => $this->inactiveMessage(),
            ]);
    }

    private function inactiveMessage(): string
    {
        $message = __(self::INACTIVE_MESSAGE_KEY);

        return is_string($message) ? $message : self::INACTIVE_MESSAGE_KEY;
    }
}
