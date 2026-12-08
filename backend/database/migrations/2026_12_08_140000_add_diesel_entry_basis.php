<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('diesel_entries', function (Blueprint $table): void {
            // What was read off the bill: litres, or the rupees paid. Existing rows were litres × rate.
            $table->string('entry_basis', 8)->default('litres')->after('amount');
        });
    }

    public function down(): void
    {
        Schema::table('diesel_entries', function (Blueprint $table): void {
            $table->dropColumn('entry_basis');
        });
    }
};
