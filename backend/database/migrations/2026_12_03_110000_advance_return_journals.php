<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Additive only: each return keeps its own journal, and a reversed settlement can be posted again. */
    public function up(): void
    {
        Schema::table('driver_advance_settlement_events', function (Blueprint $table) {
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->unsignedBigInteger('payment_account_id')->nullable();
        });
        Schema::table('driver_advance_settlements', function (Blueprint $table) {
            $table->unsignedInteger('posting_revision')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('driver_advance_settlement_events', fn (Blueprint $table) => $table->dropColumn(['journal_entry_id', 'payment_account_id']));
        Schema::table('driver_advance_settlements', fn (Blueprint $table) => $table->dropColumn('posting_revision'));
    }
};
