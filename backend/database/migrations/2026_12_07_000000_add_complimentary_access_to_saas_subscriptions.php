<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Complimentary (free) access is a subscription row, not a parallel system.
 * Lifetime free access is a complimentary row without a period end.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('saas_subscriptions', function (Blueprint $table): void {
            $table->boolean('is_complimentary')->default(false)->after('status');
            $table->string('complimentary_reason', 500)->nullable()->after('is_complimentary');
        });
    }

    public function down(): void
    {
        Schema::table('saas_subscriptions', function (Blueprint $table): void {
            $table->dropColumn(['is_complimentary', 'complimentary_reason']);
        });
    }
};
