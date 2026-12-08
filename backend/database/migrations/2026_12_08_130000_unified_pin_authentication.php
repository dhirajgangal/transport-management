<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Mobile number + 6-digit PIN for everyone on mobile (UAT-017). Additive only: no password, token,
 * membership or existing 4-digit PIN is removed or changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        // An owner's own PIN. Staff and driver PINs stay on the membership.
        Schema::table('users', function (Blueprint $table): void {
            $table->string('pin_hash')->nullable();
            $table->string('pin_key_id', 32)->nullable();
            $table->timestamp('pin_set_at')->nullable();
        });
        Schema::table('company_memberships', function (Blueprint $table): void {
            $table->unsignedTinyInteger('pin_length')->nullable();
            $table->timestamp('login_disabled_at')->nullable();
            // The first 6-digit sign-in. From then on passwords and 4-digit PINs are refused here.
            $table->timestamp('pin_migrated_at')->nullable();
        });
        DB::table('company_memberships')->whereNotNull('pin_hash')->update(['pin_length' => 4]);
        // A phone an owner confirmed with the code sent to their email.
        Schema::table('pin_known_devices', function (Blueprint $table): void {
            $table->timestamp('verified_at')->nullable();
        });
        // Reset links, set-up links and emailed codes. Only hashes are kept.
        Schema::create('account_tokens', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('purpose', 16);
            $table->char('token_hash', 64)->index();
            $table->string('email');
            $table->char('device_key', 64)->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_tokens');
        Schema::table('pin_known_devices', function (Blueprint $table): void {
            $table->dropColumn('verified_at');
        });
        Schema::table('company_memberships', function (Blueprint $table): void {
            $table->dropColumn(['pin_length', 'login_disabled_at', 'pin_migrated_at']);
        });
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['pin_hash', 'pin_key_id', 'pin_set_at']);
        });
    }
};
