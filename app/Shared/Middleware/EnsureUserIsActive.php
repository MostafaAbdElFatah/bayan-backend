<?php

declare(strict_types=1);

namespace App\Shared\Middleware;

use App\Shared\Authorization\Contracts\AuthorizableUser;
use App\Shared\Localization\TranslationService;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ensure the authenticated user has an active account across both stateful sessions and stateless API tokens.
 *
 * Blocks deactivated or anonymized users from accessing authenticated endpoints.
 */
final class EnsureUserIsActive
{
    private const string INACTIVE_MESSAGE_KEY = 'auth.account_inactive';

    private const string INACTIVE_CODE = 'ACCOUNT_INACTIVE';

    public function __construct(
        private readonly TranslationService $translator,
    ) {}

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof Model || $this->isUserActive($user)) {
            return $next($request);
        }

        $this->logout($request);

        return $this->isJsonRequest($request)
            ? $this->jsonResponse()
            : $this->redirectResponse();
    }

    private function isUserActive(Model $user): bool
    {
        if ($user instanceof AuthorizableUser) {
            return $user->isActive();
        }

        return (bool) ($user->getAttribute('is_active') ?? false)
            && $user->getAttribute('deleted_at') === null;
    }

    private function logout(Request $request): void
    {
        $webGuard = Auth::guard('web');

        if ($webGuard->check()) {
            $webGuard->logout();
        }

        Auth::forgetGuards();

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
            'message' => $this->translator->translate(self::INACTIVE_MESSAGE_KEY),
            'code' => self::INACTIVE_CODE,
        ], Response::HTTP_FORBIDDEN);
    }

    private function redirectResponse(): RedirectResponse
    {
        return redirect()
            ->route('login')
            ->withErrors([
                'email' => $this->translator->translate(self::INACTIVE_MESSAGE_KEY),
            ]);
    }
}
