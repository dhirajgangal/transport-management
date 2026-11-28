<?php

namespace App\Domain\Platform\Services;

use App\Domain\Platform\Exceptions\PlatformException;
use App\Domain\Platform\Mail\PlatformInvitationMail;
use App\Domain\Platform\Models\PlatformInvitation;
use App\Domain\Tenancy\Enums\PlatformRole;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Single-use platform invitations (owner decision D2): 72-hour expiry, hashed tokens, no
 * temporary-password fallback. A mail failure rolls the change back.
 */
final class PlatformInvitationService
{
    public const TTL_HOURS = 72;

    private const TEST_TRANSPORTS = ['log', 'array'];

    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * What happens to invitation mail. `real_delivery` means a delivering transport is configured; it
     * does not prove that a message arrives. Test transports are usable only in local and testing.
     *
     * @return array{mailer: string, real_delivery: bool, available: bool}
     */
    public function deliveryStatus(): array
    {
        $mailer = (string) config('mail.default');
        $real = $this->delivers($mailer);
        $localLink = in_array(parse_url((string) config('platform.super_admin_url'), PHP_URL_HOST), ['localhost', '127.0.0.1', null, false], true);
        $testEnvironment = app()->environment(['local', 'testing']);

        return [
            'mailer' => $mailer,
            'real_delivery' => $real,
            'available' => $testEnvironment || ($real && ! $localLink),
        ];
    }

    public function invite(string $name, string $email, PlatformRole $role, User $actor): PlatformInvitation
    {
        $this->assertDeliveryAvailable();
        $email = Str::lower(trim($email));

        try {
            return DB::transaction(function () use ($name, $email, $role, $actor): PlatformInvitation {
                $this->assertEmailFree($email);
                $open = PlatformInvitation::query()->where('open_email', $email)->lockForUpdate()->first();
                if ($open !== null) {
                    if ($open->state() === 'pending') {
                        throw new PlatformException('An invitation for this email is already open. Resend or revoke it.', 'invitation_pending', 409);
                    }
                    $this->close($open, $actor);
                }

                $token = Str::random(64);
                $invitation = PlatformInvitation::query()->create([
                    'name' => trim($name),
                    'email' => $email,
                    'open_email' => $email,
                    'platform_role' => $role,
                    'token_hash' => $this->hash($token),
                    'invited_by_user_id' => $actor->id,
                    'expires_at' => now()->addHours(self::TTL_HOURS),
                    'last_sent_at' => now(),
                    'accepted_at' => null,
                    'accepted_user_id' => null,
                    'revoked_at' => null,
                    'revoked_by_user_id' => null,
                ]);
                $this->record('platform.invitation.created', $actor, $invitation);
                $this->send($invitation, $token);

                return $invitation;
            });
        } catch (UniqueConstraintViolationException) {
            throw new PlatformException('An invitation for this email is already open. Resend or revoke it.', 'invitation_pending', 409);
        }
    }

    /** Issues a new token and expiry. The earlier link stops working. */
    public function resend(int $invitationId, User $actor): PlatformInvitation
    {
        $this->assertDeliveryAvailable();

        return DB::transaction(function () use ($invitationId, $actor): PlatformInvitation {
            $invitation = $this->lock($invitationId);
            if (in_array($invitation->state(), ['accepted', 'revoked'], true)) {
                throw new PlatformException('This invitation can no longer be sent.', 'invitation_closed', 409);
            }
            $this->assertEmailFree($invitation->email);

            $token = Str::random(64);
            $invitation->forceFill([
                'token_hash' => $this->hash($token),
                'expires_at' => now()->addHours(self::TTL_HOURS),
                'last_sent_at' => now(),
            ])->save();
            $this->record('platform.invitation.resent', $actor, $invitation);
            $this->send($invitation, $token);

            return $invitation;
        });
    }

    public function revoke(int $invitationId, User $actor): PlatformInvitation
    {
        return DB::transaction(function () use ($invitationId, $actor): PlatformInvitation {
            $invitation = $this->lock($invitationId);
            if ($invitation->accepted_at !== null) {
                throw new PlatformException('This invitation was already accepted. Deactivate the user instead.', 'invitation_closed', 409);
            }
            if ($invitation->revoked_at === null) {
                $this->close($invitation, $actor);
                $this->record('platform.invitation.revoked', $actor, $invitation);
            }

            return $invitation;
        });
    }

