<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration {
    public function up(): void
    {
        Schema::table('tickets', static function (Blueprint $table): void {
            $table->foreignId('sla_policy_id')->nullable()->after('sla_paused_at')->constrained('sla_policies')->nullOnDelete();
            // Business minutes the clock stayed paused (waiting states), added to every deadline.
            $table->unsignedInteger('sla_paused_minutes')->default(0)->after('sla_policy_id');
            // Set once when the breach is written to the timeline (keeps the breach command idempotent).
            $table->timestamp('sla_first_response_breached_at')->nullable()->after('sla_paused_minutes');
            $table->timestamp('sla_resolution_breached_at')->nullable()->after('sla_first_response_breached_at');

            $table->index('sla_first_response_due_at');
            $table->index('sla_resolution_due_at');
        });
    }

    public function down(): void
    {
        Schema::table('tickets', static function (Blueprint $table): void {
            $table->dropIndex(['sla_first_response_due_at']);
            $table->dropIndex(['sla_resolution_due_at']);
            $table->dropConstrainedForeignId('sla_policy_id');
            $table->dropColumn(['sla_paused_minutes', 'sla_first_response_breached_at', 'sla_resolution_breached_at']);
        });
    }
};
