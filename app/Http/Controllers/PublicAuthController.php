<?php

namespace App\Http\Controllers;

use App\Enums\CompanyStatus;
use App\Enums\LogoDisplayMode;
use App\Enums\RegistrationContext;
use App\Http\Requests\PublicLoginRequest;
use App\Http\Requests\RegisterPublicUserRequest;
use App\Models\User;
use App\Support\RegistrationContextResolver;
use App\Support\SavedCompanyIntent;
use App\Support\SavedVacancyIntent;
use Illuminate\Auth\Events\Registered;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Role;
use Throwable;

class PublicAuthController extends Controller
{
    public function createLogin(RegistrationContextResolver $registrationContext): View
    {
        return view('auth.public-login', [
            'registrationUrl' => $registrationContext->registrationRoute(),
        ]);
    }

    public function login(
        PublicLoginRequest $request,
        SavedVacancyIntent $savedVacancyIntent,
        SavedCompanyIntent $savedCompanyIntent,
    ): RedirectResponse {
        $request->authenticate();
        $request->session()->regenerate();
        $savedVacancy = $savedVacancyIntent->complete($request->user());
        $savedCompany = $savedCompanyIntent->complete($request->user());

        return $this->redirectAfterAuthentication($savedVacancy, $savedCompany);
    }

    public function createRegistration(): View
    {
        return view('auth.public-register-choice');
    }

    public function createJobSeekerRegistration(): View
    {
        return $this->registrationForm(RegistrationContext::JobSeeker);
    }

    public function createEmployerRegistration(): View
    {
        return $this->registrationForm(RegistrationContext::Employer);
    }

    public function register(
        RegisterPublicUserRequest $request,
        SavedVacancyIntent $savedVacancyIntent,
        SavedCompanyIntent $savedCompanyIntent,
    ): RedirectResponse {
        $registrationContext = $request->registrationContext();

        if ($registrationContext === null) {
            return to_route('register');
        }

        $data = $request->validated();
        $isEmployerRegistration = $registrationContext === RegistrationContext::Employer;

        $user = DB::transaction(function () use ($data, $isEmployerRegistration): User {
            $role = $isEmployerRegistration ? 'employer' : 'candidate';
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
                'role' => $role,
            ]);

            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
            $user->assignRole($role);

            if ($isEmployerRegistration) {
                $user->companies()->create([
                    'name' => $data['company_name'],
                    'logo_display_mode' => $data['logo_display_mode'] ?? LogoDisplayMode::Circle,
                    'status' => CompanyStatus::Pending,
                    'is_featured' => false,
                ]);
            }

            return $user;
        });

        Auth::login($user);
        $request->session()->regenerate();

        try {
            event(new Registered($user));
        } catch (Throwable $exception) {
            Log::warning('Verification email could not be sent after registration.', [
                'user_id' => $user->id,
                'exception' => $exception::class,
            ]);

            $request->session()->flash(
                'verification_error',
                __('auth.verification.registration_delivery_failed'),
            );
        }

        $savedVacancy = $savedVacancyIntent->complete($user);
        $savedCompany = $savedCompanyIntent->complete($user);

        return $this->redirectAfterAuthentication($savedVacancy, $savedCompany);
    }

    private function registrationForm(RegistrationContext $registrationContext): View
    {
        return view('auth.public-register', compact('registrationContext'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('home');
    }

    private function redirectAfterAuthentication(?bool $savedVacancy, ?bool $savedCompany): RedirectResponse
    {
        if ($savedVacancy === false) {
            return to_route('account.saved-vacancies')
                ->with('account_status', 'Deze vacature is niet meer beschikbaar en kon niet worden bewaard.');
        }

        if ($savedCompany === false) {
            return to_route('account.saved-companies')
                ->with('account_status', 'Dit bedrijf is niet meer beschikbaar en kon niet worden bewaard.');
        }

        $status = match (true) {
            $savedVacancy === true => 'Vacature bewaard.',
            $savedCompany === true => 'Bedrijf bewaard.',
            default => null,
        };

        return redirect()->intended(route('account.index'))
            ->with('account_status', $status);
    }
}
