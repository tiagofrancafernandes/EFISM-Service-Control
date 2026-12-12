<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\TenantStatus;
use App\Enums\UserRole;
use App\Models\Attachment;
use App\Models\Customer;
use App\Models\Tenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithTenantSchemas;
use Tests\Concerns\MakesTenantApiRequests;
use Tests\TestCase;

class AttachmentManagementTest extends TestCase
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

    private function customer(?Tenant $tenant = null): Customer
    {
        return ($tenant ?? $this->tenant)->run(static fn (): Customer => Customer::factory()->create());
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function uploadPayload(Customer $customer, array $overrides = []): array
    {
        return array_merge([
            'attachable_type' => 'customer',
            'attachable_id' => $customer->id,
            'file' => UploadedFile::fake()->create('screenshot.pdf', 100, 'application/pdf'),
        ], $overrides);
    }

    /**
     * Uploads through the API and returns the created attachment payload.
     *
     * @return array<string, mixed>
     */
    private function upload(string $token, Customer $customer, ?Tenant $tenant = null, string $name = 'report.pdf'): array
    {
        $response = $this->api('POST', 'attachments', $token, $this->uploadPayload($customer, [
            'file' => UploadedFile::fake()->create($name, 100, 'application/pdf'),
        ]), $tenant);

        $response->assertCreated();

        return $response->json('data');
    }

    public function testAgentUploadsAttachmentHappyPath(): void
    {
        $user = $this->userFor(UserRole::AGENT);
        $token = $this->tokenOf($user);
        $customer = $this->customer();

        $response = $this->api('POST', 'attachments', $token, $this->uploadPayload($customer));

        $response->assertCreated()
            ->assertJsonPath('data.attachable_type', 'customer')
            ->assertJsonPath('data.attachable_id', $customer->id)
            ->assertJsonPath('data.original_name', 'screenshot.pdf')
            ->assertJsonPath('data.mime_type', 'application/pdf')
            ->assertJsonPath('data.uploaded_by.id', $user->id);

        $attachment = $this->tenant->run(static fn (): Attachment => Attachment::query()->firstOrFail());

        $this->assertSame('attachments-test', $attachment->disk);
        $this->assertStringStartsWith('tenants/' . $this->tenant->getTenantKey() . '/attachments/', $attachment->path);
        $this->assertGreaterThan(0, $attachment->size);
        Storage::disk('attachments-test')->assertExists($attachment->path);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function allowedFiles(): array
    {
        return [
            'png' => ['shot.png', 'image/png'],
            'jpeg' => ['photo.jpg', 'image/jpeg'],
            'webp' => ['photo.webp', 'image/webp'],
            'pdf' => ['doc.pdf', 'application/pdf'],
            'mp3' => ['voice.mp3', 'audio/mpeg'],
            'wav' => ['voice.wav', 'audio/wav'],
            'ogg' => ['voice.ogg', 'audio/ogg'],
        ];
    }

    #[DataProvider('allowedFiles')]
    public function testAllowedFileTypesAreAcceptedHappyPath(string $name, string $mime): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $customer = $this->customer();

        $this->api('POST', 'attachments', $token, $this->uploadPayload($customer, [
            'file' => UploadedFile::fake()->create($name, 50, $mime),
        ]))->assertCreated()->assertJsonPath('data.mime_type', $mime);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function blockedFiles(): array
    {
        return [
            'executable' => ['virus.exe', 'application/x-msdownload'],
            'php script' => ['shell.php', 'text/x-php'],
            'html' => ['page.html', 'text/html'],
            'zip' => ['bundle.zip', 'application/zip'],
            'svg' => ['logo.svg', 'image/svg+xml'],
        ];
    }

    #[DataProvider('blockedFiles')]
    public function testInvalidMimeTypeIsRejectedSadPath(string $name, string $mime): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $customer = $this->customer();

        $this->api('POST', 'attachments', $token, $this->uploadPayload($customer, [
            'file' => UploadedFile::fake()->create($name, 10, $mime),
        ]))->assertUnprocessable()->assertJsonValidationErrors(['file']);

        $this->assertSame(0, $this->tenant->run(static fn (): int => Attachment::query()->count()));
        $this->assertSame([], Storage::disk('attachments-test')->allFiles());
    }

    public function testTooLargeFileIsRejectedSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $customer = $this->customer();
        $limit = (int) config('attachments.max_size_kb');

        $this->api('POST', 'attachments', $token, $this->uploadPayload($customer, [
            'file' => UploadedFile::fake()->create('big.pdf', $limit + 1, 'application/pdf'),
        ]))->assertUnprocessable()->assertJsonValidationErrors(['file']);

        $this->api('POST', 'attachments', $token, $this->uploadPayload($customer, [
            'file' => UploadedFile::fake()->create('limit.pdf', $limit, 'application/pdf'),
        ]))->assertCreated();

        $this->assertCount(1, Storage::disk('attachments-test')->allFiles());
    }

    public function testUploadValidatesPayloadSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $customer = $this->customer();

        $this->api('POST', 'attachments', $token, [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['attachable_type', 'attachable_id', 'file']);

        $this->api('POST', 'attachments', $token, $this->uploadPayload($customer, ['file' => 'not-a-file']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file']);

        $this->api('POST', 'attachments', $token, $this->uploadPayload($customer, ['attachable_type' => 'unknown_model']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['attachable_type']);

        $this->api('POST', 'attachments', $token, $this->uploadPayload($customer, ['attachable_type' => Customer::class]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['attachable_type']);

        $this->api('POST', 'attachments', $token, $this->uploadPayload($customer, ['attachable_id' => 'abc']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['attachable_id']);
    }

    public function testUploadToMissingRecordIsRejectedSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $customer = $this->customer();

        $this->api('POST', 'attachments', $token, $this->uploadPayload($customer, ['attachable_id' => 999999]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['attachable_id']);
    }

    public function testListIsScopedToTheParentRecordHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $first = $this->customer();
        $second = $this->customer();

        $this->upload($token, $first, null, 'a.pdf');
        $this->upload($token, $first, null, 'b.pdf');
        $this->upload($token, $second, null, 'c.pdf');

        $this->api('GET', 'attachments?attachable_type=customer&attachable_id=' . $first->id, $token)
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 2);

        $this->api('GET', 'attachments?attachable_type=customer&attachable_id=' . $second->id . '&per_page=1', $token)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.original_name', 'c.pdf');
    }

    public function testListValidatesQuerySadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $customer = $this->customer();

        $this->api('GET', 'attachments', $token)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['attachable_type', 'attachable_id']);

        $this->api('GET', 'attachments?attachable_type=customer&attachable_id=999999', $token)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['attachable_id']);

        $this->api('GET', 'attachments?attachable_type=customer&attachable_id=' . $customer->id . '&per_page=1000', $token)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['per_page']);
    }

    public function testShowDownloadAndTemporaryUrlHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $customer = $this->customer();
        $created = $this->upload($token, $customer, null, 'invoice.pdf');
        $id = $created['id'];

        $this->api('GET', 'attachments/' . $id, $token)
            ->assertOk()
            ->assertJsonPath('data.original_name', 'invoice.pdf');

        $this->api('GET', 'attachments/' . $id . '/download', $token)
            ->assertOk()
            ->assertHeader('content-disposition', 'attachment; filename=invoice.pdf')
            ->assertHeader('content-type', 'application/pdf');

        $url = $this->api('GET', 'attachments/' . $id . '/url', $token);

        $url->assertOk()->assertJsonStructure(['data' => ['url', 'expires_at']]);
        $this->assertNotEmpty($url->json('data.url'));
    }

    public function testDownloadOfMissingFileReturnsNotFoundSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $created = $this->upload($token, $this->customer());

        $attachment = $this->tenant->run(static fn (): Attachment => Attachment::query()->findOrFail($created['id']));
        Storage::disk('attachments-test')->delete($attachment->path);

        $this->api('GET', 'attachments/' . $created['id'] . '/download', $token)->assertNotFound();
        $this->api('GET', 'attachments/' . $created['id'] . '/url', $token)->assertNotFound();
    }

    public function testDeleteRemovesRowAndStoredFileHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $created = $this->upload($token, $this->customer());
        $attachment = $this->tenant->run(static fn (): Attachment => Attachment::query()->findOrFail($created['id']));

        Storage::disk('attachments-test')->assertExists($attachment->path);

        $this->api('DELETE', 'attachments/' . $created['id'], $token)->assertOk();

        Storage::disk('attachments-test')->assertMissing($attachment->path);
        $this->assertSame(0, $this->tenant->run(static fn (): int => Attachment::query()->count()));
        $this->api('GET', 'attachments/' . $created['id'], $token)->assertNotFound();
    }

    public function testDeletingTheParentRecordRemovesItsFilesHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $customer = $this->customer();
        $created = $this->upload($token, $customer);
        $attachment = $this->tenant->run(static fn (): Attachment => Attachment::query()->findOrFail($created['id']));

        $this->api('DELETE', 'customers/' . $customer->id, $token)->assertOk();

        Storage::disk('attachments-test')->assertMissing($attachment->path);
        $this->assertSame(0, $this->tenant->run(static fn (): int => Attachment::query()->count()));
    }

    public function testUploaderDeletesOwnButNotOthersAttachmentsSadPath(): void
    {
        $customer = $this->customer();
        $agentOne = $this->tokenFor(UserRole::AGENT);
        $agentTwo = $this->tokenFor(UserRole::AGENT);

        $created = $this->upload($agentOne, $customer);

        $this->api('DELETE', 'attachments/' . $created['id'], $agentTwo)->assertForbidden();
        $this->assertSame(1, $this->tenant->run(static fn (): int => Attachment::query()->count()));

        $this->api('DELETE', 'attachments/' . $created['id'], $agentOne)->assertOk();
    }

    public function testAdminDeletesAnyAttachmentHappyPath(): void
    {
        $created = $this->upload($this->tokenFor(UserRole::AGENT), $this->customer());

        $this->api('DELETE', 'attachments/' . $created['id'], $this->tokenFor(UserRole::ADMIN))->assertOk();
    }

    /**
     * Customers are only visible to admin and agent, so attachments inherit that rule.
     *
     * @return array<string, array{UserRole}>
     */
    public static function rolesWithoutParentAccess(): array
    {
        return [
            'technician' => [UserRole::TECHNICIAN],
            'client' => [UserRole::CLIENT],
        ];
    }

    #[DataProvider('rolesWithoutParentAccess')]
    public function testRolesThatCannotSeeTheParentCannotTouchItsAttachmentsSadPath(UserRole $role): void
    {
        $customer = $this->customer();
        $created = $this->upload($this->tokenFor(UserRole::ADMIN), $customer);
        $token = $this->tokenFor($role);

        $this->api('POST', 'attachments', $token, $this->uploadPayload($customer))->assertForbidden();
        $this->api('GET', 'attachments?attachable_type=customer&attachable_id=' . $customer->id, $token)->assertForbidden();
        $this->api('GET', 'attachments/' . $created['id'], $token)->assertForbidden();
        $this->api('GET', 'attachments/' . $created['id'] . '/download', $token)->assertForbidden();
        $this->api('GET', 'attachments/' . $created['id'] . '/url', $token)->assertForbidden();
        $this->api('DELETE', 'attachments/' . $created['id'], $token)->assertForbidden();
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function protectedEndpoints(): array
    {
        return [
            'index' => ['GET', 'attachments'],
            'store' => ['POST', 'attachments'],
            'show' => ['GET', 'attachments/1'],
            'download' => ['GET', 'attachments/1/download'],
            'url' => ['GET', 'attachments/1/url'],
            'destroy' => ['DELETE', 'attachments/1'],
        ];
    }

    #[DataProvider('protectedEndpoints')]
    public function testUnauthenticatedRequestIsRejectedSadPath(string $method, string $uri): void
    {
        $this->api($method, $uri, null)->assertUnauthorized();
    }

    public function testUnknownAttachmentReturnsNotFoundSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);

        $this->api('GET', 'attachments/999999', $token)->assertNotFound();
        $this->api('GET', 'attachments/999999/download', $token)->assertNotFound();
        $this->api('GET', 'attachments/999999/url', $token)->assertNotFound();
        $this->api('DELETE', 'attachments/999999', $token)->assertNotFound();
    }

    public function testAttachmentsAreInaccessibleToOtherTenantsSadPath(): void
    {
        $other = $this->createTenant();
        $otherToken = $this->tokenFor(UserRole::ADMIN, $other);
        $token = $this->tokenFor(UserRole::ADMIN);
        $customer = $this->customer();
        $created = $this->upload($token, $customer);
        $id = $created['id'];

        // Tenant B cannot reach tenant A's attachment through any endpoint, even knowing the id.
        $this->api('GET', 'attachments/' . $id, $otherToken, [], $other)->assertNotFound();
        $this->api('GET', 'attachments/' . $id . '/download', $otherToken, [], $other)->assertNotFound();
        $this->api('GET', 'attachments/' . $id . '/url', $otherToken, [], $other)->assertNotFound();
        $this->api('DELETE', 'attachments/' . $id, $otherToken, [], $other)->assertNotFound();

        // It cannot upload to tenant A's records or list them either.
        $this->api('POST', 'attachments', $otherToken, $this->uploadPayload($customer), $other)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['attachable_id']);
        $this->api('GET', 'attachments?attachable_type=customer&attachable_id=' . $customer->id, $otherToken, [], $other)
            ->assertUnprocessable();

        // A tenant A token is not valid in tenant B, and the file is still there.
        $this->api('GET', 'attachments/' . $id, $token, [], $other)->assertUnauthorized();
        $this->api('GET', 'attachments/' . $id . '/download', $token)->assertOk();
    }

    public function testStoragePathsAreNamespacedPerTenantHappyPath(): void
    {
        $other = $this->createTenant();

        $first = $this->upload($this->tokenFor(UserRole::ADMIN), $this->customer());
        $second = $this->upload($this->tokenFor(UserRole::ADMIN, $other), $this->customer($other), $other);

        $firstPath = $this->tenant->run(static fn (): string => Attachment::query()->findOrFail($first['id'])->path);
        $secondPath = $other->run(static fn (): string => Attachment::query()->findOrFail($second['id'])->path);

        $this->assertStringStartsWith('tenants/' . $this->tenant->getTenantKey() . '/', $firstPath);
        $this->assertStringStartsWith('tenants/' . $other->getTenantKey() . '/', $secondPath);
        $this->assertNotSame($firstPath, $secondPath);
    }

    public function testExpiredTenantCannotWriteButCanReadSadPath(): void
    {
        $expired = $this->createTenant([
            'status' => TenantStatus::SUSPENDED,
            'paid_until' => now()->utc()->subDays(60),
            'trial_ends_at' => now()->utc()->subDays(90),
        ]);
        $token = $this->tokenFor(UserRole::ADMIN, $expired);
        $customer = $this->customer($expired);

        $this->api('POST', 'attachments', $token, $this->uploadPayload($customer), $expired)->assertForbidden();
        $this->api('GET', 'attachments?attachable_type=customer&attachable_id=' . $customer->id, $token, [], $expired)->assertOk();
    }
}
