<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;

require dirname(__DIR__, 3).'/vendor/autoload.php';

$app = require dirname(__DIR__, 3).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$database = (string) config('database.connections.sqlite.database');
$testingDirectory = realpath(dirname(__DIR__, 3).'/storage/framework/testing');
$databaseDirectory = realpath(dirname($database));

if (app()->environment() !== 'testing'
    || $testingDirectory === false
    || $databaseDirectory !== $testingDirectory
    || pathinfo($database, PATHINFO_EXTENSION) !== 'sqlite') {
    fwrite(STDERR, "Refusing to create an auth link outside the isolated browser database.\n");
    exit(1);
}

[$script, $type, $email] = array_pad($argv, 3, null);
$user = User::query()->where('email', $email)->firstOrFail();

$url = match ($type) {
    'verification' => URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
        'id' => $user->id,
        'hash' => sha1($user->getEmailForVerification()),
    ]),
    'verification-expired' => URL::temporarySignedRoute('verification.verify', now()->subMinute(), [
        'id' => $user->id,
        'hash' => sha1($user->getEmailForVerification()),
    ]),
    'password-reset' => route('password.reset', [
        'token' => Password::createToken($user),
        'email' => $user->email,
    ]),
    'password-reset-expired' => (function () use ($user): string {
        $token = Password::createToken($user);
        DB::table('password_reset_tokens')
            ->where('email', $user->email)
            ->update(['created_at' => now()->subMinutes(61)]);

        return route('password.reset', ['token' => $token, 'email' => $user->email]);
    })(),
    default => throw new InvalidArgumentException('Unknown auth-link type.'),
};

echo $url;
