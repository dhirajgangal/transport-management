<?php

namespace App\Domain\Tenancy\Services;

use App\Domain\Shared\Exceptions\DomainConflictException;
use App\Domain\Tenancy\Mail\AccountSecurityMail;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Throwable;

/**
 * Everything an owner receives by email: codes that confirm an email or a phone, single-use PIN links
 * and security notices. Only hashes of codes and links are stored, and neither is ever logged.
 */
final class AccountRecoveryService
{
    public const RESET_MINUTES = 15;

    public const SETUP_MINUTES = 1440;

    public const CODE_MINUTES = 10;

    public const CODE_TRIES = 5;

    /** Codes one person can be sent in an hour. */
    private const CODES_PER_HOUR = 6;

    /** False when mail would go nowhere, or into a log file where a link or code could be read. */
    public function canDeliver(): bool
    {
        $transport = (string) config('mail.mailers.'.config('mail.default').'.transport');
        if ($transport === '' || $transport === 'log' || ($transport === 'array' && ! app()->runningUnitTests())) {
            return false;
        }

        return ! app()->isProduction() || str_starts_with((string) config('auth_policy.link_url'), 'https://');
    }

    public function assertCanDeliver(): void
    {
        if (! $this->canDeliver()) {
            throw new DomainConflictException('mail_not_configured', 'Email is not set up on the server yet. Ask your TransportPro provider.', [], 503);
        }
    }

    public static function hint(?string $email): string
    {
        [$name, $domain] = array_pad(explode('@', (string) $email, 2), 2, '');

        return $name === '' ? '' : mb_substr($name, 0, 2).'***@'.$domain;
    }

    /** Emails a 6-digit code. Asking again within a minute keeps the code already sent. */
    public function sendCode(User $user, string $email, string $purpose, ?string $deviceKey = null): void
    {
        $this->assertCanDeliver();
        $recent = $this->open($user->id, $purpose)->where('email', $email)->where('device_key', $deviceKey)
            ->where('attempts', 0)->where('created_at', '>', now()->subMinute())->exists();
        if ($recent) {
            return;
        }
        $limit = 'account-code:'.$user->id;
        if (RateLimiter::tooManyAttempts($limit, self::CODES_PER_HOUR)) {
            throw new DomainConflictException('code_limit', 'Too many codes were sent. Try again later.', [], 429);
        }
        RateLimiter::hit($limit, 3600);

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $this->open($user->id, $purpose)->delete();
        $this->insert($user->id, $purpose, $this->codeHash($user->id, $purpose, $code), $email, $deviceKey, self::CODE_MINUTES);
        if (! $this->deliver($user, $email, 'code', code: $code, minutes: self::CODE_MINUTES)) {
            $this->open($user->id, $purpose)->delete();

            throw new DomainConflictException('mail_failed', 'The email could not be sent. Try again.', [], 503);
        }
    }

    /** The email the code was sent to, once, or null. A few wrong tries end the code. */
    public function useCode(User $user, string $purpose, string $code, ?string $deviceKey = null): ?string
    {
        return DB::transaction(function () use ($user, $purpose, $code, $deviceKey): ?string {
            $row = $this->open($user->id, $purpose)->where('device_key', $deviceKey)->lockForUpdate()->first();
            if ($row === null || $row->attempts >= self::CODE_TRIES) {
                return null;
            }
            if (! hash_equals($row->token_hash, $this->codeHash($user->id, $purpose, $code))) {
                DB::table('account_tokens')->where('id', $row->id)->update(['attempts' => $row->attempts + 1]);

                return null;
            }
            DB::table('account_tokens')->where('id', $row->id)->update(['used_at' => now()]);

            return (string) $row->email;
        });
    }

    /** A new link replaces any earlier one. */
    public function sendLink(User $user, string $purpose): bool
    {
        if (! $this->canDeliver() || $user->email === null) {
            return false;
        }
        $token = Str::random(64);
        $minutes = $purpose === 'setup' ? self::SETUP_MINUTES : self::RESET_MINUTES;
        $this->endLinks($user->id);
        $this->insert($user->id, $purpose, hash('sha256', $token), $user->email, null, $minutes);
        // After "#": the browser keeps the token to itself, so it is in no server or proxy log.
        $url = rtrim((string) config('auth_policy.link_url'), '/').'/account/pin?lang='.$user->locale.'#'.$token;

        return $this->deliver($user, $user->email, $purpose, url: $url, minutes: $minutes);
    }

    /** The owner a link belongs to while it still works. */
    public function userForLink(string $token, bool $consume = false): ?User
    {
        return DB::transaction(function () use ($token, $consume): ?User {
            $row = DB::table('account_tokens')
                ->where('token_hash', hash('sha256', $token))
                ->whereIn('purpose', ['reset', 'setup'])
                ->whereNull('used_at')
                ->where('expires_at', '>', now())
                ->lockForUpdate()
                ->first();
            $user = $row === null ? null : User::query()->where('status', 'active')->find($row->user_id);
            // An email changed since the link was sent ends the link.
            if ($user === null || $user->email !== $row->email) {
                return null;
            }
            if ($consume) {
                DB::table('account_tokens')->where('id', $row->id)->update(['used_at' => now()]);
            }

            return $user;
        });
    }

    public function endLinks(int $userId): void
    {
        DB::table('account_tokens')->where('user_id', $userId)->whereIn('purpose', ['reset', 'setup'])->whereNull('used_at')->update(['used_at' => now()]);
    }

    /** A security notice. Nothing fails when it cannot be sent. */
    public function notify(User $user, string $type, ?string $email = null): void
    {
        $email ??= $user->email;
        if ($email !== null && $this->canDeliver()) {
            $this->deliver($user, $email, $type);
        }
    }

    private function deliver(User $user, string $email, string $type, ?string $code = null, ?string $url = null, ?int $minutes = null): bool
    {
        try {
            Mail::to($email)->send((new AccountSecurityMail($type, $user->name, $code, $url, $minutes))->locale($user->locale ?: 'en'));

            return true;
        } catch (Throwable $e) {
            // The reason only: the message holds the code or link and is never logged.
            Log::warning('Account email was not sent', ['type' => $type, 'error' => $e::class]);

            return false;
        }
    }

    private function open(int $userId, string $purpose): Builder
    {
        return DB::table('account_tokens')->where('user_id', $userId)->where('purpose', $purpose)
            ->whereNull('used_at')->where('expires_at', '>', now());
    }

    private function insert(int $userId, string $purpose, string $hash, string $email, ?string $deviceKey, int $minutes): void
    {
        DB::table('account_tokens')->insert([
            'user_id' => $userId, 'purpose' => $purpose, 'token_hash' => $hash, 'email' => $email,
            'device_key' => $deviceKey, 'expires_at' => now()->addMinutes($minutes), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function codeHash(int $userId, string $purpose, string $code): string
    {
        return hash_hmac('sha256', $userId.'|'.$purpose.'|'.$code, (string) config('app.key'));
    }
}
