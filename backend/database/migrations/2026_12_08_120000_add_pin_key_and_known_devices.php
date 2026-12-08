<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PIN hardening. Additive only.
 * - `pin_key_id`: which secret peppers this PIN hash. Null is the application key, as before.
 * - `pin_known_devices`: phones that have signed in with a PIN before. Wrong tries from other
 *   phones cannot lock these out.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_memberships', function (Blueprint $table): void {
            $table->string('pin_key_id', 32)->nullable();
        });
        Schema::create('pin_known_devices', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->char('device_key', 64);
            $table->timestamp('last_success_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'device_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pin_known_devices');
        Schema::table('company_memberships', function (Blueprint $table): void {
            $table->dropColumn('pin_key_id');
        });
    }
};
