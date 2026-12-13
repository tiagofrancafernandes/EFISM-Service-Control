<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\Attachment;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Department;
use App\Models\FaqArticle;
use App\Models\ServiceOrder;
use App\Models\SlaPolicy;
use App\Models\Tenant;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Domain\SlaSettingsService;
use Generator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithTenantSchemas;
use Tests\Concerns\MakesTenantApiRequests;
use Tests\TestCase;

/**
 * Proves the whole MVP flow through the HTTP API: FAQ lookup, ticket opening with protocol and SLA,
 * agent reply + tag + service order conversion, technician field execution (checklist, photos,
 * signature, PDF) and the final closing with a complete timeline. A second test runs the same flow
 * in two tenants at the same time (step by step) and asserts that nothing leaks between them.
 */
class MvpEndToEndFlowTest extends TestCase
{
    use InteractsWithTenantSchemas;
    use MakesTenantApiRequests;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        config(['attachments.disk' => 'attachments-test']);
        Storage::fake('attachments-test');
        SlaSettingsService::flush();

        // A Monday at noon (UTC): inside the default business hours of the SLA engine.
        $this->travelTo('2026-12-14 12:00:00');

        $this->tenant = $this->createTenant();
    }

    protected function tearDown(): void
    {
        SlaSettingsService::flush();

        parent::tearDown();
    }

    // ---------------------------------------------------------------- scenarios

    public function testClientFlowFromFaqToClosedTicketAndFinishedOrderHappyPath(): void
    {
        $flow = $this->flow($this->tenant, 'alpha');

        foreach ($flow as $step) {
            $this->assertIsString($step);
        }

        $result = $flow->getReturn();

        $this->assertMatchesRegularExpression('/^\d{4}-\d{6}$/', $result['protocol']);
        $this->assertSame(TicketStatus::CLOSED->value, $result['ticket_status']);
        $this->assertSame('completed', $result['order_status']);
        $this->assertSame(
            ['public_reply', 'internal_note', 'os_converted', 'os_started', 'os_completed'],
            $result['milestones'],
        );
    }

    public function testTwoTenantsRunTheWholeFlowInParallelWithoutLeakingDataHappyPath(): void
    {
        $tenantB = $this->createTenant(['name' => 'Second Tenant']);

        $flowA = $this->flow($this->tenant, 'alpha');
        $flowB = $this->flow($tenantB, 'bravo');

        // Round robin: one step of each tenant at a time, so their data is interleaved in time.
        while ($flowA->valid() || $flowB->valid()) {
            $flowA->next();
            $flowB->next();
        }

        $a = $flowA->getReturn();
        $b = $flowB->getReturn();

        $this->assertSame(TicketStatus::CLOSED->value, $a['ticket_status']);
        $this->assertSame(TicketStatus::CLOSED->value, $b['ticket_status']);

        // Independent protocol and code sequences: both tenants issued their first protocol.
        $this->assertSame($a['protocol'], $b['protocol']);
        $this->assertSame($a['order_code'], $b['order_code']);
        $this->assertNotSame($a['public_token'], $b['public_token']);

        $this->assertTenantHoldsOnly($this->tenant, $a['title'], $b['title']);
        $this->assertTenantHoldsOnly($tenantB, $b['title'], $a['title']);

        $this->assertStorageIsSeparated($a, $b);
        $this->assertTokensDoNotCross($a, $b);
        $this->assertPublicDataDoesNotCross($a, $b);
    }

    public function testFlowGuardsRejectUnauthorizedActorsSadPath(): void
    {
        $actors = $this->actors($this->tenant, 'alpha');

        // Without a token nothing but the public endpoints answers (checked first: the test client caches the guard user).
        $this->api('GET', 'tickets', null)->assertUnauthorized();
        $this->api('POST', 'tickets', null, ['title' => 'x', 'description' => 'y'])->assertUnauthorized();
        $this->api('GET', 'service-orders', null)->assertUnauthorized();

        $ticket = $this->api('POST', 'tickets', $actors['client_token'], [
            'title' => 'Printer jammed',
            'description' => 'The printer jams.',
        ])->assertCreated();
        $ticketId = (int) $ticket->json('data.id');

        // The client cannot act as staff.
        $this->api('POST', 'tickets/' . $ticketId . '/service-orders', $actors['client_token'])->assertForbidden();
        $this->api('POST', 'tickets/' . $ticketId . '/notes', $actors['client_token'], ['content' => 'x'])->assertForbidden();

        // The technician has no access to the ticket itself, only to the orders assigned to him.
        $this->api('GET', 'tickets/' . $ticketId, $actors['technician_token'])->assertForbidden();

        // Validation: empty ticket and empty reply.
        $this->api('POST', 'tickets', $actors['client_token'], [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['title', 'description']);
        $this->api('POST', 'tickets/' . $ticketId . '/replies', $actors['agent_token'], [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['content']);

        // A protocol that does not exist is not revealed.
        $this->api('POST', 'public/tickets/lookup', null, ['protocol' => '2026-999999', 'token' => str_repeat('a', 40)])
            ->assertNotFound();

        // An order cannot be completed without signature and checklist.
        $converted = $this->api('POST', 'tickets/' . $ticketId . '/service-orders', $actors['agent_token'], [
            'technician_id' => $actors['technician_id'],
        ])->assertCreated();
        $orderUrl = 'service-orders/' . $converted->json('data.id');

        $this->api('POST', $orderUrl . '/start', $actors['technician_token'])->assertOk();
        $this->api('POST', $orderUrl . '/complete', $actors['technician_token'])->assertUnprocessable();
        $this->api('GET', $orderUrl . '/pdf', $actors['technician_token'])->assertNotFound();
    }

    // ---------------------------------------------------------------- the flow

    /**
     * Runs the MVP flow of one tenant and yields after every step so that callers can interleave tenants.
     *
     * @return Generator<int, string, mixed, array<string, mixed>>
     */
    private function flow(Tenant $tenant, string $label): Generator
    {
        $title = 'Printer jammed at ' . $label;
        $actors = $this->actors($tenant, $label);

        // 1. The visitor browses the public FAQ before opening a ticket.
        $this->api('GET', 'public/faq/categories', null, [], $tenant)->assertOk()->assertJsonCount(1, 'data');
        $this->api('GET', 'public/faq/articles?search=printer', null, [], $tenant)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', 'printer-jams-' . $label);
        $this->api('GET', 'public/faq/articles/printer-jams-' . $label, null, [], $tenant)
            ->assertOk()
            ->assertJsonPath('data.title', 'Printer jams ' . $label);

        yield 'faq';

        // 2. The FAQ did not solve it: the client opens a ticket and gets protocol and SLA.
        $opened = $this->api('POST', 'tickets', $actors['client_token'], [
            'title' => $title,
            'description' => 'The printer jams every time we print more than ten pages.',
            'priority' => 'high',
        ], $tenant)
            ->assertCreated()
            ->assertJsonPath('data.status', 'open')
            ->assertJsonPath('data.customer_id', $actors['customer_id'])
            ->assertJsonPath('data.sla_policy_id', $actors['sla_policy_id'])
            ->assertJsonPath('data.sla_state', 'ok')
            ->assertJsonPath('data.department_id', $actors['department_id']);

        $ticketId = (int) $opened->json('data.id');
        $protocol = (string) $opened->json('data.protocol');
        $publicToken = (string) $opened->json('data.public_token');

        $this->assertMatchesRegularExpression('/^\d{4}-\d{6}$/', $protocol);
        $this->assertNotNull($opened->json('data.sla_first_response_due_at'));
        $this->assertNotNull($opened->json('data.sla_resolution_due_at'));
        $this->assertNull($opened->json('data.first_responded_at'));

        // The requester follows the ticket without logging in, using the public token.
        $this->api('POST', 'public/tickets/lookup', null, ['protocol' => $protocol, 'token' => $publicToken], $tenant)
            ->assertOk()
            ->assertJsonPath('data.protocol', $protocol)
            ->assertJsonPath('data.status', 'open');

        yield 'ticket opened';

        // 3. The agent replies on the timeline, leaves an internal note, tags and converts into a service order.
        $this->api('POST', 'tickets/' . $ticketId . '/replies', $actors['agent_token'], [
            'content' => 'A technician will visit you to fix the printer.',
        ], $tenant)->assertCreated();

        $this->api('POST', 'tickets/' . $ticketId . '/notes', $actors['agent_token'], [
            'content' => 'Fuser unit is probably worn out. Bring a spare part.',
        ], $tenant)->assertCreated();

        yield 'agent answered';

        $this->api('PUT', 'tickets/' . $ticketId, $actors['agent_token'], ['tags' => ['hardware', 'printer']], $tenant)
            ->assertOk()
            ->assertJsonPath('data.tags', ['hardware', 'printer']);

        $this->api('GET', 'tickets/' . $ticketId, $actors['agent_token'], [], $tenant)
            ->assertOk()
            ->assertJsonPath('data.sla_state', 'ok');

        $this->assertNotNull($this->api('GET', 'tickets/' . $ticketId, $actors['agent_token'], [], $tenant)
            ->json('data.first_responded_at'));

        yield 'ticket tagged';

        $converted = $this->api('POST', 'tickets/' . $ticketId . '/service-orders', $actors['agent_token'], [
            'justification' => 'On-site repair is required.',
            'technician_id' => $actors['technician_id'],
            'scheduled_for' => now()->utc()->addDay()->toIso8601String(),
        ], $tenant)
            ->assertCreated()
            ->assertJsonPath('data.status', 'scheduled')
            ->assertJsonPath('data.protocol', $protocol)
            ->assertJsonPath('data.technician_id', $actors['technician_id']);

        $orderId = (int) $converted->json('data.id');
        $orderCode = (string) $converted->json('data.code');
        $orderUrl = 'service-orders/' . $orderId;

        yield 'converted to service order';

        // 4. The technician executes the order from the phone: start, checklist, photos, signature, completion.
        $this->api('GET', 'service-orders', $actors['technician_token'], [], $tenant)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $orderId);

        $this->api('POST', $orderUrl . '/start', $actors['technician_token'], [], $tenant)
            ->assertOk()
            ->assertJsonPath('data.status', 'in_progress');

        yield 'order started';

        $this->api('PUT', $orderUrl . '/draft', $actors['technician_token'], [
            'technical_report' => 'Replaced the fuser unit and cleaned the paper path.',
            'checklist' => [
                ['label' => 'Power off the device', 'checked' => true, 'required' => true],
                ['label' => 'Replace the fuser', 'checked' => true, 'required' => true],
                ['label' => 'Print a test page', 'checked' => true],
            ],
        ], $tenant)->assertOk();

        foreach (['before', 'after'] as $kind) {
            $this->api('POST', $orderUrl . '/photos', $actors['technician_token'], [
                'kind' => $kind,
                'file' => UploadedFile::fake()->image($kind . '.jpg', 300, 200),
            ], $tenant)->assertCreated()->assertJsonPath('data.kind', $kind);
        }

        yield 'checklist and photos';

        $this->api('PUT', $orderUrl . '/signature', $actors['technician_token'], [
            'signature' => $this->signature(),
            'signer_name' => 'Client ' . $label,
        ], $tenant)->assertOk()->assertJsonPath('data.has_signature', true);

        $this->api('POST', $orderUrl . '/complete', $actors['technician_token'], [], $tenant)
            ->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.report_available', true)
            ->assertJsonPath('data.ticket.status', 'resolved');

        yield 'order completed';

        // The PDF is generated and downloadable by the technician, the agent and the client of the order.
        foreach (['technician_token', 'agent_token', 'client_token'] as $viewer) {
            $pdf = $this->api('GET', $orderUrl . '/pdf', $actors[$viewer], [], $tenant)->assertOk();

            $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
            $this->assertStringStartsWith('%PDF', $pdf->streamedContent());
        }

        yield 'pdf downloaded';

        // 5. The agent closes the ticket: both records are finished and the history is complete.
        $this->api('POST', 'tickets/' . $ticketId . '/status', $actors['agent_token'], ['status' => 'closed'], $tenant)
            ->assertOk()
            ->assertJsonPath('data.status', 'closed');

        yield 'ticket closed';

        $timeline = $this->api('GET', 'tickets/' . $ticketId . '/timeline?per_page=100', $actors['agent_token'], [], $tenant)
            ->assertOk()
            ->json('data');
        $types = array_column($timeline, 'type');
        $milestones = array_values(array_intersect($types, ['public_reply', 'internal_note', 'os_converted', 'os_started', 'os_completed']));

        $this->assertContains('status_change', $types);
        $this->assertGreaterThanOrEqual(2, count(array_keys($types, 'status_change', true)));

        // The client sees the public conversation only: no internal note and no service order bookkeeping.
        $clientTypes = array_column(
            $this->api('GET', 'tickets/' . $ticketId . '/timeline?per_page=100', $actors['client_token'], [], $tenant)
                ->assertOk()
                ->json('data'),
            'type',
        );

        $this->assertContains('public_reply', $clientTypes);
        $this->assertNotContains('internal_note', $clientTypes);
        $this->assertNotContains('os_completed', $clientTypes);

        $this->api('POST', 'public/tickets/lookup', null, ['protocol' => $protocol, 'token' => $publicToken], $tenant)
            ->assertOk()
            ->assertJsonPath('data.status', 'closed');

        $final = $tenant->run(static function () use ($ticketId, $orderId): array {
            $ticket = Ticket::query()->findOrFail($ticketId);
            $order = ServiceOrder::query()->findOrFail($orderId);

            return [
                'ticket_status' => $ticket->status->value,
                'order_status' => $order->status->value,
                'attachments' => Attachment::query()->count(),
                'pdf_path' => $order->report_pdf_path,
            ];
        });

        // Two photos and the signature are stored; the PDF path points to the tenant directory.
        $this->assertGreaterThanOrEqual(2, $final['attachments']);
        $this->assertStringContainsString((string) $tenant->getTenantKey(), (string) $final['pdf_path']);
        $this->assertTrue(Storage::disk('attachments-test')->exists((string) $final['pdf_path']));

        return [
            'title' => $title,
            'protocol' => $protocol,
            'public_token' => $publicToken,
            'ticket_id' => $ticketId,
            'order_id' => $orderId,
            'order_code' => $orderCode,
            'ticket_status' => $final['ticket_status'],
            'order_status' => $final['order_status'],
            'pdf_path' => (string) $final['pdf_path'],
            'milestones' => $milestones,
            'tokens' => $actors,
            'faq_slug' => 'printer-jams-' . $label,
        ];
    }

    // ---------------------------------------------------------------- isolation assertions

    private function assertTenantHoldsOnly(Tenant $tenant, string $ownTitle, string $foreignTitle): void
    {
        $data = $tenant->run(static fn (): array => [
            'tickets' => Ticket::query()->pluck('title')->all(),
            'orders' => ServiceOrder::query()->pluck('title')->all(),
            'faq' => FaqArticle::query()->pluck('title')->all(),
            'attachments' => Attachment::query()->count(),
        ]);

        $this->assertSame([$ownTitle], $data['tickets']);
        $this->assertSame([$ownTitle], $data['orders']);
        $this->assertNotContains($foreignTitle, $data['tickets']);
        $this->assertNotContains($foreignTitle, $data['orders']);
        $this->assertCount(1, $data['faq']);
        $this->assertGreaterThanOrEqual(2, $data['attachments']);
    }

    /**
     * @param array<string, mixed> $a
     * @param array<string, mixed> $b
     */
    private function assertStorageIsSeparated(array $a, array $b): void
    {
        $this->assertNotSame($a['pdf_path'], $b['pdf_path']);
        $this->assertStringStartsWith('tenants/' . $this->tenant->getTenantKey() . '/', $a['pdf_path']);
        $this->assertStringStartsWith('tenants/' . $b['tokens']['tenant_key'] . '/', $b['pdf_path']);

        $keyA = (string) $this->tenant->getTenantKey();
        $keyB = (string) $b['tokens']['tenant_key'];
        $files = Storage::disk('attachments-test')->allFiles();

        // Every stored file lives under the directory of exactly one tenant, and both tenants stored files.
        foreach ($files as $file) {
            $this->assertTrue(
                str_starts_with($file, 'tenants/' . $keyA . '/') || str_starts_with($file, 'tenants/' . $keyB . '/'),
                'Unexpected storage path: ' . $file,
            );
        }

        $this->assertNotSame([], array_filter($files, static fn (string $file): bool => str_starts_with($file, 'tenants/' . $keyA . '/')));
        $this->assertNotSame([], array_filter($files, static fn (string $file): bool => str_starts_with($file, 'tenants/' . $keyB . '/')));
    }

    /**
     * Sanctum tokens live in the tenant schema: a token of one tenant is anonymous in the other.
     *
     * @param array<string, mixed> $a
     * @param array<string, mixed> $b
     */
    private function assertTokensDoNotCross(array $a, array $b): void
    {
        $tenantA = $this->tenant;
        $tenantB = Tenant::query()->findOrFail($b['tokens']['tenant_key']);

        $this->api('GET', 'tickets', $b['tokens']['admin_token'], [], $tenantA)->assertUnauthorized();
        $this->api('GET', 'tickets/' . $a['ticket_id'], $b['tokens']['agent_token'], [], $tenantA)->assertUnauthorized();
        $this->api('GET', 'service-orders/' . $a['order_id'], $b['tokens']['technician_token'], [], $tenantA)->assertUnauthorized();
        $this->api('GET', 'service-orders/' . $a['order_id'] . '/pdf', $b['tokens']['client_token'], [], $tenantA)->assertUnauthorized();

        $this->api('GET', 'tickets', $a['tokens']['admin_token'], [], $tenantB)->assertUnauthorized();
        $this->api('GET', 'service-orders/' . $b['order_id'] . '/pdf', $a['tokens']['client_token'], [], $tenantB)->assertUnauthorized();
    }

    /**
     * @param array<string, mixed> $a
     * @param array<string, mixed> $b
     */
    private function assertPublicDataDoesNotCross(array $a, array $b): void
    {
        $tenantB = Tenant::query()->findOrFail($b['tokens']['tenant_key']);

        // The same protocol exists in both tenants, but each public token only opens its own ticket.
        $this->api('POST', 'public/tickets/lookup', null, ['protocol' => $a['protocol'], 'token' => $b['public_token']], $this->tenant)
            ->assertNotFound();
        $this->api('POST', 'public/tickets/lookup', null, ['protocol' => $b['protocol'], 'token' => $a['public_token']], $tenantB)
            ->assertNotFound();

        $this->api('GET', 'public/faq/articles/' . $b['faq_slug'], null, [], $this->tenant)->assertNotFound();
        $this->api('GET', 'public/faq/articles/' . $a['faq_slug'], null, [], $tenantB)->assertNotFound();

        // Authenticated listing of each tenant only exposes its own ticket.
        $this->api('GET', 'tickets', $a['tokens']['admin_token'], [], $this->tenant)
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.title', $a['title']);
        $this->api('GET', 'tickets', $b['tokens']['admin_token'], [], $tenantB)
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.title', $b['title']);
    }

    // ---------------------------------------------------------------- fixtures

    /**
     * Demo-like data of one tenant: department, default SLA, customer, FAQ article and one user per profile.
     *
     * @return array<string, mixed>
     */
    private function actors(Tenant $tenant, string $label): array
    {
        $data = $tenant->run(static function () use ($label): array {
            $department = Department::factory()->create(['is_default' => true, 'is_active' => true]);
            $policy = SlaPolicy::factory()->create([
                'is_default' => true,
                'first_response_minutes' => 240,
                'resolution_minutes' => 600,
            ]);
            $customer = Customer::factory()->create(['name' => 'Customer ' . $label]);

            $category = Category::factory()->create(['is_active' => true]);

            FaqArticle::factory()->published()->create([
                'category_id' => $category->id,
                'title' => 'Printer jams ' . $label,
                'slug' => 'printer-jams-' . $label,
                'content' => 'Open the tray and remove the stuck paper.',
            ]);

            return [
                'department_id' => $department->id,
                'sla_policy_id' => $policy->id,
                'customer_id' => $customer->id,
            ];
        });

        $agent = $this->userFor(UserRole::AGENT, $tenant);
        $tenant->run(static fn () => $agent->departments()->attach($data['department_id']));

        $client = $tenant->run(static function () use ($data): User {
            $user = User::factory()->create([
                'email' => 'client-' . bin2hex(random_bytes(3)) . '@customer.test',
                'customer_id' => $data['customer_id'],
            ]);
            $user->assignRole(UserRole::CLIENT->value);

            return $user;
        });

        $technician = $this->userFor(UserRole::TECHNICIAN, $tenant);

        return array_merge($data, [
            'tenant_key' => (string) $tenant->getTenantKey(),
            'technician_id' => $technician->id,
            'admin_token' => $this->tokenFor(UserRole::ADMIN, $tenant),
            'agent_token' => $this->tokenOf($agent, $tenant),
            'client_token' => $this->tokenOf($client, $tenant),
            'technician_token' => $this->tokenOf($technician, $tenant),
        ]);
    }

    private function signature(): string
    {
        $image = imagecreatetruecolor(200, 80);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 255, 255, 255));

        ob_start();
        imagepng($image);

        return base64_encode((string) ob_get_clean());
    }
}
