<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trip_expenses', function (Blueprint $table): void {
            // Rows that already exist were counted as actual expenses, so they stay approved.
            $table->string('approval_status', 16)->default('approved')->after('amount');
            $table->unsignedBigInteger('approved_by')->nullable()->after('approval_status');
            $table->timestamp('approved_at')->nullable()->after('approved_by');
            $table->string('rejection_reason', 500)->nullable()->after('approved_at');
            $table->index(['company_id', 'approval_status'], 'trip_exp_approval_idx');
        });
    }

    public function down(): void
    {
        Schema::table('trip_expenses', function (Blueprint $table): void {
            $table->dropIndex('trip_exp_approval_idx');
            $table->dropColumn(['approval_status', 'approved_by', 'approved_at', 'rejection_reason']);
        });
    }
};
