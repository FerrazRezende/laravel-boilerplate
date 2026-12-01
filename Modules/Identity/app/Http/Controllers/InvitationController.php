<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class InvitationController extends Controller
{
    public function show(Request $request, string $token): Response|RedirectResponse
    {
        $email = Str::lower((string) $request->query('email'));
        $user = $request->user();

        // The reset route this used to share is guest-only, so a signed-in
        // browser was silently sent to the dashboard. When the signed-in
        // account is not the invitee, say so instead of hiding the invitation.
        if ($user !== null && ! hash_equals(Str::lower($user->email), $email)) {
            return redirect()->route('dashboard')->with('message', __(
                'You are signed in as :current. Sign out to accept the invitation for :email.',
                ['current' => $user->email, 'email' => $email],
            ))->with('messageType', 'error');
        }

        return Inertia::render('Auth/ResetPassword', [
            'email' => $email,
            'token' => $token,
            'submitUrl' => route('invitation.store'),
            'heading' => __('Accept invitation'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['email' => Str::lower((string) $request->input('email'))]);

        $request->validate([
            'token' => 'required',
            'email' => 'required|email',
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        $status = Password::broker('invitations')->reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function ($user) use ($request) {
                $user->forceFill([
                    'password' => Hash::make($request->password),
                    'password_changed_at' => now(),
                    'remember_token' => Str::random(60),
                ])->save();

                event(new PasswordReset($user));
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'email' => [trans($status)],
            ]);
        }

        if ($request->user() !== null) {
            return redirect()->route('dashboard')->with('success', __('Your password has been set.'));
        }

        return redirect()->route('login')->with('status', __($status));
    }
}
