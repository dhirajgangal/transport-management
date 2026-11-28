<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * C3.3: single-use MFA recovery codes, and a pending secret so replacing an authenticator never
 * leaves the account without one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->text('mfa_pending_secret')->nullable()->after('mfa_secret');
        });

        Schema::create('platform_recovery_codes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // SHA-256 of the normalised code. The code itself is never stored.
            $table->char('code_hash', 64);
            $table->dateTime('used_at')->nullable();
            $table->dateTime('created_at');
            $table->unique(['user_id', 'code_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_recovery_codes');
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('mfa_pending_secret');
        });
    }
};
