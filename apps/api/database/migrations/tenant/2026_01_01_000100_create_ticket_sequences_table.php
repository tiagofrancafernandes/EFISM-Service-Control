<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Counters used to generate gap-free ticket protocols and codes. One row per scope
 * (e.g. `code` or `protocol:2026`); the row lock serializes concurrent ticket openings.
 */
return new class() extends Migration {
    public function up(): void
    {
        Schema::create('ticket_sequences', static function (Blueprint $table): void {
            $table->string('scope', 50)->primary();
            $table->unsignedBigInteger('last_number')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_sequences');
    }
};
