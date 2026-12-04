<?php

use App\Models\User;
use App\Notifications\ResetAccountPassword;
use App\Notifications\VerifyEmailAddress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

test('public authentication uses Dutch framework validation and authentication messages', function () {
    expect(app()->getLocale())->toBe('nl');
    expect(__("If you're having trouble clicking the \":actionText\" button, copy and paste the URL below\ninto your web browser:", ['actionText' => 'Doorgaan']))
        ->toBe('Lukt het niet om op de knop "Doorgaan" te klikken? Kopieer dan de onderstaande URL en plak deze in uw browser:')
        ->and(__('All rights reserved.'))->toBe('Alle rechten voorbehouden.');

    $this->post(route('login.store'), [
        'email' => 'onbekend@example.com',
        'password' => 'Onjuist123',
    ])->assertSessionHasErrors([
        'email' => 'Deze combinatie van e-mailadres en wachtwoord is niet bekend.',
    ]);

    $this->post(route('register.store'), [
        'context' => 'job_seeker',
        'name' => '',
        'email' => 'geen-adres',
        'password' => 'kort',
        'password_confirmation' => 'anders',
    ])->assertSessionHasErrors([
        'name' => 'Het veld naam is verplicht.',
        'email' => 'Vul een geldig e-mailadres in.',
        'password' => 'De bevestiging van wachtwoord komt niet overeen.',
    ]);

    $this->post(route('password.email'), ['email' => 'geen-adres'])
        ->assertSessionHasErrors([
            'email' => 'Vul een geldig e-mailadres in.',
        ]);
});

test('authentication mail renders shared Dutch SMV branding without framework fallback text', function () {
    $user = User::factory()->unverified()->create(['name' => 'Sanne Account']);
    $verification = (string) (new VerifyEmailAddress)->toMail($user)->render();
    $reset = (string) (new ResetAccountPassword('test-token'))->toMail($user)->render();

    expect($verification)->toContain(
        'Sales en Marketing Vacatures',
        'E-mailadres bevestigen',
        'Lukt het niet om op de knop',
        'geen marketingtracking',
    )->not->toContain("If you're having trouble", 'All rights reserved', 'Laravel Logo')
        ->and($reset)->toContain(
            'Sales en Marketing Vacatures',
            'Nieuw wachtwoord instellen',
            'Deze link is 60 minuten geldig',
            'geen marketingtracking',
        )->not->toContain("If you're having trouble", 'All rights reserved', 'Laravel Logo');
});

test('password recovery forms are public Dutch pages', function () {
    $this->get(route('password.request'))
        ->assertOk()
        ->assertSee('Wachtwoord vergeten')
        ->assertSee('Herstel-link aanvragen');

    $this->get(route('password.reset', ['token' => 'test-token', 'email' => 'test@example.com']))
        ->assertOk()
        ->assertSee('Nieuw wachtwoord instellen')
        ->assertSee('value="test@example.com"', false);
});

test('public password fields provide an accessible reveal control without changing submission semantics', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertSee('x-bind:type="visible ? \'text\' : \'password\'"', false)
        ->assertSee('x-bind:aria-label="visible ? \'Verberg wachtwoord\' : \'Toon wachtwoord\'"', false)
        ->assertSee('type="button"', false);

    $this->get(route('register.job-seeker'))
        ->assertOk()
        ->assertSee('Wachtwoord bevestigen')
        ->assertSee('Verberg wachtwoord', false);

    $this->get(route('password.reset', ['token' => 'test-token', 'email' => 'test@example.com']))
        ->assertOk()
        ->assertSee('Nieuw wachtwoord bevestigen')
        ->assertSee('Toon wachtwoord', false);
});

