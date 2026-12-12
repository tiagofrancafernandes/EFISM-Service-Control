<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\TenantStatus;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Tenant;
use App\Models\Ticket;
use App\Models\User;
use Tests\Concerns\InteractsWithTenantSchemas;
use Tests\Concerns\MakesTenantApiRequests;
use Tests\TestCase;

class PublicTicketLookupTest extends TestCase
{
    use InteractsWithTenantSchemas;
    use MakesTenantApiRequests;

    private Tenant $tenant;

    private Ticket $ticket;

    private User $requester;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = $this->createTenant();

        $this->tenant->run(function (): void {
            $customer = Customer::factory()->create(['email' => 'billing@customer.test']);
            $this->requester = User::factory()->create(['email' => 'Requester@Customer.test', 'customer_id' => $customer->id]);
            $this->requester->assignRole(UserRole::CLIENT->value);

            $this->ticket = Ticket::factory()->create([
                'customer_id' => $customer->id,
                'requester_id' => $this->requester->id,
                'category_id' => Category::factory()->create(['name' => 'Hardware'])->id,
                'status' => TicketStatus::IN_PROGRESS,
                'description' => 'Sensitive internal description',
            ]);
        });
    }

    /**
     * @param array<string, mixed> $data
     */
    private function lookup(array $data, ?Tenant $tenant = null): \Illuminate\Testing\TestResponse
    {
        return $this->api('POST', 'public/tickets/lookup', null, $data, $tenant);
    }

    public function testRequesterFindsTicketByProtocolAndEmailHappyPath(): void
    {
        $this->lookup(['protocol' => $this->ticket->protocol, 'email' => 'requester@customer.test'])
            ->assertOk()
            ->assertJsonPath('data.protocol', $this->ticket->protocol)
            ->assertJsonPath('data.code', $this->ticket->code)
            ->assertJsonPath('data.status', 'in_progress')
            ->assertJsonPath('data.category', 'Hardware');
    }

    public function testRequesterFindsTicketByProtocolAndTokenHappyPath(): void
    {
        $this->lookup(['protocol' => $this->ticket->protocol, 'token' => $this->ticket->getAttributeValue('public_token')])
            ->assertOk()
            ->assertJsonPath('data.protocol', $this->ticket->protocol);
    }

    public function testCustomerEmailAlsoProvesOwnershipAndProtocolIsNormalizedHappyPath(): void
    {
        $this->lookup(['protocol' => '  ' . strtolower($this->ticket->protocol) . ' ', 'email' => 'BILLING@customer.test'])
            ->assertOk();
    }

    public function testResponseExposesOnlyNonSensitiveDataHappyPath(): void
    {
        $response = $this->lookup(['protocol' => $this->ticket->protocol, 'email' => 'requester@customer.test'])->assertOk();

        // The public timeline (004-02) is an additional, separately tested key.
        $payload = array_diff_key($response->json('data'), ['timeline' => true]);

        $this->assertEqualsCanonicalizing(
            ['protocol', 'code', 'title', 'status', 'priority', 'category', 'created_at', 'updated_at', 'resolved_at', 'closed_at'],
            array_keys($payload),
        );
        $this->assertStringNotContainsString('Sensitive', (string) $response->getContent());
        $this->assertStringNotContainsString((string) $this->ticket->getAttributeValue('public_token'), (string) $response->getContent());
    }

    public function testWrongEmailIsNotFoundSadPath(): void
    {
        $this->lookup(['protocol' => $this->ticket->protocol, 'email' => 'someone@else.test'])
            ->assertNotFound()
            ->assertJsonPath('code', 'TICKET_NOT_FOUND');
    }

    public function testWrongTokenIsNotFoundSadPath(): void
    {
        $this->lookup(['protocol' => $this->ticket->protocol, 'token' => str_repeat('x', 40)])->assertNotFound();
    }

    public function testUnknownProtocolIsIndistinguishableFromWrongProofSadPath(): void
    {
        $unknown = $this->lookup(['protocol' => '2026-999999', 'email' => 'requester@customer.test']);
        $wrong = $this->lookup(['protocol' => $this->ticket->protocol, 'email' => 'nobody@x.test']);

        $unknown->assertNotFound();
        $this->assertSame($unknown->json(), $wrong->json());
    }

    public function testProtocolAloneIsNotEnoughSadPath(): void
    {
        $this->lookup(['protocol' => $this->ticket->protocol])->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'token']);
    }

    public function testValidationOfLookupInputSadPath(): void
    {
        $this->lookup(['email' => 'requester@customer.test'])->assertUnprocessable()->assertJsonValidationErrors(['protocol']);
        $this->lookup(['protocol' => $this->ticket->protocol, 'email' => 'not-an-email'])->assertUnprocessable()->assertJsonValidationErrors(['email']);
        $this->lookup(['protocol' => str_repeat('1', 31), 'email' => 'a@b.test'])->assertUnprocessable()->assertJsonValidationErrors(['protocol']);
    }

    public function testEmptyEmailDoesNotMatchTicketsWithoutRequesterSadPath(): void
    {
        $orphan = $this->tenant->run(static fn (): Ticket => Ticket::factory()->create([
            'customer_id' => Customer::factory()->create(['email' => null])->id,
        ]));

        $this->lookup(['protocol' => $orphan->protocol, 'email' => 'a@b.test'])->assertNotFound();
        $this->lookup(['protocol' => $orphan->protocol, 'token' => ''])->assertUnprocessable();
    }

    public function testLookupDoesNotCrossTenantsSadPath(): void
    {
        $other = $this->createTenant();

        $this->lookup(['protocol' => $this->ticket->protocol, 'email' => 'requester@customer.test'], $other)->assertNotFound();
    }

    public function testLookupWithoutTenantIsRejectedSadPath(): void
    {
        $this->postJson('/api/tenant/public/tickets/lookup', [
            'protocol' => $this->ticket->protocol,
            'email' => 'requester@customer.test',
        ])->assertNotFound();
    }

    public function testLookupStaysAvailableWhenTheSubscriptionExpiredHappyPath(): void
    {
        $expired = $this->createTenant([
            'status' => TenantStatus::SUSPENDED,
            'paid_until' => now()->utc()->subDays(60),
            'trial_ends_at' => now()->utc()->subDays(90),
        ]);
        $ticket = $expired->run(static fn (): Ticket => Ticket::factory()->create());

        $this->lookup(['protocol' => $ticket->protocol, 'token' => $ticket->getAttributeValue('public_token')], $expired)->assertOk();
    }

    public function testLookupIsThrottledSadPath(): void
    {
        $payload = ['protocol' => '2026-999999', 'email' => 'a@b.test'];

        for ($attempt = 0; $attempt < 30; $attempt++) {
            $this->lookup($payload)->assertNotFound();
        }

        $this->lookup($payload)->assertStatus(429);
    }
}
