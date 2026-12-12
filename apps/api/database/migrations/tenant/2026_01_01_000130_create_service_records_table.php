<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration {
    public function up(): void
    {
        // Append-only audit registry of the services (atendimentos) performed on a ticket.
        Schema::create('service_records', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ticket_id')->constrained('tickets')->cascadeOnDelete();
            $table->string('channel', 50)->index();
            $table->unsignedSmallInteger('minutes_spent');
            $table->text('summary');
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['ticket_id', 'created_at', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_records');
    }
};
