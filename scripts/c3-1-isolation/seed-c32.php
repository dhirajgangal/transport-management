<?php

declare(strict_types=1);

/* Synthetic platform operators for C3.2 browser checks. Refuses a database that already holds users. */

use App\Domain\Shared\Support\Totp;
use App\Domain\Tenancy\Enums\PlatformRole;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Hash;

require __DIR__.'/guard.php';

$app = c31_app();
$app->make(Kernel::class)->bootstrap();
c31_require_verified($app);

if (User::query()->exists()) {
    c31_fail('the disposable database is already seeded');
}
$password = c31_env('C31_PASSWORD');
if (strlen($password) < 12) {
    c31_fail('C31_PASSWORD is missing');
}

$operator = function (string $key, string $name, PlatformRole $role, bool $mfa) use ($password): array {
    $secret = $mfa ? Totp::generateSecret() : null;
    $user = User::factory()->platformAdmin()->create([
        'name' => $name, 'email' => 'c32-'.$key.'@transportpro.test', 'password' => Hash::make($password), 'platform_role' => $role,
        'mfa_secret' => $secret, 'mfa_confirmed_at' => $mfa ? now() : null,
    ]);

    return ['id' => $user->id, 'email' => $user->email, 'secret' => $secret];
};

echo json_encode([
    'admin' => $operator('admin', 'C32 Super Admin', PlatformRole::SuperAdmin, true),
    'second' => $operator('second', 'C32 Second Admin', PlatformRole::SuperAdmin, true),
    // A super admin who has not set up MFA yet.
    'fresh' => $operator('fresh', 'C32 Fresh Admin', PlatformRole::SuperAdmin, false),
    // An account from before MFA became mandatory.
    'legacy' => $operator('legacy', 'C32 Legacy Support', PlatformRole::Support, false),
]).PHP_EOL;