test('registration sends Dutch verification guidance without blocking account access', function () {
    Notification::fake();

    $this->post(route('register.store'), [
        'context' => 'job_seeker',
        'name' => 'Nieuwe Kandidaat',
        'email' => 'nieuw@example.com',
        'password' => 'Veilig123',
        'password_confirmation' => 'Veilig123',
    ])->assertRedirect(route('account.index'));

    $user = User::where('email', 'nieuw@example.com')->firstOrFail();

    expect($user->hasVerifiedEmail())->toBeFalse();
    $this->assertAuthenticatedAs($user);
    $this->get(route('account.index'))
        ->assertOk()
        ->assertSee('Bevestig uw e-mailadres')
        ->assertSee(route('verification.notice'));

    Notification::assertSentTo($user, VerifyEmailAddress::class, function (VerifyEmailAddress $notification) use ($user): bool {
        $mail = $notification->toMail($user);

        return $mail->subject === 'Bevestig uw e-mailadres voor SMV'
            && $mail->actionText === 'E-mailadres bevestigen'
            && in_array('Deze link is 60 minuten geldig.', $mail->outroLines, true)
            && str_contains($mail->actionUrl, '/e-mailadres-verifieren/');
    });
});

test('verification delivery failure does not roll back a registration', function () {
    Notification::shouldReceive('send')
        ->once()
        ->andThrow(new RuntimeException('Synthetic mail transport failure'));

    $this->post(route('register.store'), [
        'context' => 'job_seeker',
        'name' => 'Account Blijft Bestaan',
        'email' => 'smtp-storing@example.com',
        'password' => 'Veilig123',
        'password_confirmation' => 'Veilig123',
    ])->assertRedirect(route('account.index'))
        ->assertSessionHas('verification_error');

    $user = User::where('email', 'smtp-storing@example.com')->firstOrFail();
    $this->assertAuthenticatedAs($user);
    expect($user->hasVerifiedEmail())->toBeFalse();
});

test('a valid signed verification link verifies once and returns to the account', function () {
    $user = User::factory()->unverified()->create();
    $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
        'id' => $user->id,
        'hash' => sha1($user->getEmailForVerification()),
    ]);

    $this->actingAs($user)->get($url)
        ->assertRedirect(route('account.index'))
        ->assertSessionHas('account_status', 'Uw e-mailadres is bevestigd. Bedankt!');

    expect($user->refresh()->hasVerifiedEmail())->toBeTrue();

    $this->get($url)->assertRedirect(route('account.index'));
});

test('verification links reject tampering wrong users and expiry', function () {
    $user = User::factory()->unverified()->create();
    $other = User::factory()->unverified()->create();
    $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
        'id' => $user->id,
        'hash' => sha1($user->getEmailForVerification()),
    ]);

    $this->actingAs($other)->get($url)->assertForbidden();
    $this->actingAs($user)->get($url.'&changed=1')->assertForbidden();

    $this->travel(61)->minutes();
    $this->get($url)->assertForbidden();
    expect($user->refresh()->hasVerifiedEmail())->toBeFalse();
});

test('invalid verification and throttle responses are rendered in Dutch', function () {
    $user = User::factory()->unverified()->create();
    $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
        'id' => $user->id,
        'hash' => sha1($user->getEmailForVerification()),
    ]);

    $this->actingAs($user)->get($url.'&gewijzigd=1')
        ->assertForbidden()
        ->assertSee('Geen toegang');

    foreach (range(1, 6) as $_) {
        $this->post(route('verification.send'));
    }

    $this->post(route('verification.send'))
        ->assertTooManyRequests()
        ->assertSee('Te veel verzoeken. Probeer het later opnieuw.');
});

test('verification resend is authenticated rate limited and skips verified users', function () {
    Notification::fake();
    $user = User::factory()->unverified()->create();

    $this->post(route('verification.send'))->assertRedirect(route('login'));
    $this->actingAs($user)->post(route('verification.send'))
        ->assertRedirect()
        ->assertSessionHas('verification_status');
    Notification::assertSentTo($user, VerifyEmailAddress::class);

    foreach (range(1, 5) as $_) {
        $this->post(route('verification.send'));
    }
    $this->post(route('verification.send'))->assertTooManyRequests();

    $verified = User::factory()->create();
    $this->actingAs($verified)->post(route('verification.send'))->assertRedirect(route('account.index'));
});

