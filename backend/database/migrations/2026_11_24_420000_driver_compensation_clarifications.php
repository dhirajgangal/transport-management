<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ADR-037 — client clarifications: correct daily-rate default; clear 7-day caps on company defaults.
 * Does not rewrite historical compensation entry snapshots.
 * Schema nullability for max_selectable_days is in 230000 for fresh installs.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('driver_compensation_rates')) {
            return;
        }

        // Existing installs created the column NOT NULL DEFAULT 7 — make nullable without doctrine/dbal.
        DB::statement('ALTER TABLE driver_compensation_rates MODIFY max_selectable_days SMALLINT UNSIGNED NULL');

        // Correct incorrect company-default daily-rate seed (2400 → 1400) without touching entries.
        DB::table('driver_compensation_rates')
            ->whereNull('driver_id')
            ->where('is_company_default', true)
            ->where('compensation_type', 'daily_rate_driver')
            ->where('daily_wage_amount', '2400.00')
            ->update([
                'daily_wage_amount' => '1400.00',
                'max_selectable_days' => null,
                'updated_at' => now(),
            ]);

        DB::table('driver_compensation_rates')
            ->whereNull('driver_id')
            ->where('is_company_default', true)
            ->where('max_selectable_days', 7)
            ->update([
                'max_selectable_days' => null,
                'updated_at' => now(),
            ]);

        if (Schema::hasTable('expense_categories')) {
            DB::table('expense_categories')
                ->where('code', 'ticket_fare')
                ->where('is_system', true)
                ->update([
                    'name' => 'Driver Home-to-Truck Travel Fare',
                    'updated_at' => now(),
                ]);
        }
    }

    public function down(): void
    {
        // Irreversible label/default corrections — leave data as-is.
    }
};
