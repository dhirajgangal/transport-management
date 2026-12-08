<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * How many PINs each secret still protects, so an old PIN key (or a previous APP_KEY) is removed only
 * once nothing uses it. A PIN moves to the current key the next time it is typed.
 */
class PinKeysCommand extends Command
{
    protected $signature = 'pin:keys';

    protected $description = 'Count stored PINs per PIN key';

    public function handle(): int
    {
        $query = fn (string $table) => DB::table($table)->whereNotNull('pin_hash')->selectRaw("COALESCE(pin_key_id, 'app') as key_id");
        // Staff and driver PINs live on memberships; owner PINs on users.
        $rows = DB::query()->fromSub($query('company_memberships')->unionAll($query('users')), 'stored')
            ->selectRaw('key_id, COUNT(*) as pins')->groupBy('key_id')->orderBy('key_id')->get();
        $configured = array_keys((array) config('pin.keys', []));
        $this->line('Current key: '.config('pin.current', 'app'));
        $this->table(['Key', 'PINs', 'Configured'], $rows->map(fn ($row): array => [
            $row->key_id,
            (string) $row->pins,
            $row->key_id === 'app' || in_array($row->key_id, $configured, true) ? 'yes' : 'MISSING',
        ])->all());

        return self::SUCCESS;
    }
}
