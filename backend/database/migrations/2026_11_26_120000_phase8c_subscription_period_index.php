<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('saas_subscriptions', function (Blueprint $table): void {
            $table->index(['status', 'current_period_end'], 'saas_sub_status_period_idx');
        });
    }

    public function down(): void
    {
        Schema::table('saas_subscriptions', function (Blueprint $table): void {
            $table->dropIndex('saas_sub_status_period_idx');
        });
    }
};
