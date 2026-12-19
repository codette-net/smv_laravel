<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateAccountPasswordRequest;
use App\Http\Requests\UpdateAccountProfileRequest;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class AccountProfileController extends Controller
{
    public function edit(Request $request): View
    {
        return view('account.profile', ['user' => $request->user()]);
    }

    public function update(UpdateAccountProfileRequest $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->safe()->only(['name', 'email']);
        $emailChanged = $data['email'] !== $user->email;

        try {
            DB::transaction(function () use ($user, $data, $emailChanged): void {
                if ($emailChanged) {
                    Password::deleteToken($user);
                }
                $user->fill($data);
                if ($emailChanged) {
                    $user->forceFill(['email_verified_at' => null, 'remember_token' => Str::random(60)]);
                }
                $user->save();
                if ($emailChanged) {
                    Password::deleteToken($user);
                }
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'Dit e-mailadres is al in gebruik.'])->errorBag('profile');
        }

        $response = to_route('account.profile.edit')->with('profile_status', 'Uw gegevens zijn opgeslagen.');
        if ($emailChanged) {
            $request->session()->regenerate();
            try {
                $user->sendEmailVerificationNotification();
                $response->with('profile_status', 'Uw e-mailadres is gewijzigd. Bevestig uw nieuwe adres via de verificatiemail.');
            } catch (Throwable $exception) {
                Log::warning('Profile verification email could not be sent.', [
                    'user_id' => $user->id, 'exception' => $exception::class,
                ]);
                $response->with('verification_error', __('auth.verification.delivery_failed'));
            }
        }

        return $response;
    }

    public function password(UpdateAccountPasswordRequest $request): RedirectResponse
    {
        $user = $request->user();
        DB::transaction(function () use ($user, $request): void {
            $user->forceFill([
                'password' => $request->validated('password'), 'remember_token' => Str::random(60),
            ])->save();
            Password::deleteToken($user);
        });
        // Keep this session, including Filament's existing AuthenticateSession contract.
        $request->session()->put('password_hash_web', $user->getAuthPassword());
        $request->session()->regenerate();

        return to_route('account.profile.edit')->with('profile_status', 'Uw wachtwoord is gewijzigd.');
    }
}
