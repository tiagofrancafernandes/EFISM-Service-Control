<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\TenantStatus;
use App\Models\Tenant;
use App\Services\Domain\SlaBreachService;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Throwable;

class CheckSlaBreachesCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'sla:check-breaches {--tenant= : Check a specific tenant ID}';

    /**
     * @var string
     */
    protected $description = 'Log the SLA breaches (first response and resolution) of every tenant into the ticket timeline';

    public function handle(): int
    {
        $tenantId = $this->option('tenant');
        $query = Tenant::query()->whereNotIn('status', [TenantStatus::CANCELED->value, TenantStatus::SUSPENDED->value]);

        if (is_string($tenantId) && $tenantId !== '') {
            $query->whereKey($tenantId);
        }

        $failures = 0;
        $logged = 0;

        $query->chunk(100, function (Collection $tenants) use (&$failures, &$logged): void {
            /** @var Tenant $tenant */
            foreach ($tenants as $tenant) {
                $logged += $this->checkTenant($tenant, $failures);
            }
        });

        $this->info('SLA breaches logged: ' . $logged);

        if ($failures > 0) {
            $this->error('Tenants that failed: ' . $failures);

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }

    private function checkTenant(Tenant $tenant, int &$failures): int
    {
        try {
            $result = $tenant->run(static fn (): array => SlaBreachService::logBreaches());
        } catch (Throwable $exception) {
            report($exception);
            $this->error('Tenant ' . $tenant->getTenantKey() . ': ' . $exception->getMessage());
            $failures++;

            return 0;
        }

        return $result['first_response'] + $result['resolution'];
    }
}
