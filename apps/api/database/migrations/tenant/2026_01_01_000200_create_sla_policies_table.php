<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration {
    public function up(): void
    {
        Schema::create('sla_policies', static function (Blueprint $table): void {
            $table->id();
            $table->string('name')->unique();
            $table->text('criteria')->nullable();
            $table->string('priority', 50)->nullable()->index();
            $table->unsignedInteger('first_response_minutes');
            $table->unsignedInteger('resolution_minutes');
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // A tenant has at most one default policy: the database refuses a second one.
        DB::statement('CREATE UNIQUE INDEX sla_policies_single_default ON sla_policies (is_default) WHERE is_default = true');
    }

    public function down(): void
    {
        Schema::dropIfExists('sla_policies');
    }
};
