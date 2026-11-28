<?php

namespace App\Domain\Platform\Services;

use App\Domain\Platform\Exceptions\PlatformException;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Web sessions of platform users. A session ID is a credential, so only its SHA-256 leaves the
 * server and the payload never does.
 */
final class PlatformSessionDirectory
{
    public function __construct(private readonly PlatformMfaSession $mfa) {}

    /**
     * @return array{0: list<array<string, mixed>>, 1: LengthAwarePaginator<int, \stdClass>}
     */
    public function active(?int $userId, int $perPage, ?string $currentSessionId): array
    {
        $page = $this->table()
            ->whereIn('user_id', User::query()->where('is_platform_admin', true)->select('id'))
            ->where('last_activity', '>=', $this->oldestActive())
            ->when($userId !== null, fn (Builder $query) => $query->where('user_id', $userId))
            ->orderByDesc('last_activity')
            ->orderBy('id')
            ->paginate($perPage, ['id', 'user_id', 'ip_address', 'user_agent', 'last_activity', 'payload']);

        $users = User::query()->whereIn('id', collect($page->items())->pluck('user_id'))->get()->keyBy('id');

        $rows = array_map(function (\stdClass $row) use ($users, $currentSessionId): array {
            /** @var User $user */
            $user = $users[$row->user_id];
            $key = hash('sha256', (string) $row->id);

            return [
                'id' => $key,
                'reference' => substr($key, 0, 8),
                'user' => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'platform_role' => $user->platform_role?->value],
                'ip_address' => $row->ip_address,
                'user_agent' => $row->user_agent,
                'last_activity_at' => Carbon::createFromTimestampUTC((int) $row->last_activity)->toIso8601String(),
                'mfa_verified' => $this->mfa->satisfiedBy($this->attributes((string) $row->payload), $user),
                'current' => $currentSessionId !== null && hash_equals((string) $row->id, $currentSessionId),
            ];
        }, array_values($page->items()));

        return [$rows, $page];
    }

    /**
     * @param  list<int>  $userIds
     * @return array<int, array{count: int, last_seen_at: string}>
     */
    public function summary(array $userIds): array
    {
        if (! $this->available() || $userIds === []) {
            return [];
        }

        return $this->table()
            ->whereIn('user_id', $userIds)
            ->where('last_activity', '>=', $this->oldestActive())
            ->groupBy('user_id')
            ->get(['user_id', DB::raw('count(*) as total'), DB::raw('max(last_activity) as seen')])
            ->mapWithKeys(fn (\stdClass $row): array => [(int) $row->user_id => [
                'count' => (int) $row->total,
                'last_seen_at' => Carbon::createFromTimestampUTC((int) $row->seen)->toIso8601String(),
            ]])
            ->all();
    }

    /** @return bool whether the revoked session is the caller's own */
    public function revokeOne(User $user, string $key, ?string $currentSessionId): bool
    {
        $row = $this->table()->where('user_id', $user->id)->whereRaw('SHA2(id, 256) = ?', [$key])->first(['id']);
        if ($row === null) {
            throw new PlatformException('Session not found for this user.', 'session_not_found', 404);
        }
        $this->table()->where('id', $row->id)->delete();

        return $currentSessionId !== null && hash_equals((string) $row->id, $currentSessionId);
    }

    /**
     * Ends every web session and bearer token of the account.
     *
     * @return array{sessions: int, tokens: int}
     */
    public function revokeAll(User $user): array
    {
        $sessions = $this->table()->where('user_id', $user->id)->delete();
        $tokens = (int) $user->tokens()->delete();
        $user->forceFill(['mfa_passed_at' => null])->save();

        return ['sessions' => $sessions, 'tokens' => $tokens];
    }

    /** Ends the account's other web sessions, keeping the one making the request. */
    public function revokeOthers(User $user, string $keepSessionId): int
    {
        return $this->available()
            ? $this->table()->where('user_id', $user->id)->where('id', '!=', $keepSessionId)->delete()
            : 0;
    }

    /** Revocation needs server-side sessions; other drivers fail closed. */
    public function assertAvailable(): void
    {
        if (! $this->available()) {
            throw new PlatformException('Session management needs the database session driver.', 'sessions_unavailable', 409);
        }
    }

    private function available(): bool
    {
        return config('session.driver') === 'database';
    }

    private function table(): Builder
    {
        return DB::connection(config('session.connection'))->table((string) config('session.table', 'sessions'));
    }

    private function oldestActive(): int
    {
        return now()->subMinutes((int) config('session.lifetime'))->getTimestamp();
    }

    /**
     * @return array<array-key, mixed>
     */
    private function attributes(string $payload): array
    {
        try {
            $data = (string) base64_decode($payload, true);
            if (config('session.encrypt')) {
                $data = Crypt::decryptString($data);
            }
            $decoded = config('session.serialization', 'php') === 'json'
                ? json_decode($data, true)
                : unserialize($data, ['allowed_classes' => false]);

            return is_array($decoded) ? $decoded : [];
        } catch (Throwable) {
            return [];
        }
    }
}
