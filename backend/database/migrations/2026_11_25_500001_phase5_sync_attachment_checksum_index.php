<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Allow multiple client_attachment_uuid rows to reference the same checksum
 * (retry / remapped UUID) while retaining a non-unique lookup index.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sync_attachment_uploads', function (Blueprint $table) {
            $table->dropUnique('sync_att_checksum_uq');
            $table->index(['company_id', 'user_id', 'checksum_sha256'], 'sync_att_checksum_idx');
        });
    }

    public function down(): void
    {
        Schema::table('sync_attachment_uploads', function (Blueprint $table) {
            $table->dropIndex('sync_att_checksum_idx');
            $table->unique(['company_id', 'checksum_sha256', 'user_id'], 'sync_att_checksum_uq');
        });
    }
};
