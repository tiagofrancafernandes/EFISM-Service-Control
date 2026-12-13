<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\TenantStatus;
use App\Enums\TicketStatus;
use App\Enums\TimelineEntryType;
use App\Enums\UserRole;
use App\Models\Attachment;
use App\Models\Customer;
use App\Models\Department;
use App\Models\Tenant;
use App\Models\Ticket;
use App\Models\TicketTimeline;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithTenantSchemas;
use Tests\Concerns\MakesTenantApiRequests;
use Tests\TestCase;

class TicketTimelineTest extends TestCase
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
     * @param array<string, mixed> $attributes
     */
    private function ticket(array $attributes = [], ?Tenant $tenant = null): Ticket
    {
        $tenant ??= $this->tenant;

        return $tenant->run(static fn (): Ticket => Ticket::factory()->create($attributes));
    }

    private function client(?Tenant $tenant = null): User
    {
        $tenant ??= $this->tenant;

        return $tenant->run(static function (): User {
            $customer = Customer::factory()->create();
            $user = User::factory()->create(['customer_id' => $customer->id]);
            $user->assignRole(UserRole::CLIENT->value);

            return $user;
        });
    }

    private function clientTicket(User $client, TicketStatus $status = TicketStatus::OPEN): Ticket
    {
        return $this->ticket([
            'requester_id' => $client->id,
            'customer_id' => $client->customer_id,
            'status' => $status,
        ]);
    }

    private function agentIn(?Department $department = null): User
    {
        $agent = $this->userFor(UserRole::AGENT);

        if ($department !== null) {
            $this->tenant->run(static function () use ($agent, $department): void {
                $agent->departments()->attach($department->id);
            });
        }

        return $agent;
    }

    private function department(): Department
    {
        return $this->tenant->run(static fn (): Department => Department::factory()->create());
    }

    /**
     * Raw fixture entry (the service is the only production write path).
     *
     * @param array<string, mixed> $attributes
     */
    private function entry(Ticket $ticket, TimelineEntryType $type, array $attributes = []): TicketTimeline
    {
        return $this->tenant->run(static function () use ($ticket, $type, $attributes): TicketTimeline {
            $entry = TicketTimeline::factory()->type($type)->make(array_merge(['ticket_id' => $ticket->id], $attributes));
            $entry->save();

            return $entry;
        });
    }

    private function entryAt(Ticket $ticket, TimelineEntryType $type, CarbonImmutable $at, string $content): TicketTimeline
    {
        return $this->tenant->run(static function () use ($ticket, $type, $at, $content): TicketTimeline {
            $entry = TicketTimeline::factory()->type($type)->make(['ticket_id' => $ticket->id, 'content' => $content]);
            $entry->forceFill(['created_at' => $at]);
            $entry->save();

            return $entry;
        });
    }

    private function pdf(string $name = 'doc.pdf'): UploadedFile
    {
        return UploadedFile::fake()->create($name, 50, 'application/pdf');
    }

    /**
     * @return list<string>
     */
    private function types(string $token, Ticket $ticket, string $query = ''): array
    {
        return $this->api('GET', 'tickets/' . $ticket->id . '/timeline' . $query, $token)
            ->assertOk()
            ->json('data.*.type');
    }

    // ---------------------------------------------------------------- replies and notes

    public function testAgentPublicReplyIsRecordedAndSetsFirstResponseHappyPath(): void
    {
        $department = $this->department();
        $agent = $this->agentIn($department);
        $ticket = $this->ticket(['department_id' => $department->id]);

        $this->api('POST', 'tickets/' . $ticket->id . '/replies', $this->tokenOf($agent), ['content' => 'We are on it.'])
            ->assertCreated()
            ->assertJsonPath('data.type', 'public_reply')
            ->assertJsonPath('data.is_internal', false)
            ->assertJsonPath('data.content', 'We are on it.')
            ->assertJsonPath('data.author.id', $agent->id)
            ->assertJsonPath('data.metadata.author_kind', 'staff')
            ->assertJsonPath('data.metadata.first_response', true);

        $this->assertNotNull($this->tenant->run(static fn () => $ticket->fresh()->first_responded_at));
    }

    public function testOnlyTheFirstStaffReplySetsFirstRespondedAtHappyPath(): void
    {
        $admin = $this->userFor(UserRole::ADMIN);
        $ticket = $this->ticket();
        $token = $this->tokenOf($admin);

        $first = $this->api('POST', 'tickets/' . $ticket->id . '/replies', $token, ['content' => 'first'])->assertCreated();
        $firstAt = $this->tenant->run(static fn () => $ticket->fresh()->first_responded_at);

        $this->travel(10)->minutes();

        $second = $this->api('POST', 'tickets/' . $ticket->id . '/replies', $token, ['content' => 'second'])->assertCreated();
        $secondAt = $this->tenant->run(static fn () => $ticket->fresh()->first_responded_at);

        $this->assertNotNull($firstAt);
        $this->assertTrue($firstAt->equalTo($secondAt));
        $this->assertTrue($first->json('data.metadata.first_response'));
        $this->assertNull($second->json('data.metadata.first_response'));
    }

    public function testClientReplyDoesNotSetFirstResponseHappyPath(): void
    {
        $client = $this->client();
        $ticket = $this->clientTicket($client);

        $this->api('POST', 'tickets/' . $ticket->id . '/replies', $this->tokenOf($client), ['content' => 'Any news?'])
            ->assertCreated()
            ->assertJsonPath('data.type', 'public_reply')
            ->assertJsonPath('data.metadata.author_kind', 'requester')
            ->assertJsonPath('data.metadata.first_response', null);

        $this->assertNull($this->tenant->run(static fn () => $ticket->fresh()->first_responded_at));
    }

    public function testInternalNoteIsInternalAndDoesNotSetFirstResponseHappyPath(): void
    {
        $agent = $this->agentIn();
        $ticket = $this->ticket();

        $this->api('POST', 'tickets/' . $ticket->id . '/notes', $this->tokenOf($agent), ['content' => 'Customer is difficult.'])
            ->assertCreated()
            ->assertJsonPath('data.type', 'internal_note')
            ->assertJsonPath('data.is_internal', true)
            ->assertJsonPath('data.content', 'Customer is difficult.');

        $this->assertNull($this->tenant->run(static fn () => $ticket->fresh()->first_responded_at));
    }

    public function testClientCannotPostInternalNotesSadPath(): void
    {
        $client = $this->client();
        $ticket = $this->clientTicket($client);

        $this->api('POST', 'tickets/' . $ticket->id . '/notes', $this->tokenOf($client), ['content' => 'secret'])
            ->assertForbidden();

        $this->assertSame(0, $this->tenant->run(static fn (): int => TicketTimeline::query()->count()));
    }

    public function testClientCannotReplyOnSomeoneElsesTicketSadPath(): void
    {
        $client = $this->client();
        $foreign = $this->ticket();

        $token = $this->tokenOf($client);

        $this->api('POST', 'tickets/' . $foreign->id . '/replies', $token, ['content' => 'hi'])->assertForbidden();
        $this->api('GET', 'tickets/' . $foreign->id . '/timeline', $token)->assertForbidden();
    }

    public function testAgentOfAnotherDepartmentIsForbiddenSadPath(): void
    {
        $agent = $this->agentIn($this->department());
        $ticket = $this->ticket(['department_id' => $this->department()->id]);
        $token = $this->tokenOf($agent);

        $this->api('GET', 'tickets/' . $ticket->id . '/timeline', $token)->assertForbidden();
        $this->api('POST', 'tickets/' . $ticket->id . '/replies', $token, ['content' => 'x'])->assertForbidden();
        $this->api('POST', 'tickets/' . $ticket->id . '/notes', $token, ['content' => 'x'])->assertForbidden();
    }

    public function testAdminReachesTicketsOfAnyDepartmentHappyPath(): void
    {
        $ticket = $this->ticket(['department_id' => $this->department()->id]);
        $token = $this->tokenFor(UserRole::ADMIN);

        $this->api('POST', 'tickets/' . $ticket->id . '/notes', $token, ['content' => 'x'])->assertCreated();
        $this->api('GET', 'tickets/' . $ticket->id . '/timeline', $token)->assertOk()->assertJsonCount(1, 'data');
    }

    public function testTechnicianCannotReadTheTimelineSadPath(): void
    {
        $ticket = $this->ticket();

        $this->api('GET', 'tickets/' . $ticket->id . '/timeline', $this->tokenFor(UserRole::TECHNICIAN))
            ->assertForbidden();
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function protectedRoutes(): array
    {
        return [
            'list' => ['GET', 'timeline'],
            'show' => ['GET', 'timeline/1'],
            'reply' => ['POST', 'replies'],
            'note' => ['POST', 'notes'],
            'service records list' => ['GET', 'service-records'],
            'service records create' => ['POST', 'service-records'],
        ];
    }

    #[DataProvider('protectedRoutes')]
    public function testRoutesRequireAuthenticationSadPath(string $method, string $suffix): void
    {
        $ticket = $this->ticket();

        $this->api($method, 'tickets/' . $ticket->id . '/' . $suffix, null, ['content' => 'x'])->assertUnauthorized();
    }

    #[DataProvider('protectedRoutes')]
    public function testUnknownTicketIsNotFoundSadPath(string $method, string $suffix): void
    {
        $this->api($method, 'tickets/999999/' . $suffix, $this->tokenFor(UserRole::ADMIN), ['content' => 'x'])
            ->assertNotFound();
    }

    // ---------------------------------------------------------------- validation

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidMessages(): array
    {
        return [
            'missing content' => [[], 'content'],
            'empty content' => [['content' => ''], 'content'],
            'content too long' => [['content' => str_repeat('a', 10001)], 'content'],
            'content not a string' => [['content' => ['a']], 'content'],
            'attachments not an array' => [['content' => 'x', 'attachments' => 'file'], 'attachments'],
        ];
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('invalidMessages')]
    public function testInvalidReplyIsRejectedSadPath(array $payload, string $field): void
    {
        $ticket = $this->ticket();

        $this->api('POST', 'tickets/' . $ticket->id . '/replies', $this->tokenFor(UserRole::ADMIN), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('invalidMessages')]
    public function testInvalidNoteIsRejectedSadPath(array $payload, string $field): void
    {
        $ticket = $this->ticket();

        $this->api('POST', 'tickets/' . $ticket->id . '/notes', $this->tokenFor(UserRole::ADMIN), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);
    }

    public function testDisallowedFileTypeAndTooManyFilesAreRejectedSadPath(): void
    {
        $ticket = $this->ticket();
        $token = $this->tokenFor(UserRole::ADMIN);

        $this->api('POST', 'tickets/' . $ticket->id . '/replies', $token, [
            'content' => 'x',
            'attachments' => [UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload')],
        ])->assertUnprocessable()->assertJsonValidationErrors('attachments.0');

        $this->api('POST', 'tickets/' . $ticket->id . '/replies', $token, [
            'content' => 'x',
            'attachments' => array_map(fn (int $i): UploadedFile => $this->pdf($i . '.pdf'), range(1, 6)),
        ])->assertUnprocessable()->assertJsonValidationErrors('attachments');

        $this->assertSame(0, $this->tenant->run(static fn (): int => TicketTimeline::query()->count()));
    }

    public function testClosedTicketRejectsNewRepliesAndNotesSadPath(): void
    {
        $ticket = $this->ticket(['status' => TicketStatus::CLOSED]);
        $token = $this->tokenFor(UserRole::ADMIN);

        $this->api('POST', 'tickets/' . $ticket->id . '/replies', $token, ['content' => 'x'])
            ->assertUnprocessable()->assertJsonValidationErrors('ticket');
        $this->api('POST', 'tickets/' . $ticket->id . '/notes', $token, ['content' => 'x'])
            ->assertUnprocessable()->assertJsonValidationErrors('ticket');

        $this->assertSame(0, $this->tenant->run(static fn (): int => TicketTimeline::query()->count()));
    }

    public function testReplyIsAllowedOnResolvedTicketHappyPath(): void
    {
        $client = $this->client();
        $ticket = $this->clientTicket($client, TicketStatus::RESOLVED);

        $this->api('POST', 'tickets/' . $ticket->id . '/replies', $this->tokenOf($client), ['content' => 'Still broken'])
            ->assertCreated();
    }

    // ---------------------------------------------------------------- visibility per role

    private function seedMixedTimeline(Ticket $ticket): void
    {
        $this->entry($ticket, TimelineEntryType::PUBLIC_REPLY, ['content' => 'PUBLIC-REPLY']);
        $this->entry($ticket, TimelineEntryType::INTERNAL_NOTE, ['content' => 'SECRET-NOTE']);
        $this->entry($ticket, TimelineEntryType::STATUS_CHANGE, ['metadata' => ['from' => 'open', 'to' => 'in_progress']]);
        $this->entry($ticket, TimelineEntryType::ASSIGNMENT, ['metadata' => ['to' => ['id' => 1, 'name' => 'SECRET-ASSIGNEE']]]);
        $this->entry($ticket, TimelineEntryType::ATTACHMENT, ['metadata' => ['original_name' => 'photo.pdf']]);
        $this->entry($ticket, TimelineEntryType::OS_CONVERTED, ['metadata' => ['code' => 'SECRET-OS-0001']]);
        $this->entry($ticket, TimelineEntryType::OS_STARTED, ['metadata' => ['code' => 'SECRET-OS-0001']]);
        $this->entry($ticket, TimelineEntryType::OS_COMPLETED, ['metadata' => ['code' => 'SECRET-OS-0001']]);
        $this->entry($ticket, TimelineEntryType::OS_CANCELLED, ['metadata' => ['code' => 'SECRET-OS-0002']]);
        $this->entry($ticket, TimelineEntryType::SERVICE_RECORD, ['content' => 'SECRET-SERVICE']);
        $this->entry($ticket, TimelineEntryType::SLA_BREACH, ['metadata' => ['kind' => 'resolution', 'due_at' => 'SECRET-DUE']]);
    }

    public function testClientNeverSeesInternalEntriesInTheListHappyPath(): void
    {
        $client = $this->client();
        $ticket = $this->clientTicket($client);
        $this->seedMixedTimeline($ticket);

        $response = $this->api('GET', 'tickets/' . $ticket->id . '/timeline', $this->tokenOf($client))->assertOk();

        $this->assertSame(['public_reply', 'status_change', 'attachment'], $response->json('data.*.type'));
        $this->assertSame(3, $response->json('meta.total'));
        $this->assertFalse(in_array(true, $response->json('data.*.is_internal'), true));
        $this->assertStringNotContainsString('SECRET', (string) $response->getContent());
    }

    public function testStaffSeesEveryEntryTypeHappyPath(): void
    {
        $ticket = $this->ticket();
        $this->seedMixedTimeline($ticket);

        foreach ([UserRole::ADMIN, UserRole::AGENT] as $role) {
            $response = $this->api('GET', 'tickets/' . $ticket->id . '/timeline', $this->tokenFor($role))->assertOk();

            $this->assertSame(TimelineEntryType::values(), $response->json('data.*.type'));
            $this->assertStringContainsString('SECRET-NOTE', (string) $response->getContent());
        }
    }

    public function testClientCannotReachInternalEntriesThroughFiltersSadPath(): void
    {
        $client = $this->client();
        $ticket = $this->clientTicket($client);
        $this->seedMixedTimeline($ticket);
        $token = $this->tokenOf($client);

        $this->api('GET', 'tickets/' . $ticket->id . '/timeline?type=internal_note', $token)
            ->assertOk()->assertJsonCount(0, 'data');
        $this->api('GET', 'tickets/' . $ticket->id . '/timeline?type=internal_note,assignment,service_record,os_converted', $token)
            ->assertOk()->assertJsonCount(0, 'data');
        $this->api('GET', 'tickets/' . $ticket->id . '/timeline?type[]=internal_note&type[]=public_reply', $token)
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.type', 'public_reply');
    }

    public function testClientCannotShowAnInternalEntrySadPath(): void
    {
        $client = $this->client();
        $ticket = $this->clientTicket($client);
        $note = $this->entry($ticket, TimelineEntryType::INTERNAL_NOTE, ['content' => 'SECRET-NOTE']);
        $reply = $this->entry($ticket, TimelineEntryType::PUBLIC_REPLY);
        $token = $this->tokenOf($client);

        $this->api('GET', 'tickets/' . $ticket->id . '/timeline/' . $note->id, $token)->assertNotFound();
        $this->api('GET', 'tickets/' . $ticket->id . '/timeline/' . $reply->id, $token)
            ->assertOk()->assertJsonPath('data.id', $reply->id);
        $this->api('GET', 'tickets/' . $ticket->id . '/timeline/' . $note->id, $this->tokenFor(UserRole::AGENT))
            ->assertOk()->assertJsonPath('data.content', 'SECRET-NOTE');
    }

    public function testShowRejectsEntryOfAnotherTicketSadPath(): void
    {
        $ticket = $this->ticket();
        $other = $this->ticket();
        $entry = $this->entry($other, TimelineEntryType::PUBLIC_REPLY);
        $token = $this->tokenFor(UserRole::ADMIN);

        $this->api('GET', 'tickets/' . $ticket->id . '/timeline/' . $entry->id, $token)->assertNotFound();
        $this->api('GET', 'tickets/' . $ticket->id . '/timeline/999999', $token)->assertNotFound();
    }

    public function testClientSeesTheirOwnReplyButNotTheNoteTheAgentWroteAfterwardsHappyPath(): void
    {
        $client = $this->client();
        $ticket = $this->clientTicket($client);
        $agentToken = $this->tokenFor(UserRole::AGENT);
        $clientToken = $this->tokenOf($client);

        $this->api('POST', 'tickets/' . $ticket->id . '/replies', $clientToken, ['content' => 'Help'])->assertCreated();
        $this->api('POST', 'tickets/' . $ticket->id . '/notes', $agentToken, ['content' => 'HIDDEN'])->assertCreated();
        $this->api('POST', 'tickets/' . $ticket->id . '/replies', $agentToken, ['content' => 'Sure'])->assertCreated();

        $this->assertSame(['public_reply', 'public_reply'], $this->types($clientToken, $ticket));
        $this->assertSame(['public_reply', 'internal_note', 'public_reply'], $this->types($agentToken, $ticket));
    }

    // ---------------------------------------------------------------- ordering and pagination

    public function testEntriesAreChronologicalAndOrderCanBeReversedHappyPath(): void
    {
        $ticket = $this->ticket();
        $base = CarbonImmutable::parse('2026-03-01 10:00:00', 'UTC');
        // Inserted out of order on purpose: the order comes from created_at (then id), not from insertion.
        $c = $this->entryAt($ticket, TimelineEntryType::PUBLIC_REPLY, $base->addMinutes(20), 'c');
        $a = $this->entryAt($ticket, TimelineEntryType::PUBLIC_REPLY, $base, 'a');
        $b = $this->entryAt($ticket, TimelineEntryType::INTERNAL_NOTE, $base->addMinutes(10), 'b');
        $tie = $this->entryAt($ticket, TimelineEntryType::PUBLIC_REPLY, $base->addMinutes(10), 'b2');
        $token = $this->tokenFor(UserRole::ADMIN);

        $this->assertSame(
            ['a', 'b', 'b2', 'c'],
            $this->api('GET', 'tickets/' . $ticket->id . '/timeline', $token)->json('data.*.content'),
        );
        $this->assertSame(
            ['c', 'b2', 'b', 'a'],
            $this->api('GET', 'tickets/' . $ticket->id . '/timeline?order=desc', $token)->json('data.*.content'),
        );
        $this->assertSame([$a->id, $b->id, $tie->id, $c->id], $this->api('GET', 'tickets/' . $ticket->id . '/timeline', $token)->json('data.*.id'));
    }

    public function testTimelinePaginatesAndFiltersByTypeHappyPath(): void
    {
        $ticket = $this->ticket();
        $other = $this->ticket();
        $this->tenant->run(static function () use ($ticket, $other): void {
            TicketTimeline::factory()->count(7)->create(['ticket_id' => $ticket->id]);
            TicketTimeline::factory()->count(3)->type(TimelineEntryType::INTERNAL_NOTE)->create(['ticket_id' => $ticket->id]);
            TicketTimeline::factory()->count(4)->create(['ticket_id' => $other->id]);
        });
        $token = $this->tokenFor(UserRole::ADMIN);

        $page1 = $this->api('GET', 'tickets/' . $ticket->id . '/timeline?per_page=4', $token)->assertOk();
        $page3 = $this->api('GET', 'tickets/' . $ticket->id . '/timeline?per_page=4&page=3', $token)->assertOk();

        $this->assertSame(10, $page1->json('meta.total'));
        $this->assertSame(3, $page1->json('meta.last_page'));
        $this->assertCount(4, $page1->json('data'));
        $this->assertCount(2, $page3->json('data'));
        $this->assertCount(3, $this->api('GET', 'tickets/' . $ticket->id . '/timeline?type=internal_note', $token)->json('data'));
        $this->assertCount(10, $this->api('GET', 'tickets/' . $ticket->id . '/timeline?type=internal_note,public_reply', $token)->json('data'));
    }

    public function testTimelineQueryValidationSadPath(): void
    {
        $ticket = $this->ticket();
        $token = $this->tokenFor(UserRole::ADMIN);

        $this->api('GET', 'tickets/' . $ticket->id . '/timeline?type=bogus', $token)->assertUnprocessable();
        $this->api('GET', 'tickets/' . $ticket->id . '/timeline?type[]=bogus', $token)->assertUnprocessable();
        $this->api('GET', 'tickets/' . $ticket->id . '/timeline?order=sideways', $token)->assertUnprocessable();
        $this->api('GET', 'tickets/' . $ticket->id . '/timeline?per_page=0', $token)->assertUnprocessable();
        $this->api('GET', 'tickets/' . $ticket->id . '/timeline?per_page=101', $token)->assertUnprocessable();
    }

    // ---------------------------------------------------------------- automatic entries

    public function testStatusChangeIsLoggedAutomaticallyAndVisibleToClientHappyPath(): void
    {
        $client = $this->client();
        $ticket = $this->clientTicket($client);
        $agent = $this->userFor(UserRole::AGENT);

        $this->api('POST', 'tickets/' . $ticket->id . '/status', $this->tokenOf($agent), ['status' => 'in_progress'])->assertOk();

        $response = $this->api('GET', 'tickets/' . $ticket->id . '/timeline', $this->tokenOf($client))->assertOk();

        $response->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.type', 'status_change')
            ->assertJsonPath('data.0.metadata.from', 'open')
            ->assertJsonPath('data.0.metadata.to', 'in_progress')
            ->assertJsonPath('data.0.author.id', $agent->id)
            ->assertJsonPath('data.0.is_internal', false);
    }

    public function testEveryTransitionIsLoggedInOrderHappyPath(): void
    {
        $ticket = $this->ticket();
        $token = $this->tokenFor(UserRole::ADMIN);

        foreach (['in_progress', 'waiting_client', 'in_progress', 'resolved', 'closed'] as $status) {
            $this->api('POST', 'tickets/' . $ticket->id . '/status', $token, ['status' => $status])->assertOk();
        }

        $response = $this->api('GET', 'tickets/' . $ticket->id . '/timeline', $token)->assertOk();

        $this->assertSame(
            ['open>in_progress', 'in_progress>waiting_client', 'waiting_client>in_progress', 'in_progress>resolved', 'resolved>closed'],
            array_map(
                static fn (array $entry): string => $entry['metadata']['from'] . '>' . $entry['metadata']['to'],
                $response->json('data'),
            ),
        );
    }

    public function testRejectedTransitionLeavesNoEntrySadPath(): void
    {
        $ticket = $this->ticket(['status' => TicketStatus::CLOSED]);

        $this->api('POST', 'tickets/' . $ticket->id . '/status', $this->tokenFor(UserRole::ADMIN), ['status' => 'open'])
            ->assertUnprocessable();
        $this->api('POST', 'tickets/' . $ticket->id . '/status', $this->tokenFor(UserRole::ADMIN), ['status' => 'bogus'])
            ->assertUnprocessable();

        $this->assertSame(0, $this->tenant->run(static fn (): int => TicketTimeline::query()->count()));
    }

    public function testAssignmentReassignmentAndUnassignmentAreLoggedAsInternalHappyPath(): void
    {
        $ticket = $this->ticket();
        $admin = $this->userFor(UserRole::ADMIN);
        $first = $this->userFor(UserRole::AGENT);
        $second = $this->userFor(UserRole::AGENT);
        $token = $this->tokenOf($admin);

        $this->api('PUT', 'tickets/' . $ticket->id . '/assignee', $token, ['assignee_id' => $first->id])->assertOk();
        $this->api('PUT', 'tickets/' . $ticket->id . '/assignee', $token, ['assignee_id' => $first->id])->assertOk();
        $this->api('PUT', 'tickets/' . $ticket->id . '/assignee', $token, ['assignee_id' => $second->id])->assertOk();
        $this->api('PUT', 'tickets/' . $ticket->id . '/assignee', $token, ['assignee_id' => null])->assertOk();

        $entries = $this->api('GET', 'tickets/' . $ticket->id . '/timeline', $token)->assertOk()->json('data');

        // The repeated assignment to the same user changed nothing and therefore logged nothing.
        $this->assertCount(3, $entries);
        $this->assertSame(['assignment', 'assignment', 'assignment'], array_column($entries, 'type'));
        $this->assertSame([true, true, true], array_column($entries, 'is_internal'));
        $this->assertNull($entries[0]['metadata']['from']);
        $this->assertSame($first->id, $entries[0]['metadata']['to']['id']);
        $this->assertSame($first->name, $entries[0]['metadata']['to']['name']);
        $this->assertSame($first->id, $entries[1]['metadata']['from']['id']);
        $this->assertSame($second->id, $entries[1]['metadata']['to']['id']);
        $this->assertSame($second->id, $entries[2]['metadata']['from']['id']);
        $this->assertNull($entries[2]['metadata']['to']);
        $this->assertSame($admin->id, $entries[0]['author']['id']);
    }

    public function testAssignmentIsNeverVisibleToTheClientHappyPath(): void
    {
        $client = $this->client();
        $ticket = $this->clientTicket($client);
        $agent = $this->userFor(UserRole::AGENT);

        $this->api('PUT', 'tickets/' . $ticket->id . '/assignee', $this->tokenFor(UserRole::ADMIN), ['assignee_id' => $agent->id])->assertOk();

        $this->api('GET', 'tickets/' . $ticket->id . '/timeline', $this->tokenOf($client))
            ->assertOk()->assertJsonCount(0, 'data');
        $this->assertSame(['assignment'], $this->types($this->tokenFor(UserRole::AGENT), $ticket));
    }

    public function testTicketOpenedWithAnAssigneeLogsTheAssignmentHappyPath(): void
    {
        $admin = $this->userFor(UserRole::ADMIN);
        $agent = $this->userFor(UserRole::AGENT);
        $customer = $this->tenant->run(static fn (): Customer => Customer::factory()->create());
        $token = $this->tokenOf($admin);

        $id = $this->api('POST', 'tickets', $token, [
            'title' => 'Printer',
            'description' => 'Broken',
            'customer_id' => $customer->id,
            'assignee_id' => $agent->id,
        ])->assertCreated()->json('data.id');

        $entries = $this->api('GET', 'tickets/' . $id . '/timeline', $token)->assertOk();

        $entries->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.type', 'assignment')
            ->assertJsonPath('data.0.metadata.to.id', $agent->id);
    }

    public function testTicketOpenedWithoutAssigneeStartsWithAnEmptyTimelineHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $customer = $this->tenant->run(static fn (): Customer => Customer::factory()->create());

        $id = $this->api('POST', 'tickets', $token, [
            'title' => 'Printer',
            'description' => 'Broken',
            'customer_id' => $customer->id,
        ])->assertCreated()->json('data.id');

        $this->api('GET', 'tickets/' . $id . '/timeline', $token)->assertOk()->assertJsonCount(0, 'data');
    }

    public function testDepartmentChangeThatDropsTheAssigneeIsLoggedHappyPath(): void
    {
        $departmentA = $this->department();
        $departmentB = $this->department();
        $agent = $this->agentIn($departmentA);
        $ticket = $this->ticket(['department_id' => $departmentA->id, 'assignee_id' => $agent->id]);
        $token = $this->tokenFor(UserRole::ADMIN);

        $this->api('PUT', 'tickets/' . $ticket->id, $token, ['department_id' => $departmentB->id])->assertOk();

        $entries = $this->api('GET', 'tickets/' . $ticket->id . '/timeline', $token)->assertOk();

        $entries->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.type', 'assignment')
            ->assertJsonPath('data.0.metadata.from.id', $agent->id)
            ->assertJsonPath('data.0.metadata.to', null);
    }

    public function testFileUploadedToTheTicketIsLoggedAndVisibleToTheClientHappyPath(): void
    {
        $client = $this->client();
        $ticket = $this->clientTicket($client);
        $agentToken = $this->tokenFor(UserRole::ADMIN);

        $attachmentId = $this->api('POST', 'attachments', $agentToken, [
            'attachable_type' => 'ticket',
            'attachable_id' => $ticket->id,
            'file' => $this->pdf('manual.pdf'),
        ])->assertCreated()->json('data.id');

        $entries = $this->api('GET', 'tickets/' . $ticket->id . '/timeline', $this->tokenOf($client))->assertOk();

        $entries->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.type', 'attachment')
            ->assertJsonPath('data.0.is_internal', false)
            ->assertJsonPath('data.0.metadata.attachment_id', $attachmentId)
            ->assertJsonPath('data.0.metadata.original_name', 'manual.pdf')
            ->assertJsonPath('data.0.metadata.mime_type', 'application/pdf');
    }

    public function testUploadsToOtherModelsAreNotLoggedInAnyTimelineHappyPath(): void
    {
        $customer = $this->tenant->run(static fn (): Customer => Customer::factory()->create());

        $this->api('POST', 'attachments', $this->tokenFor(UserRole::ADMIN), [
            'attachable_type' => 'customer',
            'attachable_id' => $customer->id,
            'file' => $this->pdf(),
        ])->assertCreated();

        $this->assertSame(0, $this->tenant->run(static fn (): int => TicketTimeline::query()->count()));
    }

    public function testOsConversionHookWritesAnInternalEntryHappyPath(): void
    {
        $ticket = $this->ticket();
        $admin = $this->userFor(UserRole::ADMIN);

        $this->tenant->run(static function () use ($ticket, $admin): void {
            \App\Services\Domain\TicketTimelineService::recordOsConverted($ticket, $admin, ['service_order_code' => 'OS-0001']);
        });

        $this->api('GET', 'tickets/' . $ticket->id . '/timeline', $this->tokenOf($admin))
            ->assertOk()
            ->assertJsonPath('data.0.type', 'os_converted')
            ->assertJsonPath('data.0.is_internal', true)
            ->assertJsonPath('data.0.metadata.service_order_code', 'OS-0001');

        $client = $this->client();
        $clientTicket = $this->clientTicket($client);
        $this->tenant->run(static function () use ($clientTicket): void {
            \App\Services\Domain\TicketTimelineService::recordOsConverted($clientTicket, null, ['service_order_code' => 'OS-0002']);
        });
        $this->api('GET', 'tickets/' . $clientTicket->id . '/timeline', $this->tokenOf($client))->assertOk()->assertJsonCount(0, 'data');
    }

    // ---------------------------------------------------------------- files sent with replies

    public function testReplyWithFilesStoresThemOnTheEntryHappyPath(): void
    {
        $ticket = $this->ticket();
        $token = $this->tokenFor(UserRole::ADMIN);

        $response = $this->api('POST', 'tickets/' . $ticket->id . '/replies', $token, [
            'content' => 'See the attached.',
            'attachments' => [$this->pdf('a.pdf'), $this->pdf('b.pdf')],
        ])->assertCreated();

        $this->assertSame(['a.pdf', 'b.pdf'], $response->json('data.attachments.*.original_name'));

        $paths = $this->tenant->run(static fn (): array => Attachment::query()->pluck('path')->all());
        $this->assertCount(2, $paths);

        foreach ($paths as $path) {
            Storage::disk('attachments-test')->assertExists($path);
        }

        // Files sent with an entry belong to it: no extra "attachment" entry is logged.
        $this->assertSame(['public_reply'], $this->types($token, $ticket));
    }

    public function testClientSeesFilesOfPublicRepliesButNotOfInternalNotesHappyPath(): void
    {
        $client = $this->client();
        $ticket = $this->clientTicket($client);
        $agentToken = $this->tokenFor(UserRole::AGENT);
        $clientToken = $this->tokenOf($client);

        $public = $this->api('POST', 'tickets/' . $ticket->id . '/replies', $agentToken, [
            'content' => 'public', 'attachments' => [$this->pdf('public.pdf')],
        ])->assertCreated();
        $note = $this->api('POST', 'tickets/' . $ticket->id . '/notes', $agentToken, [
            'content' => 'note', 'attachments' => [$this->pdf('private.pdf')],
        ])->assertCreated();

        $publicEntry = $public->json('data.id');
        $noteEntry = $note->json('data.id');
        $publicFile = $public->json('data.attachments.0.id');
        $noteFile = $note->json('data.attachments.0.id');

        $this->api('GET', 'attachments?attachable_type=ticket_timeline&attachable_id=' . $publicEntry, $clientToken)
            ->assertOk()->assertJsonCount(1, 'data');
        $this->api('GET', 'attachments/' . $publicFile, $clientToken)->assertOk();

        $this->api('GET', 'attachments?attachable_type=ticket_timeline&attachable_id=' . $noteEntry, $clientToken)->assertForbidden();
        $this->api('GET', 'attachments/' . $noteFile, $clientToken)->assertForbidden();
        $this->api('GET', 'attachments/' . $noteFile . '/download', $clientToken)->assertForbidden();
        $this->api('GET', 'attachments/' . $noteFile . '/url', $clientToken)->assertForbidden();

        $this->api('GET', 'attachments/' . $noteFile, $agentToken)->assertOk();
    }

    public function testFilesCannotBeAddedToAnExistingTimelineEntrySadPath(): void
    {
        $ticket = $this->ticket();
        $entry = $this->entry($ticket, TimelineEntryType::PUBLIC_REPLY);

        $this->api('POST', 'attachments', $this->tokenFor(UserRole::ADMIN), [
            'attachable_type' => 'ticket_timeline',
            'attachable_id' => $entry->id,
            'file' => $this->pdf(),
        ])->assertForbidden();

        $this->assertSame(0, $this->tenant->run(static fn (): int => Attachment::query()->count()));
    }

    public function testFilesOfRejectedRepliesAreNotKeptSadPath(): void
    {
        $ticket = $this->ticket(['status' => TicketStatus::CLOSED]);

        $this->api('POST', 'tickets/' . $ticket->id . '/replies', $this->tokenFor(UserRole::ADMIN), [
            'content' => 'late',
            'attachments' => [$this->pdf()],
        ])->assertUnprocessable();

        $this->assertSame(0, $this->tenant->run(static fn (): int => Attachment::query()->count()));
        $this->assertSame([], Storage::disk('attachments-test')->allFiles());
    }

    public function testDeletingTheTicketRemovesTimelineEntriesAndTheirFilesHappyPath(): void
    {
        $ticket = $this->ticket();
        $token = $this->tokenFor(UserRole::ADMIN);

        $this->api('POST', 'tickets/' . $ticket->id . '/replies', $token, [
            'content' => 'with file', 'attachments' => [$this->pdf()],
        ])->assertCreated();
        $this->api('POST', 'tickets/' . $ticket->id . '/notes', $token, ['content' => 'note'])->assertCreated();

        $this->assertCount(1, Storage::disk('attachments-test')->allFiles());

        $this->api('DELETE', 'tickets/' . $ticket->id, $token)->assertOk();

        $this->assertSame([], Storage::disk('attachments-test')->allFiles());
        $this->assertSame(0, $this->tenant->run(static fn (): int => TicketTimeline::query()->count()));
        $this->assertSame(0, $this->tenant->run(static fn (): int => Attachment::query()->count()));
    }

    // ---------------------------------------------------------------- immutability

    /**
     * @return array<string, array{string, string}>
     */
    public static function mutatingVerbs(): array
    {
        return [
            'put entry' => ['PUT', 'timeline/%d'],
            'patch entry' => ['PATCH', 'timeline/%d'],
            'delete entry' => ['DELETE', 'timeline/%d'],
            'post entry' => ['POST', 'timeline/%d'],
            'post timeline' => ['POST', 'timeline'],
            'put timeline' => ['PUT', 'timeline'],
            'delete timeline' => ['DELETE', 'timeline'],
        ];
    }

    #[DataProvider('mutatingVerbs')]
    public function testNoRouteCanEditOrDeleteATimelineEntrySadPath(string $method, string $pattern): void
    {
        $ticket = $this->ticket();
        $entry = $this->entry($ticket, TimelineEntryType::PUBLIC_REPLY, ['content' => 'original']);

        $this->api($method, 'tickets/' . $ticket->id . '/' . sprintf($pattern, $entry->id), $this->tokenFor(UserRole::ADMIN), ['content' => 'changed'])
            ->assertStatus(405);

        $this->assertSame('original', $this->tenant->run(static fn (): string => TicketTimeline::query()->findOrFail($entry->id)->content));
    }

    public function testModelRefusesUpdatesAndDeletesSadPath(): void
    {
        $ticket = $this->ticket();
        $entry = $this->entry($ticket, TimelineEntryType::PUBLIC_REPLY, ['content' => 'original']);

        $this->tenant->run(function () use ($entry): void {
            $loaded = TicketTimeline::query()->findOrFail($entry->id);

            $this->assertThrowsImmutable(static function () use ($loaded): void {
                $loaded->content = 'changed';
                $loaded->save();
            });
            $this->assertThrowsImmutable(static fn () => $loaded->update(['content' => 'changed']));
            $this->assertThrowsImmutable(static fn () => $loaded->delete());
            $this->assertThrowsImmutable(static fn () => $loaded->forceFill(['content' => 'x'])->saveOrFail());
            $this->assertThrowsImmutable(static fn () => TicketTimeline::query()->update(['content' => 'changed']));
            $this->assertThrowsImmutable(static fn () => TicketTimeline::query()->where('id', $entry->id)->delete());
            $this->assertThrowsImmutable(static fn () => TicketTimeline::destroy($entry->id));
            $this->assertThrowsImmutable(static fn () => $loaded->ticket->timeline()->delete());

            $this->assertSame('original', TicketTimeline::query()->findOrFail($entry->id)->content);
            $this->assertSame(1, TicketTimeline::query()->count());
        });
    }

    public function testTableHasNoUpdatedAtAndEntriesGetCreatedAtHappyPath(): void
    {
        $ticket = $this->ticket();
        $entry = $this->entry($ticket, TimelineEntryType::PUBLIC_REPLY);

        $this->tenant->run(function () use ($entry): void {
            $this->assertFalse(\Illuminate\Support\Facades\Schema::hasColumn('ticket_timelines', 'updated_at'));
            $this->assertFalse(\Illuminate\Support\Facades\Schema::hasColumn('ticket_timelines', 'deleted_at'));
            $this->assertNotNull(TicketTimeline::query()->findOrFail($entry->id)->created_at);
        });
    }

    public function testTypeIsStoredAsVarcharAndCastToTheEnumHappyPath(): void
    {
        $ticket = $this->ticket();
        $entry = $this->entry($ticket, TimelineEntryType::INTERNAL_NOTE);

        $this->tenant->run(function () use ($entry): void {
            $raw = \Illuminate\Support\Facades\DB::table('ticket_timelines')->where('id', $entry->id)->first();

            $this->assertSame('internal_note', $raw->type);
            $this->assertTrue((bool) $raw->is_internal);
            $this->assertSame(TimelineEntryType::INTERNAL_NOTE, TicketTimeline::query()->findOrFail($entry->id)->type);
        });
    }

    public function testInternalFlagFollowsTheTypeHappyPath(): void
    {
        $internal = [
            TimelineEntryType::INTERNAL_NOTE,
            TimelineEntryType::ASSIGNMENT,
            TimelineEntryType::OS_CONVERTED,
            TimelineEntryType::OS_STARTED,
            TimelineEntryType::OS_COMPLETED,
            TimelineEntryType::OS_CANCELLED,
            TimelineEntryType::SERVICE_RECORD,
            TimelineEntryType::SLA_BREACH,
        ];

        foreach (TimelineEntryType::cases() as $type) {
            $this->assertSame(in_array($type, $internal, true), $type->isInternal(), $type->value);
        }
    }

    private function assertThrowsImmutable(callable $callback): void
    {
        try {
            $callback();
        } catch (\App\Exceptions\ImmutableRecordException) {
            $this->addToAssertionCount(1);

            return;
        }

        $this->fail('The immutable record was changed.');
    }

    // ---------------------------------------------------------------- public lookup

    public function testPublicLookupExposesOnlyPublicConversationHappyPath(): void
    {
        $client = $this->client();
        $ticket = $this->clientTicket($client);
        $this->seedMixedTimeline($ticket);
        $this->entry($ticket, TimelineEntryType::PUBLIC_REPLY, [
            'content' => 'Second public reply',
            'metadata' => ['author_kind' => 'requester'],
            'author_id' => $client->id,
        ]);

        $response = $this->api('POST', 'public/tickets/lookup', null, [
            'protocol' => $ticket->protocol,
            'token' => $ticket->getAttributeValue('public_token'),
        ])->assertOk();

        $timeline = $response->json('data.timeline');

        $this->assertSame(['public_reply', 'status_change', 'public_reply'], array_column($timeline, 'type'));
        $this->assertSame('PUBLIC-REPLY', $timeline[0]['content']);
        $this->assertSame('open', $timeline[1]['from']);
        $this->assertSame('in_progress', $timeline[1]['to']);
        $this->assertSame('requester', $timeline[2]['author_kind']);
        $this->assertArrayNotHasKey('author', $timeline[0]);
        $this->assertArrayNotHasKey('author_id', $timeline[0]);

        $body = (string) $response->getContent();
        $this->assertStringNotContainsString('SECRET', $body);
        $this->assertStringNotContainsString('photo.pdf', $body);
    }

    public function testPublicLookupByEmailAlsoHidesInternalEntriesHappyPath(): void
    {
        $client = $this->client();
        $ticket = $this->clientTicket($client);
        $this->entry($ticket, TimelineEntryType::INTERNAL_NOTE, ['content' => 'SECRET-NOTE']);

        $response = $this->api('POST', 'public/tickets/lookup', null, [
            'protocol' => $ticket->protocol,
            'email' => $client->email,
        ])->assertOk();

        $this->assertSame([], $response->json('data.timeline'));
        $this->assertStringNotContainsString('SECRET', (string) $response->getContent());
    }

    public function testPublicLookupWithWrongProofLeaksNothingSadPath(): void
    {
        $ticket = $this->ticket();
        $this->entry($ticket, TimelineEntryType::PUBLIC_REPLY, ['content' => 'PUBLIC-REPLY']);

        $response = $this->api('POST', 'public/tickets/lookup', null, [
            'protocol' => $ticket->protocol,
            'token' => 'wrong',
        ])->assertNotFound();

        $this->assertStringNotContainsString('PUBLIC-REPLY', (string) $response->getContent());
    }

    // ---------------------------------------------------------------- subscription and tenancy

    public function testExpiredTenantCannotWriteButCanReadSadPath(): void
    {
        $expired = $this->createTenant([
            'status' => TenantStatus::SUSPENDED,
            'paid_until' => now()->utc()->subDays(60),
            'trial_ends_at' => now()->utc()->subDays(90),
        ]);
        $token = $this->tokenFor(UserRole::ADMIN, $expired);
        $ticket = $this->ticket([], $expired);

        $this->api('POST', 'tickets/' . $ticket->id . '/replies', $token, ['content' => 'x'], $expired)->assertForbidden();
        $this->api('POST', 'tickets/' . $ticket->id . '/notes', $token, ['content' => 'x'], $expired)->assertForbidden();
        $this->api('POST', 'tickets/' . $ticket->id . '/service-records', $token, [
            'channel' => 'phone', 'minutes_spent' => 5, 'summary' => 'x',
        ], $expired)->assertForbidden();
        $this->api('GET', 'tickets/' . $ticket->id . '/timeline', $token, [], $expired)->assertOk();
        $this->api('GET', 'tickets/' . $ticket->id . '/service-records', $token, [], $expired)->assertOk();
    }

    public function testTimelinesAreIsolatedBetweenTenantsHappyPath(): void
    {
        $other = $this->createTenant();
        $mine = $this->ticket();
        $theirs = $this->ticket([], $other);
        $this->assertSame($mine->id, $theirs->id);

        $this->api('POST', 'tickets/' . $mine->id . '/replies', $this->tokenFor(UserRole::ADMIN), ['content' => 'MINE'])->assertCreated();
        $this->api('POST', 'tickets/' . $theirs->id . '/notes', $this->tokenFor(UserRole::ADMIN, $other), ['content' => 'THEIRS'], $other)->assertCreated();

        $mineResponse = $this->api('GET', 'tickets/' . $mine->id . '/timeline', $this->tokenFor(UserRole::ADMIN))->assertOk();
        $theirResponse = $this->api('GET', 'tickets/' . $theirs->id . '/timeline', $this->tokenFor(UserRole::ADMIN, $other), [], $other)->assertOk();

        $this->assertSame(['MINE'], $mineResponse->json('data.*.content'));
        $this->assertSame(['THEIRS'], $theirResponse->json('data.*.content'));
    }

    public function testTokenOfAnotherTenantCannotReachTheTimelineSadPath(): void
    {
        $other = $this->createTenant();
        $ticket = $this->ticket();
        $foreignToken = $this->tokenFor(UserRole::ADMIN, $other);

        $this->api('GET', 'tickets/' . $ticket->id . '/timeline', $foreignToken)->assertUnauthorized();
        $this->api('POST', 'tickets/' . $ticket->id . '/replies', $foreignToken, ['content' => 'x'])->assertUnauthorized();
    }

    public function testTicketOfAnotherTenantIsNotFoundSadPath(): void
    {
        $other = $this->createTenant();
        $this->ticket([], $other);
        $theirs = $this->ticket([], $other);

        $this->api('GET', 'tickets/' . $theirs->id . '/timeline', $this->tokenFor(UserRole::ADMIN))->assertNotFound();
    }
}
