<?php

declare(strict_types=1);

namespace App\Features\Users\Controllers;

use App\Features\Users\Actions\DeactivateOrAnonymizeUser;
use App\Features\Users\Models\User;
use App\Features\Users\Requests\ProfileDeleteRequest;
use App\Features\Users\Requests\ProfileUpdateRequest;
use App\Shared\Controllers\Controller;
use App\Shared\Localization\TranslationService;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    public function __construct(
        private readonly TranslationService $translator,
    ) {}

    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('users/profile', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => $this->translator->translate('users.profile_updated')]);

        return to_route('profile.edit');
    }

    /**
     * Deactivate/anonymize or delete the authenticated user's profile.
     */
    public function destroy(
        ProfileDeleteRequest $request,
        DeactivateOrAnonymizeUser $deactivateOrAnonymizeUser,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();

        $deactivateOrAnonymizeUser->handle($user);

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('home');
    }
}
