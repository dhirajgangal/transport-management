<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A partner may hold the company's owner access (UAT-015). The login stays the one membership;
 * the partner only points at it. Additive: existing partners start unlinked.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('partners', function (Blueprint $table): void {
            $table->foreignId('membership_id')->nullable()->after('company_id')
                ->unique()->constrained('company_memberships')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('partners', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('membership_id');
        });
    }
};
