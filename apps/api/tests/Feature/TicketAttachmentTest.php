<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Attachment;
use App\Models\Department;
use App\Models\Tenant;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithTenantSchemas;
use Tests\Concerns\MakesTenantApiRequests;
use Tests\TestCase;

class TicketAttachmentTest extends TestCase
{
    use InteractsWithTenantSchemas;
    use MakesTenantApiRequests;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        config(['attachments.disk' => 'attachments-test']);
        Storage::fake('attachments-test');

        $this->tenant = $this->createTenant();
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Ticket $ticket): array
    {
        return [
            'attachable_type' => 'ticket',
            'attachable_id' => $ticket->id,
            'file' => UploadedFile::fake()->create('print.pdf', 50, 'application/pdf'),
        ];
    }

    public function testTicketIsRegisteredAsAttachableAndMorphAliasHappyPath(): void
    {
        $this->assertSame(Ticket::class, config('attachments.attachables.ticket'));
        $this->assertSame(Ticket::class, \Illuminate\Database\Eloquent\Relations\Relation::getMorphedModel('ticket'));
    }

    public function testAgentOfTheDepartmentAttachesFilesToATicketHappyPath(): void
    {
        $agent = $this->userFor(UserRole::AGENT);
        $ticket = $this->tenant->run(static function () use ($agent): Ticket {
            $department = Department::factory()->create();
            $agent->departments()->attach($department->id);

            return Ticket::factory()->create(['department_id' => $department->id]);
        });
        $token = $this->tokenOf($agent);

        $this->api('POST', 'attachments', $token, $this->payload($ticket))
            ->assertCreated()
            ->assertJsonPath('data.attachable_type', 'ticket');
        $this->api('GET', 'attachments?attachable_type=ticket&attachable_id=' . $ticket->id, $token)
            ->assertOk()->assertJsonCount(1, 'data');
    }

    public function testClientAttachesToOwnTicketButNotToSomeoneElsesSadPath(): void
    {
        $client = $this->tenant->run(static function (): User {
            $user = User::factory()->create(['email' => 'c@acme.test']);
            $user->assignRole(UserRole::CLIENT->value);

            return $user;
        });
        $own = $this->tenant->run(static fn (): Ticket => Ticket::factory()->create(['requester_id' => $client->id]));
        $foreign = $this->tenant->run(static fn (): Ticket => Ticket::factory()->create());
        $token = $this->tokenOf($client);

        $this->api('POST', 'attachments', $token, $this->payload($own))->assertCreated();
        $this->api('POST', 'attachments', $token, $this->payload($foreign))->assertForbidden();
        $this->api('GET', 'attachments?attachable_type=ticket&attachable_id=' . $foreign->id, $token)->assertForbidden();
    }

    public function testAgentCannotAttachToTicketOfAnotherDepartmentSadPath(): void
    {
        $agent = $this->userFor(UserRole::AGENT);
        $ticket = $this->tenant->run(static fn (): Ticket => Ticket::factory()->create([
            'department_id' => Department::factory()->create()->id,
        ]));

        $this->api('POST', 'attachments', $this->tokenOf($agent), $this->payload($ticket))->assertForbidden();
    }

    public function testDeletingATicketRemovesItsFilesFromStorageHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $ticket = $this->tenant->run(static fn (): Ticket => Ticket::factory()->create());

        $this->api('POST', 'attachments', $token, $this->payload($ticket))->assertCreated();

        $path = $this->tenant->run(static fn (): string => Attachment::query()->firstOrFail()->path);
        Storage::disk('attachments-test')->assertExists($path);

        $this->api('DELETE', 'tickets/' . $ticket->id, $token)->assertOk();

        Storage::disk('attachments-test')->assertMissing($path);
    }
}
