<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('mobile', 20)->nullable()->unique()->after('email');
            $table->string('locale', 5)->default('en')->after('remember_token');
            $table->string('preferred_theme', 16)->default('system')->after('locale');
            $table->string('status', 32)->default('active')->after('preferred_theme');
            $table->boolean('is_platform_admin')->default(false)->after('status');
            $table->string('platform_role', 32)->nullable()->after('is_platform_admin');
            $table->text('mfa_secret')->nullable()->after('platform_role');
            $table->timestamp('mfa_confirmed_at')->nullable()->after('mfa_secret');
            $table->timestamp('mfa_passed_at')->nullable()->after('mfa_confirmed_at');
            $table->timestamp('last_login_at')->nullable()->after('mfa_passed_at');
        });

        // Allow email to be nullable so mobile-only tenant users are supported (B-06).
        DB::statement('ALTER TABLE users MODIFY email VARCHAR(255) NULL');

        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('name');
            $table->string('code', 64)->unique();
            $table->string('status', 32)->default('trial');
            $table->string('timezone', 64)->default('Asia/Kolkata');
            $table->string('currency', 3)->default('INR');
            $table->string('contact_name')->nullable();
            $table->string('contact_mobile', 20)->nullable();
            $table->string('contact_email')->nullable();
            $table->string('city')->nullable();
            $table->string('address', 500)->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('company_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('key');
            $table->json('value')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'key']);
        });

        Schema::create('company_memberships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 32);
            $table->string('status', 32)->default('active');
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('invited_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'user_id']);
            $table->index(['user_id', 'status']);
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->string('description')->nullable();
            $table->timestamps();
        });

        Schema::create('role_permissions', function (Blueprint $table) {
            $table->id();
            $table->string('role', 32);
            $table->foreignId('permission_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['role', 'permission_id']);
        });

        Schema::create('audit_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action');
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('meta')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['company_id', 'action']);
            $table->index(['actor_user_id', 'created_at']);
        });

        Schema::create('login_password_reset_tokens', function (Blueprint $table) {
            $table->string('identifier')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::table('personal_access_tokens', function (Blueprint $table) {
            $table->string('device_uuid', 64)->nullable()->after('name');
            $table->string('device_name')->nullable()->after('device_uuid');
            $table->string('platform', 32)->nullable()->after('device_name');
            $table->index(['tokenable_id', 'device_uuid']);
        });
    }

    public function down(): void
    {
        Schema::table('personal_access_tokens', function (Blueprint $table) {
            $table->dropIndex(['tokenable_id', 'device_uuid']);
            $table->dropColumn(['device_uuid', 'device_name', 'platform']);
        });

        Schema::dropIfExists('login_password_reset_tokens');
        Schema::dropIfExists('audit_events');
        Schema::dropIfExists('role_permissions');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('company_memberships');
        Schema::dropIfExists('company_settings');
        Schema::dropIfExists('companies');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'mobile',
                'locale',
                'preferred_theme',
                'status',
                'is_platform_admin',
                'platform_role',
                'mfa_secret',
                'mfa_confirmed_at',
                'mfa_passed_at',
                'last_login_at',
            ]);
        });
    }
};
