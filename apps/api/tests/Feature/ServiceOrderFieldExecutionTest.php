<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ServiceOrderStatus;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\Attachment;
use App\Models\Customer;
use App\Models\ServiceOrder;
use App\Models\Tenant;
use App\Models\Ticket;
use App\Models\TicketTimeline;
use App\Models\User;
use App\Services\Domain\ServiceOrderExecutionService;
use App\Services\Domain\ServiceOrderPdfService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Concerns\InteractsWithTenantSchemas;
use Tests\Concerns\MakesTenantApiRequests;
use Tests\TestCase;

class ServiceOrderFieldExecutionTest extends TestCase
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

    // ---------------------------------------------------------------- helpers

    /**
     * @param array<string, mixed> $attributes
     */
    private function order(User $technician, array $attributes = [], ?Tenant $tenant = null): ServiceOrder
    {
        $tenant ??= $this->tenant;

        return $tenant->run(static function () use ($technician, $attributes): ServiceOrder {
            $customer = Customer::factory()->create([
                'name' => 'Acme Industries',
                'address_street' => 'Rua das Flores',
                'address_number' => '120',
                'address_city' => 'Curitiba',
                'address_state' => 'PR',
            ]);
            $ticket = Ticket::factory()->create([
                'customer_id' => $customer->id,
                'status' => TicketStatus::IN_PROGRESS,
            ]);

            return ServiceOrder::factory()->create(array_merge([
                'ticket_id' => $ticket->id,
                'protocol' => $ticket->protocol,
                'customer_id' => $customer->id,
                'technician_id' => $technician->id,
                'status' => ServiceOrderStatus::IN_PROGRESS,
                'title' => 'Printer maintenance',
                'description' => 'The printer jams constantly.',
                'address' => 'Rua das Flores, 120 - Curitiba/PR',
            ], $attributes));
        });
    }

    private function technician(): User
    {
        return $this->userFor(UserRole::TECHNICIAN);
    }

    private function fresh(ServiceOrder $order, ?Tenant $tenant = null): ServiceOrder
    {
        $tenant ??= $this->tenant;

        return $tenant->run(static fn (): ServiceOrder => ServiceOrder::query()->findOrFail($order->id));
    }

    /**
     * Raw column value; date attributes cannot be cast outside the tenant connection.
     */
    private function raw(ServiceOrder $order, string $column, ?Tenant $tenant = null): mixed
    {
        $tenant ??= $this->tenant;

        return $tenant->run(static fn (): mixed => ServiceOrder::query()->findOrFail($order->id)->getRawOriginal($column));
    }

    private function url(ServiceOrder $order, string $suffix = ''): string
    {
        return 'service-orders/' . $order->id . $suffix;
    }

    private function pngBase64(int $width = 200, int $height = 80): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 255, 255, 255));

        ob_start();
        imagepng($image);

        return base64_encode((string) ob_get_clean());
    }

    private function jpegBase64(): string
    {
        $image = imagecreatetruecolor(20, 20);

        ob_start();
        imagejpeg($image);

        return base64_encode((string) ob_get_clean());
    }

    /**
     * @return list<array{label: string, checked: bool, required?: bool, note?: string}>
     */
    private function checklist(bool $requiredChecked = true): array
    {
        return [
            ['label' => 'Power off the device', 'checked' => true, 'required' => true],
            ['label' => 'Replace the fuser', 'checked' => $requiredChecked, 'required' => true, 'note' => 'Part #44'],
            ['label' => 'Clean the rollers', 'checked' => false],
        ];
    }

    private function sign(ServiceOrder $order, string $token, ?string $encoded = null): TestResponse
    {
        return $this->api('PUT', $this->url($order, '/signature'), $token, [
            'signature' => $encoded ?? $this->pngBase64(),
            'signer_name' => 'Jane Client',
        ]);
    }

    private function photo(ServiceOrder $order, string $token, string $kind = 'before'): TestResponse
    {
        return $this->api('POST', $this->url($order, '/photos'), $token, [
            'kind' => $kind,
            'file' => UploadedFile::fake()->image($kind . '.jpg', 300, 200),
        ]);
    }

    /**
     * @return list<string>
     */
    private function timelineTypes(Ticket|int $ticket): array
    {
        $ticketId = $ticket instanceof Ticket ? $ticket->id : $ticket;

        return $this->tenant->run(static fn (): array => TicketTimeline::query()
            ->where('ticket_id', $ticketId)
            ->orderBy('id')
            ->pluck('type')
            ->map(static fn (mixed $type): string => $type instanceof \BackedEnum ? (string) $type->value : (string) $type)
            ->all());
    }

    /**
     * An order ready to be completed: report, checklist and signature saved through the API.
     */
    private function readyOrder(User $technician, string $token): ServiceOrder
    {
        $order = $this->order($technician);

        $this->api('PUT', $this->url($order, '/draft'), $token, [
            'technical_report' => 'Replaced the fuser unit and cleaned the paper path.',
            'checklist' => $this->checklist(),
        ])->assertOk();
        $this->photo($order, $token, 'before')->assertCreated();
        $this->photo($order, $token, 'after')->assertCreated();
        $this->sign($order, $token)->assertOk();

        return $order;
    }

    // ---------------------------------------------------------------- start / timeline

    public function testStartRecordsTheOsStartedTimelineEntryHappyPath(): void
    {
        $technician = $this->technician();
        $order = $this->order($technician, ['status' => ServiceOrderStatus::SCHEDULED]);

        $this->api('POST', $this->url($order, '/start'), $this->tokenOf($technician))->assertOk();

        $this->assertSame(['os_started'], array_values(array_diff($this->timelineTypes($order->ticket_id), ['status_change'])));

        $entry = $this->tenant->run(static fn (): TicketTimeline => TicketTimeline::query()
            ->where('ticket_id', $order->ticket_id)->where('type', 'os_started')->firstOrFail());

        $this->assertSame($order->code, $entry->metadata['code']);
        $this->assertSame($technician->id, $entry->author_id);
        $this->assertTrue($entry->type->isInternal());
    }

    // ---------------------------------------------------------------- draft

    public function testTechnicianSavesTheDraftHappyPath(): void
    {
        $technician = $this->technician();
        $order = $this->order($technician);

        $this->api('PUT', $this->url($order, '/draft'), $this->tokenOf($technician), [
            'technical_report' => '  Replaced the fuser.  ',
            'checklist' => $this->checklist(),
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'in_progress')
            ->assertJsonPath('data.technical_report', 'Replaced the fuser.')
            ->assertJsonPath('data.checklist.0.label', 'Power off the device')
            ->assertJsonPath('data.checklist.0.required', true)
            ->assertJsonPath('data.checklist.2.required', false)
            ->assertJsonPath('data.checklist.2.note', null);

        $saved = $this->fresh($order);

        $this->assertSame('Replaced the fuser.', $saved->technical_report);
        $this->assertCount(3, $saved->checklist);
        $this->assertSame(ServiceOrderStatus::IN_PROGRESS, $saved->status);
    }

    public function testDraftOnlyTouchesTheKeysThatWereSentHappyPath(): void
    {
        $technician = $this->technician();
        $token = $this->tokenOf($technician);
        $order = $this->order($technician, ['technical_report' => 'First report', 'checklist' => [
            ['id' => null, 'label' => 'Step', 'checked' => false, 'required' => false, 'note' => null],
        ]]);

        $this->api('PUT', $this->url($order, '/draft'), $token, ['technical_report' => 'Second report'])->assertOk();

        $saved = $this->fresh($order);

        $this->assertSame('Second report', $saved->technical_report);
        $this->assertSame('Step', $saved->checklist[0]['label']);

        $this->api('PUT', $this->url($order, '/draft'), $token, ['checklist' => null])->assertOk();

        $saved = $this->fresh($order);

        $this->assertSame('Second report', $saved->technical_report);
        $this->assertNull($saved->checklist);
    }

    public function testDraftCanBeOverwrittenManyTimesHappyPath(): void
    {
        $technician = $this->technician();
        $token = $this->tokenOf($technician);
        $order = $this->order($technician);

        foreach (['v1', 'v2', 'v3'] as $version) {
            $this->api('PUT', $this->url($order, '/draft'), $token, ['technical_report' => $version])->assertOk();
        }

        $this->assertSame('v3', $this->fresh($order)->technical_report);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidDrafts(): array
    {
        return [
            'report too long' => [['technical_report' => str_repeat('a', 20001)], 'technical_report'],
            'report not a string' => [['technical_report' => ['x']], 'technical_report'],
            'checklist not a list' => [['checklist' => 'done'], 'checklist'],
            'item without label' => [['checklist' => [['checked' => true]]], 'checklist.0.label'],
            'item with blank label' => [['checklist' => [['label' => '', 'checked' => true]]], 'checklist.0.label'],
            'item without checked flag' => [['checklist' => [['label' => 'A']]], 'checklist.0.checked'],
            'item with non boolean checked' => [['checklist' => [['label' => 'A', 'checked' => 'maybe']]], 'checklist.0.checked'],
            'item with non boolean required' => [['checklist' => [['label' => 'A', 'checked' => true, 'required' => 'x']]], 'checklist.0.required'],
            'label too long' => [['checklist' => [['label' => str_repeat('a', 256), 'checked' => true]]], 'checklist.0.label'],
            'note too long' => [['checklist' => [['label' => 'A', 'checked' => true, 'note' => str_repeat('a', 1001)]]], 'checklist.0.note'],
            'unknown item key' => [['checklist' => [['label' => 'A', 'checked' => true, 'hack' => 1]]], 'checklist.0'],
            'item not an object' => [['checklist' => ['text']], 'checklist.0'],
        ];
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('invalidDrafts')]
    public function testInvalidDraftsAreRejectedSadPath(array $payload, string $errorKey): void
    {
        $technician = $this->technician();
        $order = $this->order($technician);

        $this->api('PUT', $this->url($order, '/draft'), $this->tokenOf($technician), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$errorKey]);
    }

    public function testChecklistWithTooManyItemsIsRejectedSadPath(): void
    {
        $technician = $this->technician();
        $order = $this->order($technician);
        $items = array_fill(0, 51, ['label' => 'Step', 'checked' => false]);

        $this->api('PUT', $this->url($order, '/draft'), $this->tokenOf($technician), ['checklist' => $items])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['checklist']);
    }

    /**
     * @return array<string, array{ServiceOrderStatus, int}>
     */
    public static function notExecutableStatuses(): array
    {
        return [
            'pending' => [ServiceOrderStatus::PENDING, 422],
            'scheduled' => [ServiceOrderStatus::SCHEDULED, 422],
            'cancelled' => [ServiceOrderStatus::CANCELLED, 422],
            'completed' => [ServiceOrderStatus::COMPLETED, 409],
        ];
    }

    #[DataProvider('notExecutableStatuses')]
    public function testDraftRequiresTheOrderToBeInProgressSadPath(ServiceOrderStatus $status, int $expected): void
    {
        $technician = $this->technician();
        $order = $this->order($technician, ['status' => $status]);

        $this->api('PUT', $this->url($order, '/draft'), $this->tokenOf($technician), ['technical_report' => 'x'])
            ->assertStatus($expected);

        $this->assertNull($this->fresh($order)->technical_report);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function executionWrites(): array
    {
        return [
            'draft' => ['PUT', '/draft'],
            'photo' => ['POST', '/photos'],
            'signature' => ['PUT', '/signature'],
            'complete' => ['POST', '/complete'],
        ];
    }

    #[DataProvider('executionWrites')]
    public function testAnotherTechnicianCannotExecuteTheOrderSadPath(string $method, string $suffix): void
    {
        $owner = $this->technician();
        $order = $this->order($owner);

        $this->api($method, $this->url($order, $suffix), $this->tokenOf($this->technician()), [])->assertForbidden();
    }

    #[DataProvider('executionWrites')]
    public function testNonTechnicianRolesCannotExecuteSadPath(string $method, string $suffix): void
    {
        $order = $this->order($this->technician());

        foreach ([UserRole::ADMIN, UserRole::AGENT, UserRole::CLIENT] as $role) {
            $this->api($method, $this->url($order, $suffix), $this->tokenFor($role), [])->assertForbidden();
        }
    }

    #[DataProvider('executionWrites')]
    public function testUnassignedOrdersCannotBeExecutedSadPath(string $method, string $suffix): void
    {
        $order = $this->order($this->technician(), ['technician_id' => null]);

        $this->api($method, $this->url($order, $suffix), $this->tokenFor(UserRole::TECHNICIAN), [])->assertForbidden();
    }

    // ---------------------------------------------------------------- photos

    public function testTechnicianUploadsBeforeAndAfterPhotosHappyPath(): void
    {
        $technician = $this->technician();
        $token = $this->tokenOf($technician);
        $order = $this->order($technician);

        $this->photo($order, $token, 'before')
            ->assertCreated()
            ->assertJsonPath('data.kind', 'before')
            ->assertJsonPath('data.attachable_type', 'service_order')
            ->assertJsonPath('data.attachable_id', $order->id)
            ->assertJsonPath('data.uploaded_by.id', $technician->id);
        $this->photo($order, $token, 'after')->assertCreated()->assertJsonPath('data.kind', 'after');

        $stored = $this->tenant->run(static fn () => Attachment::query()->orderBy('id')->get());

        $this->assertCount(2, $stored);
        $this->assertSame(['before', 'after'], $stored->pluck('kind')->all());

        foreach ($stored as $photo) {
            $this->assertTrue(Storage::disk('attachments-test')->exists($photo->path));
            $this->assertStringStartsWith('tenants/' . $this->tenant->getTenantKey() . '/attachments/', $photo->path);
        }
    }

    public function testPhotosAreListedWithTheirKindHappyPath(): void
    {
        $technician = $this->technician();
        $token = $this->tokenOf($technician);
        $order = $this->order($technician);

        $this->photo($order, $token, 'before')->assertCreated();
        $this->photo($order, $token, 'after')->assertCreated();
        $this->tenant->run(static fn () => $order->attachments()->create([
            'disk' => 'attachments-test',
            'path' => 'x/plain.pdf',
            'original_name' => 'plain.pdf',
            'mime_type' => 'application/pdf',
            'size' => 10,
        ]));

        $this->api('GET', $this->url($order, '/photos'), $token)
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.kind', 'before')
            ->assertJsonPath('data.1.kind', 'after');

        $this->api('GET', $this->url($order, '/photos'), $this->tokenFor(UserRole::ADMIN))->assertOk()->assertJsonCount(2, 'data');
    }

    public function testAnotherTechnicianCannotListThePhotosSadPath(): void
    {
        $technician = $this->technician();
        $order = $this->order($technician);

        $this->api('GET', $this->url($order, '/photos'), $this->tokenOf($this->technician()))->assertForbidden();
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidPhotoPayloads(): array
    {
        return [
            'missing kind' => [['file' => 'image'], 'kind'],
            'invalid kind' => [['kind' => 'during', 'file' => 'image'], 'kind'],
            'missing file' => [['kind' => 'before'], 'file'],
            'pdf instead of image' => [['kind' => 'before', 'file' => 'pdf'], 'file'],
            'gif is not accepted' => [['kind' => 'after', 'file' => 'gif'], 'file'],
            'not a file' => [['kind' => 'before', 'file' => 'text'], 'file'],
        ];
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('invalidPhotoPayloads')]
    public function testInvalidPhotoUploadsAreRejectedSadPath(array $payload, string $errorKey): void
    {
        $technician = $this->technician();
        $order = $this->order($technician);

        if (($payload['file'] ?? null) === 'image') {
            $payload['file'] = UploadedFile::fake()->image('a.jpg');
        }

        if (($payload['file'] ?? null) === 'pdf') {
            $payload['file'] = UploadedFile::fake()->create('a.pdf', 20, 'application/pdf');
        }

        if (($payload['file'] ?? null) === 'gif') {
            $payload['file'] = UploadedFile::fake()->create('a.gif', 20, 'image/gif');
        }

        $this->api('POST', $this->url($order, '/photos'), $this->tokenOf($technician), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$errorKey]);

        $this->assertSame(0, $this->tenant->run(static fn (): int => Attachment::query()->count()));
    }

    public function testPhotoLimitPerKindIsEnforcedSadPath(): void
    {
        config(['attachments.service_order.max_photos_per_kind' => 2]);

        $technician = $this->technician();
        $token = $this->tokenOf($technician);
        $order = $this->order($technician);

        $this->photo($order, $token, 'before')->assertCreated();
        $this->photo($order, $token, 'before')->assertCreated();
        $this->photo($order, $token, 'before')->assertUnprocessable()->assertJsonValidationErrors(['file']);
        $this->photo($order, $token, 'after')->assertCreated();

        $this->assertSame(3, $this->tenant->run(static fn (): int => Attachment::query()->count()));
    }

    #[DataProvider('notExecutableStatuses')]
    public function testPhotosRequireTheOrderToBeInProgressSadPath(ServiceOrderStatus $status, int $expected): void
    {
        $technician = $this->technician();
        $order = $this->order($technician, ['status' => $status]);

        $this->photo($order, $this->tokenOf($technician))->assertStatus($expected);

        $this->assertSame(0, $this->tenant->run(static fn (): int => Attachment::query()->count()));
    }

    public function testTechnicianDeletesAPhotoHappyPath(): void
    {
        $technician = $this->technician();
        $token = $this->tokenOf($technician);
        $order = $this->order($technician);

        $id = (int) $this->photo($order, $token)->assertCreated()->json('data.id');
        $path = $this->tenant->run(static fn (): string => Attachment::query()->findOrFail($id)->path);

        $this->api('DELETE', $this->url($order, '/photos/' . $id), $token)->assertOk();

        $this->assertSame(0, $this->tenant->run(static fn (): int => Attachment::query()->count()));
        $this->assertFalse(Storage::disk('attachments-test')->exists($path));
    }

    public function testPhotoOfAnotherOrderCannotBeDeletedSadPath(): void
    {
        $technician = $this->technician();
        $token = $this->tokenOf($technician);
        $order = $this->order($technician);
        $other = $this->order($technician);

        $id = (int) $this->photo($other, $token)->assertCreated()->json('data.id');

        $this->api('DELETE', $this->url($order, '/photos/' . $id), $token)->assertNotFound();

        $this->assertSame(1, $this->tenant->run(static fn (): int => Attachment::query()->count()));
    }

    public function testNonPhotoAttachmentCannotBeDeletedThroughThePhotoRouteSadPath(): void
    {
        $technician = $this->technician();
        $order = $this->order($technician);
        $attachment = $this->tenant->run(static fn (): Attachment => $order->attachments()->create([
            'disk' => 'attachments-test',
            'path' => 'x/plain.pdf',
            'original_name' => 'plain.pdf',
            'mime_type' => 'application/pdf',
            'size' => 10,
        ]));

        $this->api('DELETE', $this->url($order, '/photos/' . $attachment->id), $this->tokenOf($technician))->assertNotFound();
    }

    public function testAnotherTechnicianCannotDeleteAPhotoSadPath(): void
    {
        $technician = $this->technician();
        $order = $this->order($technician);
        $id = (int) $this->photo($order, $this->tokenOf($technician))->assertCreated()->json('data.id');

        $this->api('DELETE', $this->url($order, '/photos/' . $id), $this->tokenOf($this->technician()))->assertForbidden();
    }

    public function testPhotosCannotBeDeletedAfterCompletionSadPath(): void
    {
        $technician = $this->technician();
        $token = $this->tokenOf($technician);
        $order = $this->readyOrder($technician, $token);
        $id = $this->tenant->run(static fn (): int => Attachment::query()->firstOrFail()->id);

        $this->api('POST', $this->url($order, '/complete'), $token)->assertOk();
        $this->api('DELETE', $this->url($order, '/photos/' . $id), $token)->assertStatus(409);
    }

    // ---------------------------------------------------------------- signature

    public function testSignatureIsStoredAsPngInTheTenantDirectoryHappyPath(): void
    {
        $technician = $this->technician();
        $order = $this->order($technician);

        $this->sign($order, $this->tokenOf($technician))
            ->assertOk()
            ->assertJsonPath('data.has_signature', true)
            ->assertJsonPath('data.client_signer_name', 'Jane Client');

        $saved = $this->fresh($order);

        $this->assertStringStartsWith('tenants/' . $this->tenant->getTenantKey() . '/attachments/service-orders/' . $order->code . '/signature-', $saved->client_signature_path);
        $this->assertStringEndsWith('.png', $saved->client_signature_path);
        $this->assertSame('Jane Client', $saved->client_signer_name);
        $this->assertNotNull($this->raw($order, 'client_signed_at'));
        $this->assertStringStartsWith("\x89PNG", Storage::disk('attachments-test')->get($saved->client_signature_path));
    }

    public function testSignatureAcceptsADataUriHappyPath(): void
    {
        $technician = $this->technician();
        $order = $this->order($technician);

        $this->sign($order, $this->tokenOf($technician), 'data:image/png;base64,' . $this->pngBase64())->assertOk();

        $this->assertNotNull($this->fresh($order)->client_signature_path);
    }

    public function testANewSignatureReplacesThePreviousOneHappyPath(): void
    {
        $technician = $this->technician();
        $token = $this->tokenOf($technician);
        $order = $this->order($technician);

        $this->sign($order, $token)->assertOk();
        $first = $this->fresh($order)->client_signature_path;

        $this->sign($order, $token, $this->pngBase64(300, 100))->assertOk();
        $second = $this->fresh($order)->client_signature_path;

        $this->assertNotSame($first, $second);
        $this->assertFalse(Storage::disk('attachments-test')->exists($first));
        $this->assertTrue(Storage::disk('attachments-test')->exists($second));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidSignatures(): array
    {
        return [
            'empty' => [''],
            'not base64' => ['%%%not-base64%%%'],
            'base64 of text' => ['aGVsbG8gd29ybGQ='],
            'jpeg instead of png' => ['jpeg'],
            'png header only' => ['png-header'],
        ];
    }

    #[DataProvider('invalidSignatures')]
    public function testInvalidSignaturesAreRejectedSadPath(string $encoded): void
    {
        $technician = $this->technician();
        $order = $this->order($technician);

        if ($encoded === 'jpeg') {
            $encoded = $this->jpegBase64();
        }

        if ($encoded === 'png-header') {
            $encoded = base64_encode("\x89PNG\r\n\x1a\n" . 'garbage');
        }

        $this->sign($order, $this->tokenOf($technician), $encoded)->assertUnprocessable();

        $this->assertNull($this->fresh($order)->client_signature_path);
    }

    public function testOversizedSignatureIsRejectedSadPath(): void
    {
        config(['attachments.service_order.signature_max_kb' => 1]);

        $technician = $this->technician();
        $order = $this->order($technician);
        $noisy = imagecreatetruecolor(300, 300);

        for ($x = 0; $x < 300; $x++) {
            for ($y = 0; $y < 300; $y++) {
                imagesetpixel($noisy, $x, $y, random_int(0, 0xFFFFFF));
            }
        }

        ob_start();
        imagepng($noisy);

        $this->sign($order, $this->tokenOf($technician), base64_encode((string) ob_get_clean()))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['signature']);
    }

    public function testSignatureWithoutSignerNameIsRejectedSadPath(): void
    {
        $technician = $this->technician();
        $order = $this->order($technician);

        $this->api('PUT', $this->url($order, '/signature'), $this->tokenOf($technician), ['signature' => $this->pngBase64()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['signer_name']);

        $this->api('PUT', $this->url($order, '/signature'), $this->tokenOf($technician), ['signer_name' => 'Jane'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['signature']);

        $this->api('PUT', $this->url($order, '/signature'), $this->tokenOf($technician), [
            'signature' => $this->pngBase64(),
            'signer_name' => str_repeat('a', 151),
        ])->assertUnprocessable()->assertJsonValidationErrors(['signer_name']);
    }

    #[DataProvider('notExecutableStatuses')]
    public function testSignatureRequiresTheOrderToBeInProgressSadPath(ServiceOrderStatus $status, int $expected): void
    {
        $technician = $this->technician();
        $order = $this->order($technician, ['status' => $status]);

        $this->sign($order, $this->tokenOf($technician))->assertStatus($expected);

        $this->assertNull($this->fresh($order)->client_signature_path);
    }

    // ---------------------------------------------------------------- completion rules

    public function testCompletingWithoutSignatureReturns422SadPath(): void
    {
        $technician = $this->technician();
        $token = $this->tokenOf($technician);
        $order = $this->order($technician, ['technical_report' => 'Done.']);

        $this->api('POST', $this->url($order, '/complete'), $token)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['signature'])
            ->assertJsonMissingValidationErrors(['technical_report']);

        $saved = $this->fresh($order);

        $this->assertSame(ServiceOrderStatus::IN_PROGRESS, $saved->status);
        $this->assertNull($this->raw($order, 'completed_at'));
        $this->assertNull($saved->report_pdf_path);
        $this->assertSame([], Storage::disk('attachments-test')->allFiles());
    }

    public function testCompletingWithoutTechnicalReportReturns422SadPath(): void
    {
        $technician = $this->technician();
        $token = $this->tokenOf($technician);
        $order = $this->order($technician);

        $this->sign($order, $token)->assertOk();

        $this->api('POST', $this->url($order, '/complete'), $token)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['technical_report']);

        $this->api('POST', $this->url($order, '/complete'), $token, ['technical_report' => '   '])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['technical_report']);
    }

    public function testCompletingWithUncheckedRequiredItemsReturns422SadPath(): void
    {
        $technician = $this->technician();
        $token = $this->tokenOf($technician);
        $order = $this->order($technician);

        $this->sign($order, $token)->assertOk();

        $this->api('POST', $this->url($order, '/complete'), $token, [
            'technical_report' => 'Done.',
            'checklist' => $this->checklist(requiredChecked: false),
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['checklist']);

        $saved = $this->fresh($order);

        $this->assertSame(ServiceOrderStatus::IN_PROGRESS, $saved->status);
        $this->assertNull($saved->technical_report, 'A failed completion must not persist the payload.');
    }

    public function testEveryMissingRequirementIsReportedTogetherSadPath(): void
    {
        $technician = $this->technician();
        $order = $this->order($technician, ['checklist' => $this->checklist(requiredChecked: false)]);

        $this->api('POST', $this->url($order, '/complete'), $this->tokenOf($technician))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['technical_report', 'signature', 'checklist']);
    }

    public function testChecklistWithoutRequiredItemsDoesNotBlockCompletionHappyPath(): void
    {
        $technician = $this->technician();
        $token = $this->tokenOf($technician);
        $order = $this->order($technician);

        $this->sign($order, $token)->assertOk();

        $this->api('POST', $this->url($order, '/complete'), $token, [
            'technical_report' => 'Done.',
            'checklist' => [['label' => 'Optional step', 'checked' => false]],
        ])->assertOk();
    }

    public function testCompletingAlreadyCompletedOrderReturns409SadPath(): void
    {
        $technician = $this->technician();
        $token = $this->tokenOf($technician);
        $order = $this->readyOrder($technician, $token);

        $this->api('POST', $this->url($order, '/complete'), $token)->assertOk();

        $completedAt = $this->raw($order, 'completed_at');

        $this->api('POST', $this->url($order, '/complete'), $token)
            ->assertStatus(409)
            ->assertJsonPath('message', 'The service order is already completed.');

        $this->assertSame($completedAt, $this->raw($order, 'completed_at'));
        $this->assertCount(1, array_filter($this->timelineTypes($order->ticket_id), static fn (string $type): bool => $type === 'os_completed'));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function writesOnCompletedOrders(): array
    {
        return [
            'start' => ['POST', '/start'],
            'draft' => ['PUT', '/draft'],
            'photo' => ['POST', '/photos'],
            'signature' => ['PUT', '/signature'],
            'complete' => ['POST', '/complete'],
        ];
    }

    #[DataProvider('writesOnCompletedOrders')]
    public function testCompletedOrdersAreFinalAndAnswer409SadPath(string $method, string $suffix): void
    {
        $technician = $this->technician();
        $token = $this->tokenOf($technician);
        $order = $this->order($technician, ['status' => ServiceOrderStatus::COMPLETED, 'completed_at' => now()->utc()]);

        $payload = [
            '/draft' => ['technical_report' => 'x'],
            '/photos' => ['kind' => 'before', 'file' => UploadedFile::fake()->image('a.jpg')],
            '/signature' => ['signature' => $this->pngBase64(), 'signer_name' => 'Jane'],
        ][$suffix] ?? [];

        $this->api($method, $this->url($order, $suffix), $token, $payload)->assertStatus(409);
    }

    public function testCompletionWithAnotherStatusIsStillValidationErrorSadPath(): void
    {
        $technician = $this->technician();
        $token = $this->tokenOf($technician);

        foreach ([ServiceOrderStatus::PENDING, ServiceOrderStatus::SCHEDULED, ServiceOrderStatus::CANCELLED] as $status) {
            $order = $this->order($technician, ['status' => $status]);

            $this->api('POST', $this->url($order, '/complete'), $token)
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['status']);
        }
    }

    // ---------------------------------------------------------------- completion + PDF

    public function testFullFieldFlowGeneratesAndLinksThePdfHappyPath(): void
    {
        $technician = $this->technician();
        $token = $this->tokenOf($technician);
        $order = $this->order($technician, ['status' => ServiceOrderStatus::SCHEDULED]);
        $ticketId = $order->ticket_id;

        $this->api('POST', $this->url($order, '/start'), $token)->assertOk();
        $this->api('PUT', $this->url($order, '/draft'), $token, [
            'technical_report' => 'Replaced the fuser unit.',
            'checklist' => $this->checklist(),
        ])->assertOk();
        $this->photo($order, $token, 'before')->assertCreated();
        $this->photo($order, $token, 'after')->assertCreated();
        $this->sign($order, $token)->assertOk();

        $this->api('POST', $this->url($order, '/complete'), $token)
            ->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.report_available', true)
            ->assertJsonPath('data.has_signature', true)
            ->assertJsonPath('data.ticket.status', 'resolved');

        $saved = $this->fresh($order);
        $expectedPath = 'tenants/' . $this->tenant->getTenantKey() . '/attachments/service-orders/' . $order->code . '/' . $order->code . '.pdf';

        $this->assertSame($expectedPath, $saved->report_pdf_path);
        $this->assertNotNull($this->raw($order, 'report_pdf_generated_at'));
        $this->assertNotNull($this->raw($order, 'completed_at'));
        $this->assertTrue(Storage::disk('attachments-test')->exists($expectedPath));
        $this->assertStringStartsWith('%PDF', Storage::disk('attachments-test')->get($expectedPath));

        $types = $this->timelineTypes($ticketId);

        $this->assertContains('os_started', $types);
        $this->assertContains('os_completed', $types);
        $this->assertSame(TicketStatus::RESOLVED, $this->tenant->run(static fn (): TicketStatus => Ticket::query()->findOrFail($ticketId)->status));
    }

    public function testCompletionAcceptsReportAndChecklistInThePayloadHappyPath(): void
    {
        $technician = $this->technician();
        $token = $this->tokenOf($technician);
        $order = $this->order($technician);

        $this->sign($order, $token)->assertOk();

        $this->api('POST', $this->url($order, '/complete'), $token, [
            'technical_report' => 'Sent with the completion.',
            'checklist' => $this->checklist(),
        ])->assertOk()->assertJsonPath('data.technical_report', 'Sent with the completion.');

        $this->assertCount(3, $this->fresh($order)->checklist);
    }

    public function testPdfTemplateCarriesEveryRequiredFieldHappyPath(): void
    {
        $technician = $this->technician();
        $token = $this->tokenOf($technician);
        $order = $this->readyOrder($technician, $token);

        $this->api('POST', $this->url($order, '/complete'), $token)->assertOk();

        $html = $this->tenant->run(function () use ($order): string {
            $saved = ServiceOrder::query()->findOrFail($order->id)->load(['ticket', 'customer', 'technician']);

            return view('pdf.service-order', ServiceOrderPdfService::viewData($saved))->render();
        });

        $saved = $this->fresh($order);

        $this->assertStringContainsString($saved->protocol, $html);
        $this->assertStringContainsString($saved->code, $html);
        $this->assertStringContainsString('Acme Industries', $html);
        $this->assertStringContainsString('Rua das Flores, 120 - Curitiba/PR', $html);
        $this->assertStringContainsString('Printer maintenance', $html);
        $this->assertStringContainsString('The printer jams constantly.', $html);
        $this->assertStringContainsString($technician->name, $html);
        $this->assertStringContainsString('Power off the device', $html);
        $this->assertStringContainsString('Replace the fuser', $html);
        $this->assertStringContainsString('Part #44', $html);
        $this->assertStringContainsString('Replaced the fuser unit and cleaned the paper path.', $html);
        $this->assertStringContainsString('Jane Client', $html);
        $this->assertStringContainsString('data:image/png;base64,', $html, 'signature image');
        $this->assertSame(2, substr_count($html, 'data:image/jpeg;base64,'), 'before and after photos');
        $this->assertStringContainsString('Photos before the service', $html);
        $this->assertStringContainsString('Photos after the service', $html);
    }

    public function testPdfTemplateEscapesUserContentSadPath(): void
    {
        $technician = $this->technician();
        $order = $this->order($technician, [
            'technical_report' => '<script>alert(1)</script>',
            'description' => '<b>bold</b>',
        ]);

        $html = $this->tenant->run(static function () use ($order): string {
            $saved = ServiceOrder::query()->findOrFail($order->id)->load(['ticket', 'customer', 'technician']);

            return view('pdf.service-order', ServiceOrderPdfService::viewData($saved))->render();
        });

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('<b>bold</b>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }

    public function testPdfIsReproducibleFromTheOrderDataHappyPath(): void
    {
        $technician = $this->technician();
        $token = $this->tokenOf($technician);
        $order = $this->readyOrder($technician, $token);

        $this->api('POST', $this->url($order, '/complete'), $token)->assertOk();

        $first = $this->tenant->run(fn (): array => ServiceOrderPdfService::viewData(ServiceOrder::query()->findOrFail($order->id)->load(['ticket', 'customer', 'technician'])));
        $second = $this->tenant->run(fn (): array => ServiceOrderPdfService::viewData(ServiceOrder::query()->findOrFail($order->id)->load(['ticket', 'customer', 'technician'])));

        $this->assertSame($first['dates'], $second['dates']);
        $this->assertSame($first['signature'], $second['signature']);
        $this->assertSame($first['beforePhotos'], $second['beforePhotos']);
        $this->assertSame($first['checklist'], $second['checklist']);

        $bytes = $this->tenant->run(static fn (): string => ServiceOrderPdfService::render(ServiceOrder::query()->findOrFail($order->id)));

        $this->assertStringStartsWith('%PDF', $bytes);
    }

    public function testFailureAfterThePdfWasWrittenLeavesNothingBehindSadPath(): void
    {
        $technician = $this->technician();
        $token = $this->tokenOf($technician);
        $order = $this->readyOrder($technician, $token);
        $filesBefore = Storage::disk('attachments-test')->allFiles();

        $this->tenant->run(function () use ($order, $technician): void {
            TicketTimeline::creating(static function (): void {
                throw new RuntimeException('Forced failure.');
            });

            try {
                \App\Services\Domain\ServiceOrderService::complete(ServiceOrder::query()->findOrFail($order->id), $technician);
                $this->fail('Completion should have failed.');
            } catch (RuntimeException) {
                // Expected.
            } finally {
                TicketTimeline::flushEventListeners();
                TicketTimeline::clearBootedModels();
            }
        });

        $saved = $this->fresh($order);

        $this->assertSame(ServiceOrderStatus::IN_PROGRESS, $saved->status);
        $this->assertNull($saved->report_pdf_path);
        $this->assertNull($this->raw($order, 'completed_at'));
        $this->assertEqualsCanonicalizing($filesBefore, Storage::disk('attachments-test')->allFiles());
    }

    // ---------------------------------------------------------------- pdf download

    public function testOwnerTechnicianAndAdminDownloadThePdfHappyPath(): void
    {
        $technician = $this->technician();
        $token = $this->tokenOf($technician);
        $order = $this->readyOrder($technician, $token);

        $this->api('POST', $this->url($order, '/complete'), $token)->assertOk();

        foreach ([$token, $this->tokenFor(UserRole::ADMIN)] as $viewer) {
            $response = $this->api('GET', $this->url($order, '/pdf'), $viewer)->assertOk();

            $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
            $this->assertStringContainsString($order->code . '.pdf', (string) $response->headers->get('Content-Disposition'));
            $this->assertStringStartsWith('%PDF', $response->streamedContent());
        }
    }

    public function testClientDownloadsThePdfOfHisOwnOrderHappyPath(): void
    {
        $technician = $this->technician();
        $token = $this->tokenOf($technician);
        $client = $this->userFor(UserRole::CLIENT);
        $order = $this->readyOrder($technician, $token);

        $this->tenant->run(static function () use ($order, $client): void {
            ServiceOrder::query()->whereKey($order->id)->update(['requester_id' => $client->id]);
        });

        $this->api('POST', $this->url($order, '/complete'), $token)->assertOk();

        $this->api('GET', $this->url($order, '/pdf'), $this->tokenOf($client))->assertOk();
        $this->api('GET', $this->url($order, '/pdf'), $this->tokenFor(UserRole::CLIENT))->assertForbidden();
    }

    public function testAnotherTechnicianCannotDownloadThePdfSadPath(): void
    {
        $technician = $this->technician();
        $token = $this->tokenOf($technician);
        $order = $this->readyOrder($technician, $token);

        $this->api('POST', $this->url($order, '/complete'), $token)->assertOk();

        $this->api('GET', $this->url($order, '/pdf'), $this->tokenOf($this->technician()))->assertForbidden();
    }

    public function testPdfOfAnOrderThatIsNotCompletedReturns404SadPath(): void
    {
        $technician = $this->technician();
        $order = $this->order($technician);

        $this->api('GET', $this->url($order, '/pdf'), $this->tokenOf($technician))
            ->assertNotFound()
            ->assertJsonPath('message', 'The service order report is not available yet.');
    }

    public function testMissingPdfFileIsRegeneratedOnDownloadHappyPath(): void
    {
        $technician = $this->technician();
        $token = $this->tokenOf($technician);
        $order = $this->readyOrder($technician, $token);

        $this->api('POST', $this->url($order, '/complete'), $token)->assertOk();

        $path = $this->fresh($order)->report_pdf_path;

        Storage::disk('attachments-test')->delete($path);
        $this->assertFalse(Storage::disk('attachments-test')->exists($path));

        $response = $this->api('GET', $this->url($order, '/pdf'), $token)->assertOk();

        $this->assertStringStartsWith('%PDF', $response->streamedContent());
        $this->assertTrue(Storage::disk('attachments-test')->exists($path));
    }

    public function testPdfOfAMissingOrderReturns404SadPath(): void
    {
        $this->api('GET', 'service-orders/999999/pdf', $this->tokenFor(UserRole::ADMIN))->assertNotFound();
    }

    // ---------------------------------------------------------------- auth, subscription, tenancy

    /**
     * @return array<string, array{string, string}>
     */
    public static function newRoutes(): array
    {
        return [
            'draft' => ['PUT', 'service-orders/1/draft'],
            'photos index' => ['GET', 'service-orders/1/photos'],
            'photos store' => ['POST', 'service-orders/1/photos'],
            'photos destroy' => ['DELETE', 'service-orders/1/photos/1'],
            'signature' => ['PUT', 'service-orders/1/signature'],
            'pdf' => ['GET', 'service-orders/1/pdf'],
        ];
    }

    #[DataProvider('newRoutes')]
    public function testEveryNewRouteRequiresAuthenticationSadPath(string $method, string $uri): void
    {
        $this->api($method, $uri, null)->assertUnauthorized();
    }

    #[DataProvider('newRoutes')]
    public function testMissingOrdersReturn404SadPath(string $method, string $uri): void
    {
        $uri = str_replace('service-orders/1', 'service-orders/999999', $uri);

        $this->api($method, $uri, $this->tokenFor(UserRole::TECHNICIAN), [])->assertNotFound();
    }

    public function testExpiredSubscriptionBlocksFieldWritesButKeepsReadsHappyPath(): void
    {
        $expired = $this->createTenant(['paid_until' => now()->utc()->subDays(10)]);
        config(['attachments.disk' => 'attachments-test']);
        $technician = $this->userFor(UserRole::TECHNICIAN, $expired);
        $token = $this->tokenOf($technician, $expired);
        $order = $this->order($technician, [], $expired);

        $this->api('PUT', $this->url($order, '/draft'), $token, ['technical_report' => 'x'], $expired)
            ->assertForbidden()
            ->assertJsonPath('error', 'SUBSCRIPTION_READ_ONLY');
        $this->api('PUT', $this->url($order, '/signature'), $token, ['signature' => $this->pngBase64(), 'signer_name' => 'x'], $expired)
            ->assertForbidden()
            ->assertJsonPath('error', 'SUBSCRIPTION_READ_ONLY');
        $this->api('POST', $this->url($order, '/photos'), $token, [
            'kind' => 'before',
            'file' => UploadedFile::fake()->image('a.jpg'),
        ], $expired)->assertForbidden()->assertJsonPath('error', 'SUBSCRIPTION_READ_ONLY');
        $this->api('POST', $this->url($order, '/complete'), $token, [], $expired)
            ->assertForbidden()
            ->assertJsonPath('error', 'SUBSCRIPTION_READ_ONLY');

        $this->api('GET', $this->url($order, '/photos'), $token, [], $expired)->assertOk();
        $this->api('GET', $this->url($order, '/pdf'), $token, [], $expired)->assertNotFound();

        $this->assertNull($this->fresh($order, $expired)->technical_report);
    }

    public function testOrdersOfAnotherTenantAreUnreachableSadPath(): void
    {
        $other = $this->createTenant();
        $foreignTechnician = $this->userFor(UserRole::TECHNICIAN, $other);
        $foreignOrder = $this->order($foreignTechnician, [], $other);
        $token = $this->tokenFor(UserRole::TECHNICIAN);

        $this->api('PUT', $this->url($foreignOrder, '/draft'), $token, ['technical_report' => 'x'])->assertNotFound();
        $this->api('GET', $this->url($foreignOrder, '/pdf'), $token)->assertNotFound();
        $this->api('GET', $this->url($foreignOrder, '/photos'), $token)->assertNotFound();
        $this->api('PUT', $this->url($foreignOrder, '/draft'), $this->tokenOf($foreignTechnician, $other), ['technical_report' => 'x'])
            ->assertUnauthorized();
    }

    public function testFilesLiveUnderTheDirectoryOfEachTenantHappyPath(): void
    {
        $otherTenant = $this->createTenant();
        $technician = $this->technician();
        $otherTechnician = $this->userFor(UserRole::TECHNICIAN, $otherTenant);

        $order = $this->order($technician);
        $otherOrder = $this->order($otherTechnician, [], $otherTenant);

        $this->sign($order, $this->tokenOf($technician))->assertOk();
        $this->api('PUT', $this->url($otherOrder, '/signature'), $this->tokenOf($otherTechnician, $otherTenant), [
            'signature' => $this->pngBase64(),
            'signer_name' => 'Other',
        ], $otherTenant)->assertOk();

        $this->assertStringContainsString('tenants/' . $this->tenant->getTenantKey() . '/', $this->fresh($order)->client_signature_path);
        $this->assertStringContainsString('tenants/' . $otherTenant->getTenantKey() . '/', $this->fresh($otherOrder, $otherTenant)->client_signature_path);
        $this->assertNotSame($this->tenant->getTenantKey(), $otherTenant->getTenantKey());
    }

    // ---------------------------------------------------------------- units

    public function testNormalizeChecklistFillsTheDefaultsHappyPath(): void
    {
        $items = ServiceOrderExecutionService::normalizeChecklist([
            ['label' => 'A', 'checked' => 1],
            ['id' => 7, 'label' => 'B', 'checked' => false, 'required' => true, 'note' => 'n'],
        ]);

        $this->assertSame([
            ['id' => null, 'label' => 'A', 'checked' => true, 'required' => false, 'note' => null],
            ['id' => '7', 'label' => 'B', 'checked' => false, 'required' => true, 'note' => 'n'],
        ], $items);
    }

    public function testPendingRequiredItemsListsOnlyUncheckedRequiredOnesHappyPath(): void
    {
        $order = new ServiceOrder([
            'checklist' => [
                ['label' => 'Required done', 'checked' => true, 'required' => true],
                ['label' => 'Required open', 'checked' => false, 'required' => true],
                ['label' => 'Optional open', 'checked' => false, 'required' => false],
            ],
        ]);

        $this->assertSame(['Required open'], ServiceOrderExecutionService::pendingRequiredItems($order));
        $this->assertSame([], ServiceOrderExecutionService::pendingRequiredItems(new ServiceOrder()));
    }

    public function testPhotoKindColumnExistsAndIsPlainVarcharHappyPath(): void
    {
        $type = $this->tenant->run(static fn (): string => \Illuminate\Support\Facades\Schema::getColumnType('attachments', 'kind'));

        $this->assertContains($type, ['varchar', 'character varying', 'string']);
    }
}
