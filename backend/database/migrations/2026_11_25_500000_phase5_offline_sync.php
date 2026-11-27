<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 5 — offline sync devices, operations, change log, conflicts, entity maps.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sync_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->uuid('uuid')->unique();
            $table->uuid('device_uuid');
            $table->string('device_name', 120)->nullable();
            $table->string('platform', 32)->nullable();
            $table->string('app_version', 32)->nullable();
            $table->string('protocol_version', 16)->default('1.0');
            $table->unsignedBigInteger('personal_access_token_id')->nullable();
            $table->string('status', 32)->default('active');
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('revoke_reason', 255)->nullable();
            $table->unsignedBigInteger('last_pull_cursor')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'user_id', 'device_uuid'], 'sync_dev_user_device_uq');
            $table->index(['company_id', 'status'], 'sync_dev_status_idx');
            $table->foreign('personal_access_token_id', 'sync_dev_pat_fk')
                ->references('id')->on('personal_access_tokens')->nullOnDelete();
        });

        Schema::create('sync_entity_maps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('entity_type', 64);
            $table->uuid('client_entity_uuid');
            $table->unsignedBigInteger('server_entity_id');
            $table->unsignedBigInteger('entity_version')->default(1);
            $table->timestamps();

            $table->unique(['company_id', 'entity_type', 'client_entity_uuid'], 'sync_emap_client_uq');
            $table->index(['company_id', 'entity_type', 'server_entity_id'], 'sync_emap_server_idx');
        });

        Schema::create('sync_operations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('sync_device_id')->nullable();
            $table->uuid('operation_uuid');
            $table->string('operation_type', 64);
            $table->string('payload_hash', 64);
            $table->json('payload');
            $table->uuid('depends_on_operation_uuid')->nullable();
            $table->uuid('client_entity_uuid')->nullable();
            $table->string('entity_type', 64)->nullable();
            $table->unsignedBigInteger('expected_entity_version')->nullable();
            $table->string('status', 32)->default('pending');
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->string('error_code', 64)->nullable();
            $table->string('error_message', 500)->nullable();
            $table->json('result')->nullable();
            $table->unsignedBigInteger('server_entity_id')->nullable();
            $table->unsignedBigInteger('resulting_entity_version')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'operation_uuid'], 'sync_op_uuid_uq');
            $table->index(['company_id', 'status', 'id'], 'sync_op_status_idx');
            $table->index(['company_id', 'depends_on_operation_uuid'], 'sync_op_dep_idx');
            $table->foreign('sync_device_id', 'sync_op_device_fk')
                ->references('id')->on('sync_devices')->nullOnDelete();
        });

        Schema::create('sync_change_log', function (Blueprint $table) {
            $table->id(); // durable cursor
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('entity_type', 64);
            $table->unsignedBigInteger('entity_id');
            $table->uuid('entity_uuid')->nullable();
            $table->unsignedBigInteger('entity_version')->default(1);
            $table->string('change_type', 32); // upsert|delete|visibility_revoke
            $table->json('payload')->nullable();
            $table->unsignedBigInteger('visible_to_user_id')->nullable(); // null = company staff/owner scope
            $table->boolean('driver_visible')->default(false);
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->index(['company_id', 'id'], 'sync_cl_cursor_idx');
            $table->index(['company_id', 'entity_type', 'entity_id'], 'sync_cl_entity_idx');
        });

        Schema::create('sync_conflicts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('sync_operation_id')->nullable();
            $table->uuid('operation_uuid')->nullable();
            $table->string('conflict_code', 64);
            $table->string('entity_type', 64)->nullable();
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->json('safe_details')->nullable();
            $table->json('supported_resolutions')->nullable();
            $table->string('status', 32)->default('open');
            $table->string('resolution_action', 64)->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->foreign('sync_operation_id', 'sync_conf_op_fk')
                ->references('id')->on('sync_operations')->nullOnDelete();
            $table->index(['company_id', 'status'], 'sync_conf_status_idx');
        });

        Schema::create('sync_attachment_uploads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('sync_device_id')->nullable();
            $table->uuid('client_attachment_uuid');
            $table->uuid('operation_uuid')->nullable();
            $table->string('parent_entity_type', 64)->nullable();
            $table->uuid('parent_client_entity_uuid')->nullable();
            $table->unsignedBigInteger('parent_server_entity_id')->nullable();
            $table->string('checksum_sha256', 64);
            $table->string('mime_type', 120)->nullable();
            $table->unsignedInteger('byte_size')->nullable();
            $table->string('status', 32)->default('pending');
            $table->unsignedBigInteger('attachment_id')->nullable();
            $table->string('error_code', 64)->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'client_attachment_uuid'], 'sync_att_client_uq');
            $table->unique(['company_id', 'checksum_sha256', 'user_id'], 'sync_att_checksum_uq');
            $table->foreign('attachment_id', 'sync_att_fk')->references('id')->on('attachments')->nullOnDelete();
            $table->foreign('sync_device_id', 'sync_att_device_fk')->references('id')->on('sync_devices')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_attachment_uploads');
        Schema::dropIfExists('sync_conflicts');
        Schema::dropIfExists('sync_change_log');
        Schema::dropIfExists('sync_operations');
        Schema::dropIfExists('sync_entity_maps');
        Schema::dropIfExists('sync_devices');
    }
};
