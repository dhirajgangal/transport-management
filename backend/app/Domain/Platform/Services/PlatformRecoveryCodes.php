<?php

namespace App\Domain\Platform\Services;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Ten single-use codes that stand in for the authenticator. Plaintext exists only in the return
 * value of generate().
 */
final class PlatformRecoveryCodes
{
    public const COUNT = 10;

    private const ALPHABET = 'ABCDEFGHJKMNPQRSTVWXYZ23456789';

    private const LENGTH = 16;

    /**
     * Replaces every earlier code.
     *
     * @return list<string>
     */
    public function generate(User $user): array
    {
        return DB::transaction(function () use ($user): array {
            User::query()->whereKey($user->id)->lockForUpdate()->first();
            $this->clear($user);
            $codes = [];
            while (count($codes) < self::COUNT) {
                $code = '';
                for ($i = 0; $i < self::LENGTH; $i++) {
                    $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
                }
                $codes[$code] = implode('-', str_split($code, 4));
            }
            $now = now();
            $this->table()->insert(array_map(
                fn (string $code): array => ['user_id' => $user->id, 'code_hash' => $this->hash($code), 'created_at' => $now],
                array_keys($codes),
            ));

            return array_values($codes);
        });
    }

    /** True exactly once per code: the conditional update lets only one request claim it. */
    public function consume(User $user, string $code): bool
    {
        return $this->table()
            ->where('user_id', $user->id)
            ->where('code_hash', $this->hash($code))
            ->whereNull('used_at')
            ->update(['used_at' => now()]) === 1;
    }

    public function clear(User $user): void
    {
        $this->table()->where('user_id', $user->id)->delete();
    }

    /**
     * @return array{remaining: int, total: int, generated_at: string|null}
     */
    public function status(User $user): array
    {
        $generated = $this->table()->where('user_id', $user->id)->max('created_at');

        return [
            'remaining' => $this->table()->where('user_id', $user->id)->whereNull('used_at')->count(),
            'total' => $this->table()->where('user_id', $user->id)->count(),
            'generated_at' => $generated === null ? null : Carbon::parse((string) $generated, 'UTC')->toIso8601String(),
        ];
    }

    private function table(): Builder
    {
        return DB::table('platform_recovery_codes');
    }

    /** Case, spaces and hyphens do not matter when a code is typed back. */
    private function hash(string $code): string
    {
        return hash('sha256', strtoupper((string) preg_replace('/[\s-]+/', '', $code)));
    }
}
