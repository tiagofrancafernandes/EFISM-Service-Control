<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ServiceChannel;
use App\Enums\TenantPermission;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Exceptions\ImmutableRecordException;
use App\Models\Customer;
use App\Models\Department;
use App\Models\ServiceRecord;
use App\Models\Tenant;
use App\Models\Ticket;
use App\Models\TicketTimeline;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\TenantRolesAndPermissionsSeeder;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Tests\Concerns\InteractsWithTenantSchemas;
use Tests\Concerns\MakesTenantApiRequests;
use Tests\TestCase;

class ServiceRecordTest extends TestCase
{
    use InteractsWithTenantSchemas;
    use MakesTenantApiRequests;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = $this->createTenant();
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function ticket(array $attributes = []): Ticket
    {
        return $this->tenant->run(static fn (): Ticket => Ticket::factory()->create($attributes));
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'channel' => 'phone',
            'minutes_spent' => 25,
            'summary' => 'Walked the customer through the router reset.',
        ], $overrides);
    }

    private function url(Ticket $ticket): string
    {
        return 'tickets/' . $ticket->id . '/service-records';
    }

    public function testAgentRegistersAServiceHappyPath(): void
    {
        $agent = $this->userFor(UserRole::AGENT);
        $ticket = $this->ticket();

        $this->api('POST', $this->url($ticket), $this->tokenOf($agent), $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.channel', 'phone')
            ->assertJsonPath('data.minutes_spent', 25)
            ->assertJsonPath('data.summary', 'Walked the customer through the router reset.')
            ->assertJsonPath('data.author.id', $agent->id)
            ->assertJsonPath('data.ticket_id', $ticket->id);

        $this->assertSame(1, $this->tenant->run(static fn (): int => ServiceRecord::query()->count()));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function channels(): array
    {
        return array_combine(ServiceChannel::values(), array_map(static fn (string $value): array => [$value], ServiceChannel::values()));
    }

    #[DataProvider('channels')]
    public function testEveryChannelIsAcceptedHappyPath(string $channel): void
    {
        $ticket = $this->ticket();

        $this->api('POST', $this->url($ticket), $this->tokenFor(UserRole::ADMIN), $this->payload(['channel' => $channel]))
            ->assertCreated()
            ->assertJsonPath('data.channel', $channel);
    }

    public function testChannelSetMatchesTheRequirementHappyPath(): void
    {
        $this->assertEqualsCanonicalizing(['phone', 'email', 'in_person', 'chat'], ServiceChannel::values());
    }

    public function testRegisteringAServiceLeavesAnInternalTimelineEntryHappyPath(): void
    {
        $agent = $this->userFor(UserRole::AGENT);
        $ticket = $this->ticket();
        $token = $this->tokenOf($agent);

        $id = $this->api('POST', $this->url($ticket), $token, $this->payload(['channel' => 'chat', 'minutes_spent' => 10]))
            ->assertCreated()->json('data.id');

        $this->api('GET', 'tickets/' . $ticket->id . '/timeline', $token)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.type', 'service_record')
            ->assertJsonPath('data.0.is_internal', true)
            ->assertJsonPath('data.0.metadata.service_record_id', $id)
            ->assertJsonPath('data.0.metadata.channel', 'chat')
            ->assertJsonPath('data.0.metadata.minutes_spent', 10)
            ->assertJsonPath('data.0.author.id', $agent->id);
    }

    public function testServiceRecordsAreNeverShownToClientsInTheTimelineHappyPath(): void
    {
        $client = $this->tenant->run(static function (): User {
            $user = User::factory()->create(['customer_id' => Customer::factory()->create()->id]);
            $user->assignRole(UserRole::CLIENT->value);

            return $user;
        });
        $ticket = $this->ticket(['requester_id' => $client->id, 'customer_id' => $client->customer_id]);

        $this->api('POST', $this->url($ticket), $this->tokenFor(UserRole::AGENT), $this->payload(['summary' => 'SECRET-SERVICE']))
            ->assertCreated();

        $response = $this->api('GET', 'tickets/' . $ticket->id . '/timeline', $this->tokenOf($client))->assertOk();

        $response->assertJsonCount(0, 'data');
        $this->assertStringNotContainsString('SECRET-SERVICE', (string) $response->getContent());

        $lookup = $this->api('POST', 'public/tickets/lookup', null, [
            'protocol' => $ticket->protocol,
            'token' => $ticket->getAttributeValue('public_token'),
        ])->assertOk();
        $this->assertStringNotContainsString('SECRET-SERVICE', (string) $lookup->getContent());
    }

    public function testListIsNewestFirstWithTotalMinutesAndPaginationHappyPath(): void
    {
        $ticket = $this->ticket();
        $other = $this->ticket();
        $base = CarbonImmutable::parse('2026-03-01 10:00:00', 'UTC');

        $this->tenant->run(static function () use ($ticket, $other, $base): void {
            foreach ([10, 20, 30] as $index => $minutes) {
                $record = ServiceRecord::factory()->make(['ticket_id' => $ticket->id, 'minutes_spent' => $minutes]);
                $record->forceFill(['created_at' => $base->addMinutes($index)])->save();
            }

            ServiceRecord::factory()->create(['ticket_id' => $other->id, 'minutes_spent' => 999]);
        });
        $token = $this->tokenFor(UserRole::ADMIN);

        $response = $this->api('GET', $this->url($ticket), $token)->assertOk();

        $this->assertSame([30, 20, 10], $response->json('data.*.minutes_spent'));
        $this->assertSame(60, $response->json('total_minutes'));
        $this->assertSame(3, $response->json('meta.total'));

        $paged = $this->api('GET', $this->url($ticket) . '?per_page=2&page=2', $token)->assertOk();
        $this->assertSame([10], $paged->json('data.*.minutes_spent'));
        $this->assertSame(60, $paged->json('total_minutes'));
    }

    public function testListIsEmptyForATicketWithoutRecordsHappyPath(): void
    {
        $this->api('GET', $this->url($this->ticket()), $this->tokenFor(UserRole::AGENT))
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('total_minutes', 0);
    }

    public function testClientAndTechnicianCannotViewOrRegisterServicesSadPath(): void
    {
        $client = $this->tenant->run(static function (): User {
            $user = User::factory()->create(['customer_id' => Customer::factory()->create()->id]);
            $user->assignRole(UserRole::CLIENT->value);

            return $user;
        });
        $ticket = $this->ticket(['requester_id' => $client->id, 'customer_id' => $client->customer_id]);

        foreach ([$this->tokenOf($client), $this->tokenFor(UserRole::TECHNICIAN)] as $token) {
            $this->api('GET', $this->url($ticket), $token)->assertForbidden();
            $this->api('POST', $this->url($ticket), $token, $this->payload())->assertForbidden();
        }

        $this->assertSame(0, $this->tenant->run(static fn (): int => ServiceRecord::query()->count()));
    }

    public function testAgentOfAnotherDepartmentCannotAccessSadPath(): void
    {
        $agent = $this->userFor(UserRole::AGENT);
        $this->tenant->run(static function () use ($agent): void {
            $agent->departments()->attach(Department::factory()->create()->id);
        });
        $ticket = $this->ticket(['department_id' => $this->tenant->run(static fn (): int => Department::factory()->create()->id)]);
        $token = $this->tokenOf($agent);

        $this->api('GET', $this->url($ticket), $token)->assertForbidden();
        $this->api('POST', $this->url($ticket), $token, $this->payload())->assertForbidden();
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidPayloads(): array
    {
        return [
            'missing channel' => [['channel' => null], 'channel'],
            'unknown channel' => [['channel' => 'carrier_pigeon'], 'channel'],
            'missing minutes' => [['minutes_spent' => null], 'minutes_spent'],
            'zero minutes' => [['minutes_spent' => 0], 'minutes_spent'],
            'negative minutes' => [['minutes_spent' => -5], 'minutes_spent'],
            'more than a day' => [['minutes_spent' => 1441], 'minutes_spent'],
            'fractional minutes' => [['minutes_spent' => 1.5], 'minutes_spent'],
            'text minutes' => [['minutes_spent' => 'ten'], 'minutes_spent'],
            'missing summary' => [['summary' => null], 'summary'],
            'empty summary' => [['summary' => ''], 'summary'],
            'summary too long' => [['summary' => str_repeat('a', 5001)], 'summary'],
        ];
    }

    /**
     * @param array<string, mixed> $overrides
     */
    #[DataProvider('invalidPayloads')]
    public function testInvalidPayloadIsRejectedSadPath(array $overrides, string $field): void
    {
        $ticket = $this->ticket();

        $this->api('POST', $this->url($ticket), $this->tokenFor(UserRole::ADMIN), $this->payload($overrides))
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);

        $this->assertSame(0, $this->tenant->run(static fn (): int => ServiceRecord::query()->count()));
    }

    public function testBoundaryMinutesAreAcceptedHappyPath(): void
    {
        $ticket = $this->ticket();
        $token = $this->tokenFor(UserRole::ADMIN);

        $this->api('POST', $this->url($ticket), $token, $this->payload(['minutes_spent' => 1]))->assertCreated();
        $this->api('POST', $this->url($ticket), $token, $this->payload(['minutes_spent' => 1440]))->assertCreated();
    }

    public function testClosedTicketRejectsNewRecordsAndKeepsNoTraceSadPath(): void
    {
        $ticket = $this->ticket(['status' => TicketStatus::CLOSED]);

        $this->api('POST', $this->url($ticket), $this->tokenFor(UserRole::ADMIN), $this->payload())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('ticket');

        $this->assertSame(0, $this->tenant->run(static fn (): int => ServiceRecord::query()->count()));
        $this->assertSame(0, $this->tenant->run(static fn (): int => TicketTimeline::query()->count()));
    }

    public function testServiceRecordsAreImmutableSadPath(): void
    {
        $ticket = $this->ticket();
        $record = $this->tenant->run(static fn (): ServiceRecord => ServiceRecord::factory()->create(['ticket_id' => $ticket->id, 'summary' => 'original']));
        $token = $this->tokenFor(UserRole::ADMIN);

        foreach (['PUT', 'PATCH', 'DELETE'] as $method) {
            $status = $this->api($method, $this->url($ticket) . '/' . $record->id, $token, $this->payload())->getStatusCode();

            // There is no item route at all, so no verb can reach a record.
            $this->assertContains($status, [404, 405]);
        }

        $this->tenant->run(function () use ($record): void {
            $loaded = ServiceRecord::query()->findOrFail($record->id);

            foreach ([
                static fn () => $loaded->update(['summary' => 'changed']),
                static fn () => $loaded->delete(),
                static fn () => ServiceRecord::query()->update(['summary' => 'changed']),
                static fn () => ServiceRecord::query()->delete(),
            ] as $attempt) {
                try {
                    $attempt();
                    $this->fail('The immutable record was changed.');
                } catch (ImmutableRecordException) {
                    $this->addToAssertionCount(1);
                }
            }

            $this->assertSame('original', ServiceRecord::query()->findOrFail($record->id)->summary);
        });
    }

    public function testRecordAndTimelineEntryAreWrittenAtomicallyHappyPath(): void
    {
        $ticket = $this->ticket();

        $this->api('POST', $this->url($ticket), $this->tokenFor(UserRole::ADMIN), $this->payload())->assertCreated();

        $this->assertSame(1, $this->tenant->run(static fn (): int => ServiceRecord::query()->count()));
        $this->assertSame(1, $this->tenant->run(static fn (): int => TicketTimeline::query()->count()));
    }

    public function testRoutesRequireAuthenticationSadPath(): void
    {
        $ticket = $this->ticket();

        $this->api('GET', $this->url($ticket), null)->assertUnauthorized();
        $this->api('POST', $this->url($ticket), null, $this->payload())->assertUnauthorized();
    }

    public function testRecordsAreIsolatedBetweenTenantsHappyPath(): void
    {
        $other = $this->createTenant();
        $mine = $this->ticket();
        $theirs = $other->run(static fn (): Ticket => Ticket::factory()->create());

        $this->api('POST', $this->url($mine), $this->tokenFor(UserRole::ADMIN), $this->payload(['minutes_spent' => 11]))->assertCreated();
        $this->api('POST', $this->url($theirs), $this->tokenFor(UserRole::ADMIN, $other), $this->payload(['minutes_spent' => 22]), $other)->assertCreated();

        $this->assertSame(11, $this->api('GET', $this->url($mine), $this->tokenFor(UserRole::ADMIN))->json('total_minutes'));
        $this->assertSame(22, $this->api('GET', $this->url($theirs), $this->tokenFor(UserRole::ADMIN, $other), [], $other)->json('total_minutes'));
        $this->assertSame(1, $other->run(static fn (): int => ServiceRecord::query()->count()));
    }

    public function testPermissionsExistForExistingTenantsAfterReSeedingHappyPath(): void
    {
        $this->tenant->run(function (): void {
            // Simulates a tenant provisioned before this task: the new permissions do not exist yet.
            Permission::query()->whereIn('name', [
                TenantPermission::SERVICE_RECORDS_VIEW->value,
                TenantPermission::SERVICE_RECORDS_CREATE->value,
            ])->delete();
            app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

            $this->assertFalse(Permission::query()->where('name', 'service-records.view')->exists());

            (new TenantRolesAndPermissionsSeeder())->run();
            (new TenantRolesAndPermissionsSeeder())->run();

            $roles = [];

            foreach (UserRole::cases() as $role) {
                $roles[$role->value] = \Spatie\Permission\Models\Role::findByName($role->value, 'web')
                    ->hasPermissionTo('service-records.create');
            }

            $this->assertSame(['admin' => true, 'agent' => true, 'technician' => false, 'client' => false], $roles);
            $this->assertSame(1, Permission::query()->where('name', 'service-records.view')->count());
        });
    }
}
