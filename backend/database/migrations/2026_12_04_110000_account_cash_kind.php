<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Marks which ledger accounts hold money (cash, petty_cash, bank). Only these may back a payment
 * account. Existing payment account mappings are left exactly as they are.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounts', function (Blueprint $table): void {
            $table->string('cash_kind', 16)->nullable()->after('classification');
        });

        // The two seeded money accounts, identified by their system code.
        foreach (['1000' => 'cash', '1010' => 'bank'] as $code => $kind) {
            DB::table('accounts')->where('is_system', true)->where('code', (string) $code)->update(['cash_kind' => $kind]);
        }
    }

    public function down(): void
    {
        Schema::table('accounts', function (Blueprint $table): void {
            $table->dropColumn('cash_kind');
        });
    }
};
