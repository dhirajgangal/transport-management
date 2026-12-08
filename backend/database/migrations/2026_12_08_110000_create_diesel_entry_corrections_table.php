<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per correction of a diesel entry that was already posted. The original journal stays and
 * is reversed; the corrected purchase is posted again. Additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('diesel_entry_corrections', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('company_id')->index();
            $table->unsignedBigInteger('diesel_entry_id')->index();
            $table->unsignedBigInteger('payable_id');
            $table->unsignedBigInteger('reversed_journal_entry_id');
            $table->unsignedBigInteger('reversal_journal_entry_id')->nullable();
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->json('before');
            $table->json('after');
            $table->string('reason', 500);
            $table->unsignedBigInteger('created_by');
            $table->timestamps();
            $table->unique('reversed_journal_entry_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('diesel_entry_corrections');
    }
};
