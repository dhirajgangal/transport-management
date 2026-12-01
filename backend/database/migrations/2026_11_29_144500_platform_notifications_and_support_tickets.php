<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_notifications', function (Blueprint $table): void {
            $table->id();
            $table->string('type', 32);
            $table->string('title', 160);
            $table->string('body', 500);
            $table->foreignId('company_id')->nullable()->constrained('companies')->restrictOnDelete();
            $table->string('dedupe_key', 191)->nullable()->unique();
            $table->timestamps();
            $table->index('created_at');
        });

        Schema::create('platform_notification_reads', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('platform_notification_id')->constrained('platform_notifications')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('read_at');
            $table->unique(['platform_notification_id', 'user_id'], 'platform_notification_user_unique');
        });

        Schema::create('support_tickets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('number', 16)->unique();
            $table->string('subject', 160);
            $table->string('priority', 16);
            $table->string('status', 16);
            $table->string('resolution', 500)->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['company_id', 'status']);
        });

        Schema::create('support_ticket_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('support_ticket_id')->constrained('support_tickets')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->text('body');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_ticket_messages');
        Schema::dropIfExists('support_tickets');
        Schema::dropIfExists('platform_notification_reads');
        Schema::dropIfExists('platform_notifications');
    }
};
