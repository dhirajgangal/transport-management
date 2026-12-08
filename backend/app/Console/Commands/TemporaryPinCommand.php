<?php

namespace App\Console\Commands;

use App\Domain\Shared\Exceptions\DomainConflictException;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Models\CompanyMembership;
use App\Domain\Tenancy\Services\PinAccessService;
use App\Domain\Tenancy\Services\TemporaryPinService;
use App\Models\User;
use Illuminate\Console\Command;

/**
 * Account recovery from the server when the Super Admin cannot be used (UAT-021). The same service
 * as the panel. The PIN is never an argument or option, so it cannot reach the shell history.
 */
class TemporaryPinCommand extends Command
{
    protected $signature = 'pin:temporary
        {user : The user id, email or mobile number}
        {--company= : Company id, when the user belongs to more than one}
        {--reason= : Why the PIN is being reset (asked when not given)}
        {--generate : Generate the PIN instead of typing it}';

    protected $description = 'Issue a temporary 6-digit PIN for one existing mobile user';

    public function handle(TemporaryPinService $temporary, PinAccessService $pins): int
    {
        if (! $this->input->isInteractive()) {
            $this->error('Run this in an interactive terminal: it asks for confirmation.');

            return self::FAILURE;
        }
        $identifier = trim((string) $this->argument('user'));
        $users = User::query()
            ->where(fn ($q) => $q->where('email', $identifier)
                ->orWhere(fn ($m) => strlen(PinAccessService::normalizeMobile($identifier)) === 10
                    ? $m->whereIn('mobile', $pins->storedForms($identifier))
                    : $m->whereKey(ctype_digit($identifier) ? (int) $identifier : 0)))
            ->get();
        if ($users->count() !== 1) {
            $this->error($users->isEmpty() ? 'No user matches. Nothing was changed.' : 'More than one user matches. Use the user id.');

            return self::FAILURE;
        }
        $user = $users->first();
        $memberships = CompanyMembership::query()->with('company')->where('user_id', $user->id)
            ->where('status', MembershipStatus::Active->value)->get();
        $this->line("User #{$user->id}  {$user->name}  mobile: ".($user->mobile ?? 'none').'  account: '.$user->status);
        $this->table(['Company id', 'Company', 'Role', 'Login', 'Company status'], $memberships->map(fn (CompanyMembership $m): array => [
            $m->company_id, $m->company?->name, $m->role->value,
            $m->login_disabled_at === null ? 'enabled' : 'DISABLED', $m->company?->status->value,
        ])->all());

        $companyId = $this->option('company') !== null ? (int) $this->option('company') : ($memberships->count() === 1 ? $memberships->first()->company_id : 0);
        $membership = $memberships->firstWhere('company_id', $companyId);
        if ($membership === null) {
            $this->error('Name one of the companies above with --company. Nothing was changed.');

            return self::FAILURE;
        }
        $reason = trim((string) ($this->option('reason') ?? $this->ask('Reason for the reset')));
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 500) {
            $this->error('A reason of 5 to 500 characters is required. Nothing was changed.');

            return self::FAILURE;
        }
        $mobile = (string) $this->ask('Type the mobile number the person will sign in with, to confirm it');

        $pin = null;
        if (! $this->option('generate')) {
            $pin = (string) $this->secret('Temporary 6-digit PIN (hidden)');
            if (! hash_equals($pin, (string) $this->secret('Type it again'))) {
                $this->error('The two PINs do not match. Nothing was changed.');

                return self::FAILURE;
            }
        }
        $this->warn('The current PIN of this role stops working and its sessions are signed out. Verify who is asking before you continue.');
        if (! $this->confirm("Issue a temporary PIN for {$user->name} ({$membership->role->value}, {$membership->company?->name})?", false)) {
            $this->line('Cancelled. Nothing was changed.');

            return self::FAILURE;
        }

        try {
            $issued = $temporary->issue($membership, $pin, $mobile, $reason, null, 'cli');
        } catch (DomainConflictException $e) {
            $this->error($e->getMessage().' Nothing was changed.');

            return self::FAILURE;
        }

        $this->info("Done. Mobile {$issued['mobile']}, works once until {$issued['expires_at']->timezone('Asia/Kolkata')->format('d M H:i')} IST. Sessions signed out: {$issued['sessions_revoked']}.");
        if ($pin === null) {
            // Written to this terminal only: not to a log file.
            $this->line("Temporary PIN (shown once): {$issued['pin']}");
        }

        return self::SUCCESS;
    }
}
