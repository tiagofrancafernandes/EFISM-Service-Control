<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration {
    public function up(): void
    {
        // Single-row table: the business hours of the tenant. Without a row the application defaults apply.
        Schema::create('sla_settings', static function (Blueprint $table): void {
            $table->id();
            $table->string('timezone', 64);
            $table->jsonb('working_days');
            $table->string('start_time', 5);
            $table->string('end_time', 5);
            $table->unsignedSmallInteger('warning_threshold_percent')->default(80);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sla_settings');
    }
};
