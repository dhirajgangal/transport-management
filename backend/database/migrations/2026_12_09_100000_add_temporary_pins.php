<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Temporary PINs issued by an operator for one membership (UAT-021). Additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pin_temporary_credentials', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->unsignedBigInteger('membership_id')->index();
            $table->string('pin_hash');
            $table->string('pin_key_id', 32)->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            // The one session that used it, until the person has chosen their own PIN.
            $table->unsignedBigInteger('token_id')->nullable()->index();
            $table->unsignedTinyInteger('failures')->default(0);
            $table->unsignedBigInteger('issued_by')->nullable();
            $table->string('issued_via', 8);
            $table->string('reason', 500);
            $table->timestamps();
        });
        Schema::table('personal_access_tokens', function (Blueprint $table): void {
            $table->boolean('pin_change_required')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('personal_access_tokens', function (Blueprint $table): void {
            $table->dropColumn('pin_change_required');
        });
        Schema::dropIfExists('pin_temporary_credentials');
    }
};
