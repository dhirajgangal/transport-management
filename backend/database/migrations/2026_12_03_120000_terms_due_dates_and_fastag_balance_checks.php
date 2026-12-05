<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Set only when the fuel pump has credit terms. Existing rows stay without a due date.
        Schema::table('payables', function (Blueprint $table) {
            $table->date('due_date')->nullable()->after('accounting_date');
        });

        // A record of what the provider showed, with its evidence. It never posts a journal.
        Schema::create('fastag_balance_checks', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('fastag_account_id')->constrained('fastag_accounts')->restrictOnDelete();
            $table->date('as_of_date');
            $table->decimal('provider_balance', 15, 2);
            $table->decimal('book_balance', 15, 2);
            $table->decimal('difference', 15, 2);
            $table->string('evidence_reference', 255);
            $table->foreignId('attachment_id')->nullable()->constrained('attachments')->nullOnDelete();
            $table->string('note', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['company_id', 'fastag_account_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fastag_balance_checks');
        Schema::table('payables', function (Blueprint $table) {
            $table->dropColumn('due_date');
        });
    }
};