    public function inspect(string $token): PlatformInvitation
    {
        return $this->usable(PlatformInvitation::query()->where('token_hash', $this->hash($token))->first());
    }

    /** Creates the account. The row lock lets exactly one request use a token. */
    public function accept(string $token, string $password): User
    {
        try {
            return DB::transaction(function () use ($token, $password): User {
                $invitation = $this->usable(
                    PlatformInvitation::query()->where('token_hash', $this->hash($token))->lockForUpdate()->first(),
                );
                $this->assertEmailFree($invitation->email);

                $user = new User;
                $user->forceFill([
                    'name' => $invitation->name,
                    'email' => $invitation->email,
                    'email_verified_at' => now(),
                    'password' => Hash::make($password),
                    'status' => 'active',
                    'is_platform_admin' => true,
                    'platform_role' => $invitation->platform_role,
                ])->save();

                $invitation->forceFill(['accepted_at' => now(), 'accepted_user_id' => $user->id, 'open_email' => null])->save();
                $this->record('platform.invitation.accepted', $user, $invitation);

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            throw new PlatformException('An account already uses this email.', 'email_in_use', 409);
        }
    }

    private function usable(?PlatformInvitation $invitation): PlatformInvitation
    {
        if ($invitation === null) {
            throw new PlatformException('This invitation link is not valid.', 'invitation_invalid', 404);
        }

        return match ($invitation->state()) {
            'accepted' => throw new PlatformException('This invitation was already used.', 'invitation_used', 410),
            'revoked' => throw new PlatformException('This invitation was withdrawn.', 'invitation_revoked', 410),
            'expired' => throw new PlatformException('This invitation has expired.', 'invitation_expired', 410),
            default => $invitation,
        };
    }

    private function lock(int $invitationId): PlatformInvitation
    {
        return PlatformInvitation::query()->whereKey($invitationId)->lockForUpdate()->first()
            ?? throw new PlatformException('Invitation not found.', 'invitation_not_found', 404);
    }

    private function close(PlatformInvitation $invitation, User $actor): void
    {
        $invitation->forceFill(['revoked_at' => now(), 'revoked_by_user_id' => $actor->id, 'open_email' => null])->save();
    }

    private function assertEmailFree(string $email): void
    {
        if (User::query()->where('email', $email)->exists()) {
            throw new PlatformException('An account already uses this email.', 'email_in_use', 409);
        }
    }

    private function assertDeliveryAvailable(): void
    {
        if (! $this->deliveryStatus()['available']) {
            throw new PlatformException('Invitation email delivery is not configured.', 'mail_delivery_unavailable', 503);
        }
    }

    private function delivers(string $mailer, int $depth = 0): bool
    {
        $config = config('mail.mailers.'.$mailer);
        $transport = is_array($config) ? ($config['transport'] ?? null) : null;
        if (! is_string($transport) || in_array($transport, self::TEST_TRANSPORTS, true)) {
            return false;
        }
        // Composite mailers deliver only if every member does; a log fallback would store the token.
        if (in_array($transport, ['failover', 'roundrobin'], true)) {
            $members = (array) ($config['mailers'] ?? []);

            return $depth < 3 && $members !== []
                && array_filter($members, fn ($member): bool => ! $this->delivers((string) $member, $depth + 1)) === [];
        }

        return true;
    }

    private function send(PlatformInvitation $invitation, string $token): void
    {
        $url = rtrim((string) config('platform.super_admin_url'), '/').'/accept-invitation#token='.$token;

        try {
            Mail::to($invitation->email)->send(new PlatformInvitationMail(
                $invitation->name,
                $url,
                $invitation->expires_at->utc()->format('j M Y H:i').' UTC',
            ));
        } catch (Throwable $exception) {
            // Only the exception class: a transport message could echo the mail body and its token.
            Log::warning('Platform invitation mail failed', ['invitation_id' => $invitation->id, 'exception' => $exception::class]);

            throw new PlatformException('The invitation email could not be sent. Nothing was changed.', 'mail_delivery_failed', 502);
        }
    }

    private function record(string $action, User $actor, PlatformInvitation $invitation): void
    {
        $this->auditLogger->log($action, $actor, null, $invitation, [
            'email' => $invitation->email,
            'platform_role' => $invitation->platform_role->value,
        ]);
    }

    private function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
