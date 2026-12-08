<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mobile number + 4-digit PIN for office staff and drivers. Additive only: no existing password,
 * token or membership changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_memberships', function (Blueprint $table): void {
            $table->string('pin_hash')->nullable();
            $table->timestamp('pin_set_at')->nullable();
            $table->unsignedBigInteger('pin_set_by')->nullable();
        });
        // A token from a PIN sign-in works in this one company only. Null: a password sign-in.
        Schema::table('personal_access_tokens', function (Blueprint $table): void {
            $table->unsignedBigInteger('company_id')->nullable()->index();
        });
        Schema::create('pin_login_attempts', function (Blueprint $table): void {
            $table->id();
            $table->char('mobile_key', 64)->unique();
            $table->unsignedInteger('failures')->default(0);
            $table->timestamp('locked_until')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pin_login_attempts');
        Schema::table('personal_access_tokens', function (Blueprint $table): void {
            $table->dropColumn('company_id');
        });
        Schema::table('company_memberships', function (Blueprint $table): void {
            $table->dropColumn(['pin_hash', 'pin_set_at', 'pin_set_by']);
        });
    }
};
