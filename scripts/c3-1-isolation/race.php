<?php

declare(strict_types=1);

/*
 * Two real processes against the disposable database.
 *   setup <round>                      prepares an invitation and two lone active super admins
 *   accept <token> <startAt>           accepts the invitation at the given time
 *   deactivate <target> <actor> <startAt>
 *   demote <target> <actor> <startAt>       role change to support
 *   reset <target> <actor> <startAt>        MFA reset of another super admin
 *   code <user>                             issues recovery codes and prints one
 *   recover <user> <code> <startAt>         spends a recovery code
 *   supers                                  active super admins, and those with MFA
 *   check <round>                      reports what the two processes left behind
 */

use App\Domain\Platform\Exceptions\PlatformException;
use App\Domain\Platform\Models\PlatformInvitation;
use App\Domain\Platform\Services\PlatformInvitationService;
use App\Domain\Platform\Services\PlatformRecoveryCodes;
use App\Domain\Platform\Services\PlatformUserService;
use App\Domain\Tenancy\Enums\PlatformRole;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/guard.php';

$app = c31_app();
$app->make(Kernel::class)->bootstrap();
c31_require_verified($app);
config(['session.driver' => 'database']);

$mode = $argv[1] ?? '';
$wait = function (string $startAt): void {
    while (microtime(true) < (float) $startAt) {
        usleep(200);
    }
};

if ($mode === 'setup') {
    $round = (int) $argv[2];
    User::query()->where('is_platform_admin', true)->update(['status' => 'inactive']);
    $a = User::factory()->platformAdmin()->create(['platform_role' => PlatformRole::SuperAdmin]);
    $b = User::factory()->platformAdmin()->create(['platform_role' => PlatformRole::SuperAdmin]);
    $token = str_pad('race'.$round, 64, 'z');
    $email = 'race'.$round.'@transportpro.test';
    PlatformInvitation::query()->create([
        'name' => 'Race', 'email' => $email, 'open_email' => $email, 'platform_role' => PlatformRole::Support,
        'token_hash' => hash('sha256', $token), 'expires_at' => now()->addHour(), 'last_sent_at' => now(),
    ]);
    echo "$token {$a->id} {$b->id}".PHP_EOL;
    exit(0);
}

if ($mode === 'code') {
    echo app(PlatformRecoveryCodes::class)->generate(User::query()->findOrFail((int) $argv[2]))[0].PHP_EOL;
    exit(0);
}

if ($mode === 'supers') {
    $active = User::query()->where('is_platform_admin', true)->where('platform_role', 'super_admin')->where('status', 'active')->get();
    echo $active->count().' '.$active->filter(fn (User $user): bool => $user->hasMfaEnabled())->count().PHP_EOL;
    exit(0);
}

if ($mode === 'check') {
    $email = 'race'.(int) $argv[2].'@transportpro.test';
    echo User::query()->where('email', $email)->count().' '.User::query()->where('is_platform_admin', true)
        ->where('platform_role', 'super_admin')->where('status', 'active')->count().PHP_EOL;
    exit(0);
}

try {
    if ($mode === 'accept') {
        $wait($argv[3]);
        app(PlatformInvitationService::class)->accept($argv[2], 'A-race-password-1');
    } elseif (in_array($mode, ['deactivate', 'demote', 'reset'], true)) {
        [$target, $actor] = [User::query()->findOrFail((int) $argv[2]), User::query()->findOrFail((int) $argv[3])];
        $wait($argv[4]);
        $service = app(PlatformUserService::class);
        match ($mode) {
            'deactivate' => $service->deactivate($target, $actor),
            'demote' => $service->changeRole($target, PlatformRole::Support, $actor),
            'reset' => $service->resetMfa($target, $actor),
        };
    } elseif ($mode === 'recover') {
        $user = User::query()->findOrFail((int) $argv[2]);
        $wait($argv[4]);
        echo app(PlatformRecoveryCodes::class)->consume($user, $argv[3]) ? 'ok'.PHP_EOL : 'refused'.PHP_EOL;
        exit(0);
    } else {
        c31_fail('unknown race mode');
    }
    echo 'ok'.PHP_EOL;
} catch (PlatformException $exception) {
    echo $exception->errorCode.PHP_EOL;
} catch (Throwable $exception) {
    echo 'error:'.$exception::class.PHP_EOL;
}
