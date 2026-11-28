<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * C3.2: single-use platform invitations. Platform data only; no company_id.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_invitations', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 160);
            $table->string('email', 255)->index();
            // Equals the email while the invitation is open, so only one can be open per address.
            $table->string('open_email', 255)->nullable()->unique();
            $table->string('platform_role', 32);
            // SHA-256 of the link token. The token itself is never stored.
            $table->char('token_hash', 64)->unique();
            $table->foreignId('invited_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('expires_at');
            $table->dateTime('last_sent_at');
            $table->dateTime('accepted_at')->nullable();
            $table->foreignId('accepted_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('revoked_at')->nullable();
            $table->foreignId('revoked_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_invitations');
    }
};
