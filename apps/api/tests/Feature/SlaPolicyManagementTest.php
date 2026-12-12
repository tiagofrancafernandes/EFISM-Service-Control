<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\TenantStatus;
use App\Enums\TicketPriority;
use App\Enums\UserRole;
use App\Models\SlaPolicy;
use App\Models\Tenant;
use App\Models\Ticket;
use App\Services\Domain\SlaSettingsService;
use Illuminate\Database\QueryException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithTenantSchemas;
use Tests\Concerns\MakesTenantApiRequests;
use Tests\TestCase;

class SlaPolicyManagementTest extends TestCase
{
    use InteractsWithTenantSchemas;
    use MakesTenantApiRequests;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        SlaSettingsService::flush();
        $this->tenant = $this->createTenant();
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function policy(array $attributes = [], ?Tenant $tenant = null): SlaPolicy
    {
        $tenant ??= $this->tenant;

        return $tenant->run(static fn (): SlaPolicy => SlaPolicy::factory()->create($attributes));
    }

    private function defaultCount(?Tenant $tenant = null): int
    {
        $tenant ??= $this->tenant;

        return $tenant->run(static fn (): int => SlaPolicy::query()->where('is_default', true)->count());
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Gold support',
            'criteria' => 'Critical customers',
            'priority' => 'high',
            'first_response_minutes' => 60,
            'resolution_minutes' => 480,
        ], $overrides);
    }

    // ---------------------------------------------------------------- CRUD

    public function testAdminCreatesPolicyHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);

        $response = $this->api('POST', 'sla-policies', $token, $this->payload());

        $response->assertCreated()
            ->assertJsonPath('data.name', 'Gold support')
            ->assertJsonPath('data.priority', 'high')
            ->assertJsonPath('data.first_response_minutes', 60)
            ->assertJsonPath('data.resolution_minutes', 480)
            ->assertJsonPath('data.is_active', true);

        $this->api('GET', 'sla-policies/' . $response->json('data.id'), $token)
            ->assertOk()
            ->assertJsonPath('data.name', 'Gold support');
    }

    public function testFirstPolicyBecomesTheDefaultAutomaticallyHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);

        $first = $this->api('POST', 'sla-policies', $token, $this->payload(['name' => 'First']))->assertCreated();
        $second = $this->api('POST', 'sla-policies', $token, $this->payload(['name' => 'Second']))->assertCreated();

        $this->assertTrue($first->json('data.is_default'));
        $this->assertFalse($second->json('data.is_default'));
        $this->assertSame(1, $this->defaultCount());
    }

    public function testCreatingAnotherDefaultReplacesTheCurrentOneHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $old = $this->policy(['name' => 'Old default', 'is_default' => true]);

        $new = $this->api('POST', 'sla-policies', $token, $this->payload(['name' => 'New default', 'is_default' => true]))
            ->assertCreated();

        $this->assertTrue($new->json('data.is_default'));
        $this->assertSame(1, $this->defaultCount());
        $this->assertFalse($this->tenant->run(static fn (): bool => SlaPolicy::query()->findOrFail($old->id)->is_default));
    }

    public function testInactivePolicyNeverBecomesTheAutomaticDefaultSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);

        $response = $this->api('POST', 'sla-policies', $token, $this->payload(['is_active' => false]))->assertCreated();

        $this->assertFalse($response->json('data.is_default'));
        $this->assertSame(0, $this->defaultCount());
    }

    public function testInactivePolicyCannotBeCreatedAsDefaultSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);

        $this->api('POST', 'sla-policies', $token, $this->payload(['is_active' => false, 'is_default' => true]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['is_default']);
    }

    public function testDatabaseRefusesASecondDefaultSadPath(): void
    {
        $this->policy(['name' => 'One', 'is_default' => true]);

        $this->expectException(QueryException::class);

        $this->policy(['name' => 'Two', 'is_default' => true]);
    }

    public function testUpdateChangesFieldsHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $policy = $this->policy(['name' => 'Before', 'first_response_minutes' => 60, 'resolution_minutes' => 120]);

        $this->api('PUT', 'sla-policies/' . $policy->id, $token, ['name' => 'After', 'resolution_minutes' => 300, 'priority' => null])
            ->assertOk()
            ->assertJsonPath('data.name', 'After')
            ->assertJsonPath('data.resolution_minutes', 300)
            ->assertJsonPath('data.first_response_minutes', 60)
            ->assertJsonPath('data.priority', null);
    }

    public function testRenamingToOwnNameIsAllowedHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $policy = $this->policy(['name' => 'Same']);

        $this->api('PUT', 'sla-policies/' . $policy->id, $token, ['name' => 'Same', 'criteria' => 'Changed'])
            ->assertOk()
            ->assertJsonPath('data.criteria', 'Changed');
    }

    public function testResolutionCannotBeShorterThanFirstResponseOnUpdateSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $policy = $this->policy(['first_response_minutes' => 120, 'resolution_minutes' => 240]);

        $this->api('PUT', 'sla-policies/' . $policy->id, $token, ['resolution_minutes' => 60])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['resolution_minutes']);
        $this->api('PUT', 'sla-policies/' . $policy->id, $token, ['first_response_minutes' => 300])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['resolution_minutes']);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidPayloads(): array
    {
        return [
            'missing name' => [['name' => null], 'name'],
            'name too long' => [['name' => str_repeat('a', 256)], 'name'],
            'duplicated name' => [['name' => 'Existing'], 'name'],
            'zero first response' => [['first_response_minutes' => 0], 'first_response_minutes'],
            'negative resolution' => [['resolution_minutes' => -5], 'resolution_minutes'],
            'fractional minutes' => [['first_response_minutes' => 10.5], 'first_response_minutes'],
            'minutes above one year' => [['resolution_minutes' => 600000], 'resolution_minutes'],
            'missing first response' => [['first_response_minutes' => null], 'first_response_minutes'],
            'missing resolution' => [['resolution_minutes' => null], 'resolution_minutes'],
            'unknown priority' => [['priority' => 'galactic'], 'priority'],
            'resolution shorter than first response' => [['first_response_minutes' => 300, 'resolution_minutes' => 100], 'resolution_minutes'],
            'default flag not boolean' => [['is_default' => 'maybe'], 'is_default'],
        ];
    }

    /**
     * @param array<string, mixed> $override
     */
    #[DataProvider('invalidPayloads')]
    public function testCreateValidatesPayloadSadPath(array $override, string $field): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $this->policy(['name' => 'Existing']);

        $this->api('POST', 'sla-policies', $token, $this->payload($override))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field]);

        $this->assertSame(1, $this->tenant->run(static fn (): int => SlaPolicy::query()->count()));
    }

    // ---------------------------------------------------------------- default invariant

    public function testDefaultEndpointSwitchesTheDefaultHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $old = $this->policy(['is_default' => true]);
        $new = $this->policy();

        $this->api('POST', 'sla-policies/' . $new->id . '/default', $token)
            ->assertOk()
            ->assertJsonPath('data.is_default', true);

        $this->assertSame(1, $this->defaultCount());
        $this->assertFalse($this->tenant->run(static fn (): bool => SlaPolicy::query()->findOrFail($old->id)->is_default));
    }

    public function testUpdateCanPromoteAPolicyToDefaultHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $this->policy(['is_default' => true]);
        $other = $this->policy();

        $this->api('PUT', 'sla-policies/' . $other->id, $token, ['is_default' => true])
            ->assertOk()
            ->assertJsonPath('data.is_default', true);

        $this->assertSame(1, $this->defaultCount());
    }

    public function testInactivePolicyCannotBecomeDefaultSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $this->policy(['is_default' => true]);
        $inactive = $this->policy(['is_active' => false]);

        $this->api('POST', 'sla-policies/' . $inactive->id . '/default', $token)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['is_default']);
        $this->api('PUT', 'sla-policies/' . $inactive->id, $token, ['is_default' => true])
            ->assertUnprocessable();

        $this->assertSame(1, $this->defaultCount());
    }

    public function testDefaultPolicyCannotBeUnsetDeactivatedOrDeletedSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $default = $this->policy(['is_default' => true]);

        $this->api('PUT', 'sla-policies/' . $default->id, $token, ['is_default' => false])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['is_default']);
        $this->api('PUT', 'sla-policies/' . $default->id, $token, ['is_active' => false])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['is_active']);
        $this->api('DELETE', 'sla-policies/' . $default->id, $token)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['policy']);

        $this->assertSame(1, $this->defaultCount());
    }

    public function testDeleteNonDefaultKeepsTicketsAndClearsTheirPolicyHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $this->policy(['is_default' => true]);
        $policy = $this->policy();
        $ticket = $this->tenant->run(static fn (): Ticket => Ticket::factory()->create(['sla_policy_id' => $policy->id]));

        $this->api('DELETE', 'sla-policies/' . $policy->id, $token)->assertOk();

        $this->assertSame(0, $this->tenant->run(static fn (): int => SlaPolicy::query()->whereKey($policy->id)->count()));
        $this->assertNull($this->tenant->run(static fn (): ?int => Ticket::query()->findOrFail($ticket->id)->sla_policy_id));
    }

    // ---------------------------------------------------------------- list

    public function testListFiltersAndPaginationHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $this->policy(['name' => 'Alpha support', 'is_default' => true, 'priority' => TicketPriority::HIGH]);
        $this->policy(['name' => 'Beta support', 'is_active' => false, 'priority' => TicketPriority::LOW]);
        $this->policy(['name' => 'Gamma billing', 'priority' => TicketPriority::LOW]);

        $all = $this->api('GET', 'sla-policies', $token)->assertOk();
        $this->assertSame(3, $all->json('meta.total'));
        $this->assertSame('Alpha support', $all->json('data.0.name'), 'The default comes first.');

        $this->assertSame(2, $this->api('GET', 'sla-policies?search=support', $token)->json('meta.total'));
        $this->assertSame(1, $this->api('GET', 'sla-policies?is_active=0', $token)->json('meta.total'));
        $this->assertSame(2, $this->api('GET', 'sla-policies?priority=low', $token)->json('meta.total'));
        $this->assertCount(2, $this->api('GET', 'sla-policies?per_page=2', $token)->json('data'));
    }

    public function testListRejectsInvalidFiltersSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);

        $this->api('GET', 'sla-policies?priority=nope', $token)->assertUnprocessable()->assertJsonValidationErrors(['priority']);
        $this->api('GET', 'sla-policies?per_page=1000', $token)->assertUnprocessable()->assertJsonValidationErrors(['per_page']);
        $this->api('GET', 'sla-policies?is_active=maybe', $token)->assertUnprocessable()->assertJsonValidationErrors(['is_active']);
    }

    // ---------------------------------------------------------------- templates

    public function testTemplateCatalogIsAdaptedToTheBusinessDayHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);

        $catalog = $this->api('GET', 'sla/templates', $token)->assertOk();
        $byKey = array_column($catalog->json('data'), null, 'key');

        $this->assertSame(['urgent', 'medium', 'normal'], array_keys($byKey));
        $this->assertSame([120, 480, 'critical'], [$byKey['urgent']['first_response_minutes'], $byKey['urgent']['resolution_minutes'], $byKey['urgent']['priority']]);
        $this->assertSame([240, 600, 'medium'], [$byKey['medium']['first_response_minutes'], $byKey['medium']['resolution_minutes'], $byKey['medium']['priority']]);
        $this->assertSame([480, 1200, 'low'], [$byKey['normal']['first_response_minutes'], $byKey['normal']['resolution_minutes'], $byKey['normal']['priority']]);

        $this->api('PUT', 'sla/business-hours', $token, [
            'timezone' => 'UTC',
            'working_days' => [1, 2, 3, 4, 5],
            'start_time' => '09:00',
            'end_time' => '13:00',
        ])->assertOk();

        $adapted = array_column($this->api('GET', 'sla/templates', $token)->json('data'), null, 'key');
        $this->assertSame(240, $adapted['medium']['resolution_minutes']);
        $this->assertSame(480, $adapted['normal']['resolution_minutes']);
    }

    public function testImportingTheCatalogCreatesPoliciesWithTheFirstAsDefaultHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);

        $response = $this->api('POST', 'sla/templates/import', $token, [
            'templates' => [['key' => 'urgent'], ['key' => 'medium'], ['key' => 'normal']],
        ])->assertCreated();

        $this->assertCount(3, $response->json('data'));
        $this->assertSame(['Urgent', 'Medium', 'Normal'], $response->json('data.*.name'));
        $this->assertSame(['critical', 'medium', 'low'], $response->json('data.*.priority'));
        $this->assertSame([true, false, false], $response->json('data.*.is_default'));
        $this->assertSame(1, $this->defaultCount());
    }

    public function testImportCanAdaptTargetsNameAndDefaultHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $this->policy(['name' => 'Existing default', 'is_default' => true]);

        $response = $this->api('POST', 'sla/templates/import', $token, [
            'templates' => [
                ['key' => 'urgent', 'name' => 'Critical 24x7', 'first_response_minutes' => 30, 'resolution_minutes' => 180],
                ['key' => 'normal', 'is_default' => true],
            ],
        ])->assertCreated();

        $this->assertSame(30, $response->json('data.0.first_response_minutes'));
        $this->assertSame(180, $response->json('data.0.resolution_minutes'));
        $this->assertSame('Critical 24x7', $response->json('data.0.name'));
        $this->assertTrue($response->json('data.1.is_default'));
        $this->assertSame(1, $this->defaultCount());
    }

    public function testImportRejectsInvalidSelectionSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);

        $this->api('POST', 'sla/templates/import', $token, [])->assertUnprocessable()->assertJsonValidationErrors(['templates']);
        $this->api('POST', 'sla/templates/import', $token, ['templates' => []])->assertUnprocessable();
        $this->api('POST', 'sla/templates/import', $token, ['templates' => [['key' => 'nope']]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['templates.0.key']);
        $this->api('POST', 'sla/templates/import', $token, ['templates' => [['key' => 'urgent'], ['key' => 'urgent']]])
            ->assertUnprocessable();
        $this->api('POST', 'sla/templates/import', $token, ['templates' => [['key' => 'urgent', 'resolution_minutes' => 0]]])
            ->assertUnprocessable();
        $this->api('POST', 'sla/templates/import', $token, ['templates' => [['key' => 'urgent', 'first_response_minutes' => 500, 'resolution_minutes' => 100]]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['resolution_minutes']);

        $this->assertSame(0, $this->tenant->run(static fn (): int => SlaPolicy::query()->count()));
    }

    public function testImportingTwiceIsRejectedAndRollsBackSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $this->api('POST', 'sla/templates/import', $token, ['templates' => [['key' => 'urgent']]])->assertCreated();

        $this->api('POST', 'sla/templates/import', $token, ['templates' => [['key' => 'medium'], ['key' => 'urgent']]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['templates.1.name']);

        $this->assertSame(1, $this->tenant->run(static fn (): int => SlaPolicy::query()->count()));
    }

    // ---------------------------------------------------------------- business hours

    public function testBusinessHoursDefaultToWeekdaysEightToSixHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);

        $this->api('GET', 'sla/business-hours', $token)
            ->assertOk()
            ->assertJsonPath('data.timezone', 'America/Sao_Paulo')
            ->assertJsonPath('data.working_days', [1, 2, 3, 4, 5])
            ->assertJsonPath('data.start_time', '08:00')
            ->assertJsonPath('data.end_time', '18:00')
            ->assertJsonPath('data.warning_threshold_percent', 80)
            ->assertJsonPath('data.is_configured', false);
    }

    public function testAdminConfiguresBusinessHoursHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);

        $this->api('PUT', 'sla/business-hours', $token, [
            'timezone' => 'Europe/Lisbon',
            'working_days' => [6, 1, 2],
            'start_time' => '09:30',
            'end_time' => '17:45',
            'warning_threshold_percent' => 70,
        ])
            ->assertOk()
            ->assertJsonPath('data.working_days', [1, 2, 6])
            ->assertJsonPath('data.is_configured', true);

        $this->api('GET', 'sla/business-hours', $token)
            ->assertOk()
            ->assertJsonPath('data.timezone', 'Europe/Lisbon')
            ->assertJsonPath('data.start_time', '09:30')
            ->assertJsonPath('data.end_time', '17:45')
            ->assertJsonPath('data.warning_threshold_percent', 70)
            ->assertJsonPath('data.is_configured', true);

        // A second save updates the same row.
        $this->api('PUT', 'sla/business-hours', $token, [
            'timezone' => 'UTC',
            'working_days' => [1],
            'start_time' => '10:00',
            'end_time' => '11:00',
        ])->assertOk()->assertJsonPath('data.warning_threshold_percent', 80);
        $this->assertSame(1, $this->tenant->run(static fn (): int => \App\Models\SlaSetting::query()->count()));
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidBusinessHours(): array
    {
        return [
            'unknown timezone' => [['timezone' => 'Mars/Olympus'], 'timezone'],
            'missing timezone' => [['timezone' => null], 'timezone'],
            'no working days' => [['working_days' => []], 'working_days'],
            'day out of range' => [['working_days' => [0, 1]], 'working_days.0'],
            'day above seven' => [['working_days' => [8]], 'working_days.0'],
            'repeated day' => [['working_days' => [1, 1]], 'working_days.0'],
            'bad start time' => [['start_time' => '8am'], 'start_time'],
            'impossible end time' => [['end_time' => '25:00'], 'end_time'],
            'end before start' => [['start_time' => '18:00', 'end_time' => '08:00'], 'end_time'],
            'end equal to start' => [['start_time' => '08:00', 'end_time' => '08:00'], 'end_time'],
            'threshold zero' => [['warning_threshold_percent' => 0], 'warning_threshold_percent'],
            'threshold one hundred' => [['warning_threshold_percent' => 100], 'warning_threshold_percent'],
        ];
    }

    /**
     * @param array<string, mixed> $override
     */
    #[DataProvider('invalidBusinessHours')]
    public function testBusinessHoursValidationSadPath(array $override, string $field): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $payload = array_merge([
            'timezone' => 'UTC',
            'working_days' => [1, 2, 3, 4, 5],
            'start_time' => '08:00',
            'end_time' => '18:00',
        ], $override);

        $this->api('PUT', 'sla/business-hours', $token, $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field]);

        $this->assertSame(0, $this->tenant->run(static fn (): int => \App\Models\SlaSetting::query()->count()));
    }

    // ---------------------------------------------------------------- authorization

    /**
     * @return array<string, array{UserRole}>
     */
    public static function nonStaffRoles(): array
    {
        return [
            'technician' => [UserRole::TECHNICIAN],
            'client' => [UserRole::CLIENT],
        ];
    }

    #[DataProvider('nonStaffRoles')]
    public function testRolesWithoutSlaPermissionsAreForbiddenEverywhereSadPath(UserRole $role): void
    {
        $token = $this->tokenFor($role);
        $policy = $this->policy(['is_default' => true]);

        $this->api('GET', 'sla-policies', $token)->assertForbidden();
        $this->api('GET', 'sla-policies/' . $policy->id, $token)->assertForbidden();
        $this->api('POST', 'sla-policies', $token, $this->payload())->assertForbidden();
        $this->api('PUT', 'sla-policies/' . $policy->id, $token, ['name' => 'Nope'])->assertForbidden();
        $this->api('DELETE', 'sla-policies/' . $policy->id, $token)->assertForbidden();
        $this->api('POST', 'sla-policies/' . $policy->id . '/default', $token)->assertForbidden();
        $this->api('GET', 'sla/templates', $token)->assertForbidden();
        $this->api('POST', 'sla/templates/import', $token, ['templates' => [['key' => 'urgent']]])->assertForbidden();
        $this->api('GET', 'sla/business-hours', $token)->assertForbidden();
        $this->api('PUT', 'sla/business-hours', $token, [])->assertForbidden();
    }

    public function testAgentCanReadButNotManageSadPath(): void
    {
        $token = $this->tokenFor(UserRole::AGENT);
        $policy = $this->policy(['is_default' => true]);

        $this->api('GET', 'sla-policies', $token)->assertOk();
        $this->api('GET', 'sla-policies/' . $policy->id, $token)->assertOk();
        $this->api('GET', 'sla/templates', $token)->assertOk();
        $this->api('GET', 'sla/business-hours', $token)->assertOk();

        $this->api('POST', 'sla-policies', $token, $this->payload())->assertForbidden();
        $this->api('PUT', 'sla-policies/' . $policy->id, $token, ['name' => 'Nope'])->assertForbidden();
        $this->api('DELETE', 'sla-policies/' . $policy->id, $token)->assertForbidden();
        $this->api('POST', 'sla-policies/' . $policy->id . '/default', $token)->assertForbidden();
        $this->api('POST', 'sla/templates/import', $token, ['templates' => [['key' => 'urgent']]])->assertForbidden();
        $this->api('PUT', 'sla/business-hours', $token, [
            'timezone' => 'UTC',
            'working_days' => [1],
            'start_time' => '08:00',
            'end_time' => '18:00',
        ])->assertForbidden();

        $this->assertSame(1, $this->tenant->run(static fn (): int => SlaPolicy::query()->count()));
    }

    public function testUnauthenticatedRequestsAreRejectedSadPath(): void
    {
        $policy = $this->policy();

        $this->api('GET', 'sla-policies', null)->assertUnauthorized();
        $this->api('GET', 'sla-policies/' . $policy->id, null)->assertUnauthorized();
        $this->api('POST', 'sla-policies', null, $this->payload())->assertUnauthorized();
        $this->api('PUT', 'sla-policies/' . $policy->id, null, ['name' => 'X'])->assertUnauthorized();
        $this->api('DELETE', 'sla-policies/' . $policy->id, null)->assertUnauthorized();
        $this->api('POST', 'sla-policies/' . $policy->id . '/default', null)->assertUnauthorized();
        $this->api('GET', 'sla/templates', null)->assertUnauthorized();
        $this->api('POST', 'sla/templates/import', null, [])->assertUnauthorized();
        $this->api('GET', 'sla/business-hours', null)->assertUnauthorized();
        $this->api('PUT', 'sla/business-hours', null, [])->assertUnauthorized();
    }

    public function testUnknownPolicyReturnsNotFoundSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);

        $this->api('GET', 'sla-policies/999999', $token)->assertNotFound();
        $this->api('PUT', 'sla-policies/999999', $token, ['name' => 'X'])->assertNotFound();
        $this->api('DELETE', 'sla-policies/999999', $token)->assertNotFound();
        $this->api('POST', 'sla-policies/999999/default', $token)->assertNotFound();
    }

    public function testPoliciesAreIsolatedBetweenTenantsSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $other = $this->createTenant();
        $otherToken = $this->tokenFor(UserRole::ADMIN, $other);
        $policy = $this->policy(['name' => 'Mine', 'is_default' => true]);

        $this->api('GET', 'sla-policies', $otherToken, [], $other)->assertOk()->assertJsonCount(0, 'data');
        $this->api('GET', 'sla-policies/' . $policy->id, $otherToken, [], $other)->assertNotFound();
        $this->api('DELETE', 'sla-policies/' . $policy->id, $otherToken, [], $other)->assertNotFound();
        $this->api('POST', 'sla-policies/' . $policy->id . '/default', $otherToken, [], $other)->assertNotFound();

        // The same name and an own default may exist in the other tenant.
        $this->api('POST', 'sla-policies', $otherToken, $this->payload(['name' => 'Mine']), $other)
            ->assertCreated()
            ->assertJsonPath('data.is_default', true);
        $this->assertSame(1, $this->defaultCount());
        $this->assertSame(1, $this->defaultCount($other));

        // Business hours are per tenant as well.
        $this->api('PUT', 'sla/business-hours', $token, [
            'timezone' => 'UTC',
            'working_days' => [1],
            'start_time' => '10:00',
            'end_time' => '11:00',
        ])->assertOk();
        $this->api('GET', 'sla/business-hours', $otherToken, [], $other)
            ->assertJsonPath('data.is_configured', false)
            ->assertJsonPath('data.timezone', 'America/Sao_Paulo');
    }

    public function testTokenOfAnotherTenantIsRejectedSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $other = $this->createTenant();

        $this->api('GET', 'sla-policies', $token, [], $other)->assertUnauthorized();
    }

    public function testExpiredSubscriptionCannotWriteButCanReadSadPath(): void
    {
        $expired = $this->createTenant([
            'status' => TenantStatus::SUSPENDED,
            'paid_until' => now()->utc()->subDays(60),
            'trial_ends_at' => now()->utc()->subDays(90),
        ]);
        $token = $this->tokenFor(UserRole::ADMIN, $expired);
        $policy = $this->policy(['is_default' => true], $expired);

        $this->api('GET', 'sla-policies', $token, [], $expired)->assertOk();
        $this->api('GET', 'sla/business-hours', $token, [], $expired)->assertOk();
        $this->api('GET', 'sla/templates', $token, [], $expired)->assertOk();

        $this->api('POST', 'sla-policies', $token, $this->payload(), $expired)->assertForbidden();
        $this->api('PUT', 'sla-policies/' . $policy->id, $token, ['name' => 'X'], $expired)->assertForbidden();
        $this->api('DELETE', 'sla-policies/' . $policy->id, $token, [], $expired)->assertForbidden();
        $this->api('POST', 'sla-policies/' . $policy->id . '/default', $token, [], $expired)->assertForbidden();
        $this->api('POST', 'sla/templates/import', $token, ['templates' => [['key' => 'urgent']]], $expired)->assertForbidden();
        $this->api('PUT', 'sla/business-hours', $token, [
            'timezone' => 'UTC',
            'working_days' => [1],
            'start_time' => '08:00',
            'end_time' => '18:00',
        ], $expired)->assertForbidden();
    }
}
