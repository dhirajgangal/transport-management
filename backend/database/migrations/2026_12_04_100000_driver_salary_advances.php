<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('driver_salary_records', function (Blueprint $table) {
            $table->decimal('advance_allocated_amount', 14, 2)->default(0)->after('paid_amount');
        });

        Schema::create('driver_salary_advances', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->uuid('client_uuid')->nullable();
            $table->foreignId('driver_id')->constrained('drivers')->restrictOnDelete();
            $table->date('advance_date');
            $table->decimal('amount', 14, 2);
            $table->decimal('allocated_amount', 14, 2)->default(0);
            $table->foreignId('payment_account_id')->constrained('payment_accounts')->restrictOnDelete();
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->string('notes', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['company_id', 'client_uuid'], 'drv_sal_adv_client_uuid_uq');
        });

        Schema::create('driver_salary_advance_allocations', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('driver_salary_advance_id')->constrained('driver_salary_advances', 'id', 'drv_sal_alloc_adv_fk')->restrictOnDelete();
            $table->foreignId('driver_salary_record_id')->constrained('driver_salary_records', 'id', 'drv_sal_alloc_rec_fk')->restrictOnDelete();
            $table->date('allocation_date');
            $table->decimal('amount', 14, 2);
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries', 'id', 'drv_sal_alloc_je_fk')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('driver_salary_advance_allocations');
        Schema::dropIfExists('driver_salary_advances');
        Schema::table('driver_salary_records', function (Blueprint $table) {
            $table->dropColumn('advance_allocated_amount');
        });
    }
};
