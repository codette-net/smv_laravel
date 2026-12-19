<?php

use App\Models\Company;
use App\Models\User;
use App\Notifications\VerifyEmailAddress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function profileSettingsUser(): User
{
    return User::factory()->create(['password' => 'OldPassword123', 'remember_token' => 'old-remember-token']);
}

test('profile settings require login for every operation', function () {
    $this->get(route('account.profile.edit'))->assertRedirect(route('login'));
    $this->patch(route('account.profile.update'), [])->assertRedirect(route('login'));
    $this->put(route('account.profile.password'), [])->assertRedirect(route('login'));
});

test('name changes preserve identity verification roles companies and other users', function () {
    Notification::fake();
    $user = profileSettingsUser();
    Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $user->assignRole('editor');
    $other = User::factory()->create();
    $company = Company::factory()->create(['user_id' => $user->id, 'email' => 'bedrijf@example.test']);
    $verifiedAt = $user->email_verified_at;
    $this->actingAs($user)->patch(route('account.profile.update'), [
        'name' => 'Nieuwe naam', 'email' => $user->email, 'user_id' => $other->id,
        'role' => 'super-admin', 'email_verified_at' => null, 'password' => 'Injected123',
    ])->assertRedirect(route('account.profile.edit'))->assertSessionHasNoErrors();
    expect($user->fresh()->name)->toBe('Nieuwe naam')
        ->and($user->fresh()->email_verified_at->equalTo($verifiedAt))->toBeTrue()
        ->and($user->fresh()->getRoleNames()->all())->toBe(['editor'])
        ->and(Hash::check('OldPassword123', $user->fresh()->password))->toBeTrue()
        ->and($company->fresh()->email)->toBe('bedrijf@example.test')
        ->and($other->fresh()->name)->toBe($other->name);
    Notification::assertNothingSent();
});

test('changing email requires the current password and rejects duplicate addresses', function () {
    $user = profileSettingsUser();
    $other = User::factory()->create();
    foreach ([null, 'WrongPassword123'] as $password) {
        $this->actingAs($user)->patch(route('account.profile.update'), [
            'name' => $user->name, 'email' => 'nieuw@example.test', 'current_password' => $password,
        ])->assertSessionHasErrors(['current_password'], null, 'profile');
        expect($user->fresh()->email)->toBe($user->email);
        expect(session()->hasOldInput('current_password'))->toBeFalse();
    }
    $this->patch(route('account.profile.update'), [
        'name' => $user->name, 'email' => $other->email, 'current_password' => 'OldPassword123',
    ])->assertSessionHasErrors(['email'], null, 'profile');
});

test('email changes clear verification invalidate old links and tokens and send new verification without changing access', function () {
    Notification::fake();
    $user = profileSettingsUser();
    Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $user->assignRole('editor');
    $oldEmail = $user->email;
    Password::createToken($user);
    $oldLink = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($oldEmail)]);
    $company = Company::factory()->create(['user_id' => $user->id, 'email' => 'ongewijzigd@example.test']);
    $this->actingAs($user)->patch(route('account.profile.update'), [
        'name' => $user->name, 'email' => ' NIEUW@example.test ', 'current_password' => 'OldPassword123',
    ])->assertRedirect(route('account.profile.edit'))->assertSessionHasNoErrors();
    $fresh = $user->fresh();
    expect($fresh->email)->toBe('nieuw@example.test')->and($fresh->email_verified_at)->toBeNull()
        ->and($fresh->remember_token)->not->toBe('old-remember-token')
        ->and($fresh->getRoleNames()->all())->toBe(['editor'])
        ->and($company->fresh()->email)->toBe('ongewijzigd@example.test')
        ->and(DB::table('password_reset_tokens')->where('email', $oldEmail)->exists())->toBeFalse();
    $this->assertAuthenticatedAs($fresh);
    Notification::assertSentTo($fresh, VerifyEmailAddress::class);
    $this->get($oldLink)->assertForbidden();
    $newLink = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $fresh->id, 'hash' => sha1($fresh->email)]);
    $this->get($newLink)->assertRedirect(route('account.index'));
    expect($fresh->fresh()->hasVerifiedEmail())->toBeTrue();
});

test('verification delivery failure never verifies or reverts the changed email', function () {
    $user = profileSettingsUser();
    Notification::shouldReceive('send')->once()->andThrow(new RuntimeException('Synthetic transport failure'));
    $this->actingAs($user)->patch(route('account.profile.update'), [
        'name' => $user->name, 'email' => 'new-mail@example.test', 'current_password' => 'OldPassword123',
    ])->assertRedirect(route('account.profile.edit'))->assertSessionHas('verification_error');
    expect($user->fresh()->email)->toBe('new-mail@example.test')->and($user->fresh()->hasVerifiedEmail())->toBeFalse();
    $this->assertAuthenticatedAs($user);
});

test('password changes require current password confirmation and existing password strength rules', function () {
    $user = profileSettingsUser();
    foreach ([
        ['current_password' => 'wrong', 'password' => 'NewPassword123', 'password_confirmation' => 'NewPassword123'],
        ['current_password' => 'OldPassword123', 'password' => 'weak', 'password_confirmation' => 'weak'],
        ['current_password' => 'OldPassword123', 'password' => 'NewPassword123', 'password_confirmation' => 'different'],
    ] as $data) {
        $this->actingAs($user)->put(route('account.profile.password'), $data)->assertSessionHasErrorsIn('passwordUpdate');
        expect(Hash::check('OldPassword123', $user->fresh()->password))->toBeTrue();
        expect(session()->hasOldInput('password'))->toBeFalse();
        expect(session()->hasOldInput('current_password'))->toBeFalse();
    }
});

test('successful password change preserves the current session and invalidates reset and remember tokens', function () {
    $user = profileSettingsUser();
    $token = Password::createToken($user);
    $this->actingAs($user)->put(route('account.profile.password'), [
        'current_password' => 'OldPassword123', 'password' => 'NewPassword123', 'password_confirmation' => 'NewPassword123',
    ])->assertRedirect(route('account.profile.edit'))->assertSessionHasNoErrors();
    $fresh = $user->fresh();
    expect(Hash::check('NewPassword123', $fresh->password))->toBeTrue()
        ->and(Hash::check('OldPassword123', $fresh->password))->toBeFalse()
        ->and($fresh->remember_token)->not->toBe('old-remember-token')
        ->and(Password::tokenExists($fresh, $token))->toBeFalse();
    $this->assertAuthenticatedAs($fresh);
    $this->get(route('account.profile.edit'))->assertOk()->assertDontSee('NewPassword123')->assertDontSee($fresh->password);
});

test('profile pages are non-indexable and sensitive fields have distinct accessible IDs', function () {
    $this->actingAs(profileSettingsUser())->get(route('account.profile.edit'))
        ->assertOk()->assertSee('Profielinstellingen')->assertSee('noindex, nofollow')
        ->assertSee('id="profile-current-password"', false)->assertSee('id="password-current-password"', false);
});

test('profile writes share a per-user rate limit', function () {
    $user = profileSettingsUser();
    foreach (range(1, 6) as $number) {
        $this->actingAs($user)->patch(route('account.profile.update'), ['name' => 'Naam '.$number, 'email' => $user->email])->assertRedirect();
    }
    $this->patch(route('account.profile.update'), ['name' => 'Te veel', 'email' => $user->email])->assertStatus(429);
});
