<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\TenantStatus;
use App\Enums\UserRole;
use App\Models\Tenant;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Tags\Tag;
use Tests\Concerns\InteractsWithTenantSchemas;
use Tests\Concerns\MakesTenantApiRequests;
use Tests\TestCase;

class TagManagementTest extends TestCase
{
    use InteractsWithTenantSchemas;
    use MakesTenantApiRequests;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = $this->createTenant();
    }

    private function createTag(string $name): int
    {
        return $this->tenant->run(static fn (): int => Tag::findOrCreate($name)->id);
    }

    public function testAgentCreatesAndListsTagsHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::AGENT);

        $this->api('POST', 'tags', $token, ['name' => 'Urgent'])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Urgent')
            ->assertJsonPath('data.slug', 'urgent');

        $this->api('POST', 'tags', $token, ['name' => 'Network'])->assertCreated();

        $this->api('GET', 'tags', $token)->assertOk()->assertJsonPath('meta.total', 2);
        $this->api('GET', 'tags?search=urg', $token)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Urgent');
        $this->api('GET', 'tags?per_page=1', $token)->assertOk()->assertJsonCount(1, 'data');
        $this->api('GET', 'tags?search=%25', $token)->assertOk()->assertJsonCount(0, 'data');
    }

    public function testTagNameIsTrimmedHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);

        $this->api('POST', 'tags', $token, ['name' => '  Printer  '])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Printer');
    }

    public function testDuplicateTagIsRejectedCaseInsensitivelySadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);

        $this->api('POST', 'tags', $token, ['name' => 'Urgent'])->assertCreated();

        $this->api('POST', 'tags', $token, ['name' => 'urgent'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);

        $this->api('GET', 'tags', $token)->assertJsonPath('meta.total', 1);
    }

    public function testCreateValidatesPayloadSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);

        $this->api('POST', 'tags', $token, [])->assertUnprocessable()->assertJsonValidationErrors(['name']);
        $this->api('POST', 'tags', $token, ['name' => ''])->assertUnprocessable()->assertJsonValidationErrors(['name']);
        $this->api('POST', 'tags', $token, ['name' => str_repeat('a', 101)])->assertUnprocessable()->assertJsonValidationErrors(['name']);
        $this->api('POST', 'tags', $token, ['name' => ['x']])->assertUnprocessable()->assertJsonValidationErrors(['name']);
    }

    public function testListRejectsInvalidPerPageSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);

        $this->api('GET', 'tags?per_page=1000', $token)->assertUnprocessable()->assertJsonValidationErrors(['per_page']);
    }

    public function testAdminDeletesTagHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $id = $this->createTag('Obsolete');

        $this->api('DELETE', 'tags/' . $id, $token)->assertOk();
        $this->api('GET', 'tags', $token)->assertJsonPath('meta.total', 0);
    }

    public function testOnlyAdminDeletesTagsSadPath(): void
    {
        $id = $this->createTag('Keep');

        foreach ([UserRole::AGENT, UserRole::TECHNICIAN, UserRole::CLIENT] as $role) {
            $this->api('DELETE', 'tags/' . $id, $this->tokenFor($role))->assertForbidden();
        }

        $this->api('DELETE', 'tags/999999', $this->tokenFor(UserRole::ADMIN))->assertNotFound();
    }

    public function testTechnicianReadsButCannotCreateSadPath(): void
    {
        $token = $this->tokenFor(UserRole::TECHNICIAN);

        $this->api('GET', 'tags', $token)->assertOk();
        $this->api('POST', 'tags', $token, ['name' => 'Nope'])->assertForbidden();
    }

    public function testClientHasNoTagAccessSadPath(): void
    {
        $token = $this->tokenFor(UserRole::CLIENT);

        $this->api('GET', 'tags', $token)->assertForbidden();
        $this->api('POST', 'tags', $token, ['name' => 'Nope'])->assertForbidden();
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function protectedEndpoints(): array
    {
        return [
            'index' => ['GET', 'tags'],
            'store' => ['POST', 'tags'],
            'destroy' => ['DELETE', 'tags/1'],
        ];
    }

    #[DataProvider('protectedEndpoints')]
    public function testUnauthenticatedRequestIsRejectedSadPath(string $method, string $uri): void
    {
        $this->api($method, $uri, null, ['name' => 'X'])->assertUnauthorized();
    }

    public function testTagsAreIsolatedBetweenTenantsSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $other = $this->createTenant();
        $otherToken = $this->tokenFor(UserRole::ADMIN, $other);

        $id = $this->createTag('Shared name');

        $this->api('GET', 'tags', $otherToken, [], $other)->assertOk()->assertJsonCount(0, 'data');
        $this->api('DELETE', 'tags/' . $id, $otherToken, [], $other)->assertNotFound();

        // The same tag name may exist in another tenant.
        $this->api('POST', 'tags', $otherToken, ['name' => 'Shared name'], $other)->assertCreated();
        $this->api('GET', 'tags', $token)->assertJsonPath('meta.total', 1);
    }

    public function testExpiredTenantCannotWriteButCanReadSadPath(): void
    {
        $expired = $this->createTenant([
            'status' => TenantStatus::SUSPENDED,
            'paid_until' => now()->utc()->subDays(60),
            'trial_ends_at' => now()->utc()->subDays(90),
        ]);
        $token = $this->tokenFor(UserRole::ADMIN, $expired);

        $this->api('POST', 'tags', $token, ['name' => 'X'], $expired)->assertForbidden();
        $this->api('GET', 'tags', $token, [], $expired)->assertOk();
    }
}
