<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE sync_change_log MODIFY change_type VARCHAR(32) NOT NULL');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE sync_change_log MODIFY change_type VARCHAR(16) NOT NULL');
    }
};
