<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration {
    public function up(): void
    {
        Schema::create('service_orders', static function (Blueprint $table): void {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('protocol', 30)->index();
            $table->foreignId('ticket_id')->constrained('tickets')->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->foreignId('requester_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('technician_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 50)->default('pending')->index();
            $table->string('title');
            $table->text('description');
            $table->text('address')->nullable();
            $table->jsonb('ticket_history')->nullable();
            $table->text('conversion_justification')->nullable();
            $table->timestamp('scheduled_for')->nullable();
            $table->text('technical_report')->nullable();
            $table->jsonb('checklist')->nullable();
            $table->string('client_signature_path')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->timestamps();

            $table->index(['ticket_id', 'status']);
            $table->index(['technician_id', 'status']);
            $table->index('scheduled_for');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_orders');
    }
};