test('forgot password is enumeration safe and its notification contains a reset URL', function () {
    Notification::fake();
    $user = User::factory()->create(['email' => 'bekend@example.com']);
    $message = 'Als dit e-mailadres bij ons bekend is, ontvangt u een link om uw wachtwoord opnieuw in te stellen.';

    $this->post(route('password.email'), ['email' => $user->email])
        ->assertRedirect()
        ->assertSessionHas('password_status', $message);
    $this->post(route('password.email'), ['email' => 'onbekend@example.com'])
        ->assertRedirect()
        ->assertSessionHas('password_status', $message);

    Notification::assertSentTo($user, ResetAccountPassword::class, function (ResetAccountPassword $notification) use ($user): bool {
        $mail = $notification->toMail($user);

        return $mail->subject === 'Stel een nieuw SMV-wachtwoord in'
            && $mail->actionText === 'Nieuw wachtwoord instellen'
            && in_array('Deze link is 60 minuten geldig.', $mail->outroLines, true)
            && str_contains($mail->actionUrl, '/wachtwoord-herstellen/');
    });
});

test('a valid reset token changes the password and permits login', function () {
    $user = User::factory()->create(['email' => 'herstel@example.com']);
    $rememberToken = $user->remember_token;
    $token = Password::createToken($user);

    $this->post(route('password.update'), [
        'token' => $token,
        'email' => $user->email,
        'password' => 'Nieuw1234',
        'password_confirmation' => 'Nieuw1234',
    ])->assertRedirect(route('login'))->assertSessionHas('password_status');

    expect(Hash::check('Nieuw1234', $user->refresh()->password))->toBeTrue()
        ->and($user->remember_token)->not->toBe($rememberToken);

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'Nieuw1234',
    ])->assertRedirect(route('account.index'));
    $this->assertAuthenticatedAs($user);
});

test('reset tokens are single use and password validation stays consistent with registration', function () {
    $user = User::factory()->create(['email' => 'eenmalig@example.com']);
    $token = Password::createToken($user);

    $this->post(route('password.update'), [
        'token' => $token,
        'email' => $user->email,
        'password' => 'tezwak',
        'password_confirmation' => 'anders',
    ])->assertSessionHasErrors('password');

    $this->post(route('password.update'), [
        'token' => $token,
        'email' => $user->email,
        'password' => 'Eerste1234',
        'password_confirmation' => 'Eerste1234',
    ])->assertRedirect(route('login'));

    $this->post(route('password.update'), [
        'token' => $token,
        'email' => $user->email,
        'password' => 'Tweede1234',
        'password_confirmation' => 'Tweede1234',
    ])->assertSessionHasErrors('email');

    expect(Hash::check('Eerste1234', $user->refresh()->password))->toBeTrue();
});

test('invalid and expired reset tokens do not change the password', function () {
    $user = User::factory()->create(['email' => 'verlopen@example.com']);
    $originalPassword = $user->password;
    $token = Password::createToken($user);
    $this->travel(61)->minutes();

    foreach ([$token, 'onjuist-token'] as $candidateToken) {
        $this->post(route('password.update'), [
            'token' => $candidateToken,
            'email' => $user->email,
            'password' => 'Nieuw1234',
            'password_confirmation' => 'Nieuw1234',
        ])->assertSessionHasErrors('email');
    }

    expect($user->refresh()->password)->toBe($originalPassword);
});

test('password reset requests are rate limited', function () {
    foreach (range(1, 5) as $_) {
        $this->post(route('password.email'), ['email' => 'rate@example.com']);
    }

    $this->post(route('password.email'), ['email' => 'rate@example.com'])->assertTooManyRequests();
});

test('legacy unverified users retain account access and staff authorization remains role based', function () {
    $legacy = User::factory()->unverified()->create();
    $this->actingAs($legacy)->get(route('account.index'))->assertOk()->assertSee('Bevestig uw e-mailadres');

    Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $staff = User::factory()->unverified()->create();
    $staff->assignRole('admin');
    expect($staff->canAccessPanel(filament()->getPanel('dashboard')))->toBeTrue();

    Role::firstOrCreate(['name' => 'candidate', 'guard_name' => 'web']);
    $candidate = User::factory()->create();
    $candidate->assignRole('candidate');
    expect($candidate->canAccessPanel(filament()->getPanel('dashboard')))->toBeFalse();
});
