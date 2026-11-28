<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Nullable: transfers posted before this column existed keep NULL. No backfill.
        Schema::table('payment_account_transfers', function (Blueprint $table) {
            $table->uuid('client_uuid')->nullable()->after('uuid');
            $table->unique(['company_id', 'client_uuid'], 'payment_account_transfers_client_uuid_unique');
        });
    }

    public function down(): void
    {
        Schema::table('payment_account_transfers', function (Blueprint $table) {
            $table->dropUnique('payment_account_transfers_client_uuid_unique');
            $table->dropColumn('client_uuid');
        });
    }
};
