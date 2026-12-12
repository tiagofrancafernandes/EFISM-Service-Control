<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\TenantStatus;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithTenantSchemas;
use Tests\Concerns\MakesTenantApiRequests;
use Tests\TestCase;

class CategoryManagementTest extends TestCase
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
     * Builds Hardware > Printers > Toner and returns the three categories.
     *
     * @return array{Category, Category, Category}
     */
    private function buildTree(): array
    {
        return $this->tenant->run(static function (): array {
            $root = Category::factory()->create(['name' => 'Hardware']);
            $child = Category::factory()->childOf($root)->create(['name' => 'Printers']);
            $leaf = Category::factory()->childOf($child)->create(['name' => 'Toner']);

            return [$root, $child, $leaf];
        });
    }

    public function testAdminBuildsThreeLevelTreeHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);

        $root = $this->api('POST', 'categories', $token, ['name' => 'Hardware', 'description' => 'Equipment']);
        $root->assertCreated()->assertJsonPath('data.level', 1)->assertJsonPath('data.parent_id', null);

        $child = $this->api('POST', 'categories', $token, ['name' => 'Printers', 'parent_id' => $root->json('data.id')]);
        $child->assertCreated()->assertJsonPath('data.level', 2);

        $leaf = $this->api('POST', 'categories', $token, ['name' => 'Toner', 'parent_id' => $child->json('data.id')]);
        $leaf->assertCreated()->assertJsonPath('data.level', 3);

        $this->api('GET', 'categories/' . $leaf->json('data.id'), $token)
            ->assertOk()
            ->assertJsonPath('data.name', 'Toner');
    }

    public function testFourthLevelIsRejectedSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        [, , $leaf] = $this->buildTree();

        $this->api('POST', 'categories', $token, ['name' => 'Too deep', 'parent_id' => $leaf->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['parent_id']);

        $this->assertSame(0, $this->tenant->run(static fn (): int => Category::query()->where('name', 'Too deep')->count()));
    }

    public function testUpdateRenamesAndTogglesActiveHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        [$root] = $this->buildTree();

        $this->api('PUT', 'categories/' . $root->id, $token, ['name' => 'IT Hardware', 'is_active' => false])
            ->assertOk()
            ->assertJsonPath('data.name', 'IT Hardware')
            ->assertJsonPath('data.is_active', false)
            ->assertJsonPath('data.level', 1);
    }

    public function testMovingCategoryRecalculatesSubtreeLevelsHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        [, $child, $leaf] = $this->buildTree();

        // Promote "Printers" (with its "Toner" item) to the root: levels become 1 and 2.
        $this->api('PUT', 'categories/' . $child->id, $token, ['parent_id' => null])
            ->assertOk()
            ->assertJsonPath('data.level', 1)
            ->assertJsonPath('data.parent_id', null);

        $this->api('GET', 'categories/' . $leaf->id, $token)->assertOk()->assertJsonPath('data.level', 2);
    }

    public function testMovingSubtreeBeyondMaxDepthIsRejectedSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        [$root, $child] = $this->buildTree();
        $other = $this->tenant->run(static fn (): Category => Category::factory()->childOf(Category::factory()->create())->create());

        // Printers (with its child) under a level-2 node would reach level 4.
        $this->api('PUT', 'categories/' . $child->id, $token, ['parent_id' => $other->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['parent_id']);

        $this->api('GET', 'categories/' . $child->id, $token)->assertJsonPath('data.parent_id', $root->id);
    }

    public function testCategoryCannotBeItsOwnParentOrMoveUnderDescendantSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        [$root, $child] = $this->buildTree();

        $this->api('PUT', 'categories/' . $root->id, $token, ['parent_id' => $root->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['parent_id']);

        $this->api('PUT', 'categories/' . $root->id, $token, ['parent_id' => $child->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['parent_id']);
    }

    public function testSiblingNamesAreUniqueButReusableUnderOtherParentsSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        [$root] = $this->buildTree();

        $this->api('POST', 'categories', $token, ['name' => 'Hardware'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);

        $this->api('POST', 'categories', $token, ['name' => 'Printers', 'parent_id' => $root->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);

        // The same name under a different parent is fine.
        $other = $this->api('POST', 'categories', $token, ['name' => 'Software'])->json('data.id');
        $this->api('POST', 'categories', $token, ['name' => 'Printers', 'parent_id' => $other])->assertCreated();
    }

    public function testRenamingToOwnNameIsAllowedHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        [$root] = $this->buildTree();

        $this->api('PUT', 'categories/' . $root->id, $token, ['name' => 'Hardware', 'description' => 'Changed'])
            ->assertOk()
            ->assertJsonPath('data.description', 'Changed');
    }

    public function testCreateValidatesPayloadSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);

        $this->api('POST', 'categories', $token, [
            'name' => '',
            'parent_id' => 999999,
            'is_active' => 'maybe',
        ])->assertUnprocessable()->assertJsonValidationErrors(['name', 'parent_id', 'is_active']);

        $this->api('POST', 'categories', $token, ['name' => str_repeat('a', 256)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);
    }

    public function testListFiltersAndPaginationHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        [$root, $child] = $this->buildTree();
        $this->tenant->run(static fn (): Category => Category::factory()->create(['name' => 'Disabled', 'is_active' => false]));

        $this->api('GET', 'categories', $token)->assertOk()->assertJsonPath('meta.total', 4);
        $this->api('GET', 'categories?per_page=2', $token)->assertOk()->assertJsonCount(2, 'data');
        $this->api('GET', 'categories?root=1', $token)->assertOk()->assertJsonCount(2, 'data');
        $this->api('GET', 'categories?parent_id=' . $root->id, $token)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $child->id);
        $this->api('GET', 'categories?level=3', $token)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Toner');
        $this->api('GET', 'categories?is_active=0', $token)->assertOk()->assertJsonCount(1, 'data');
        $this->api('GET', 'categories?search=print', $token)->assertOk()->assertJsonCount(1, 'data');
        $this->api('GET', 'categories?search=%25', $token)->assertOk()->assertJsonCount(0, 'data');
    }

    public function testListRejectsInvalidFiltersSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);

        $this->api('GET', 'categories?per_page=1000', $token)->assertUnprocessable()->assertJsonValidationErrors(['per_page']);
        $this->api('GET', 'categories?level=4', $token)->assertUnprocessable()->assertJsonValidationErrors(['level']);
    }

    public function testDeleteLeafHappyPathAndParentWithChildrenIsBlockedSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        [$root, , $leaf] = $this->buildTree();

        $this->api('DELETE', 'categories/' . $root->id, $token)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['category']);

        $this->api('DELETE', 'categories/' . $leaf->id, $token)->assertOk();
        $this->api('GET', 'categories/' . $leaf->id, $token)->assertNotFound();
    }

    public function testCategoryWithLinkedTicketsCannotBeDeletedSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $categoryId = $this->tenant->run(static fn (): int => Category::factory()->create()->id);

        $this->tenant->run(static function () use ($categoryId): void {
            Schema::create('tickets', static function ($table): void {
                $table->id();
                $table->unsignedBigInteger('category_id')->nullable();
            });

            DB::table('tickets')->insert(['category_id' => $categoryId]);
        });

        $this->api('DELETE', 'categories/' . $categoryId, $token)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['category']);

        $this->tenant->run(static function (): void {
            DB::table('tickets')->delete();
        });

        $this->api('DELETE', 'categories/' . $categoryId, $token)->assertOk();
    }

    /**
     * @return array<string, array{UserRole}>
     */
    public static function nonAdminRoles(): array
    {
        return [
            'agent' => [UserRole::AGENT],
            'technician' => [UserRole::TECHNICIAN],
            'client' => [UserRole::CLIENT],
        ];
    }

    #[DataProvider('nonAdminRoles')]
    public function testEveryRoleReadsButOnlyAdminWritesSadPath(UserRole $role): void
    {
        $token = $this->tokenFor($role);
        [$root] = $this->buildTree();

        $this->api('GET', 'categories', $token)->assertOk();
        $this->api('GET', 'categories/' . $root->id, $token)->assertOk();

        $this->api('POST', 'categories', $token, ['name' => 'Nope'])->assertForbidden();
        $this->api('PUT', 'categories/' . $root->id, $token, ['name' => 'Nope'])->assertForbidden();
        $this->api('DELETE', 'categories/' . $root->id, $token)->assertForbidden();
    }

    public function testUnauthenticatedRequestIsRejectedSadPath(): void
    {
        $this->api('GET', 'categories', null)->assertUnauthorized();
        $this->api('POST', 'categories', null, ['name' => 'X'])->assertUnauthorized();
    }

    public function testUnknownCategoryReturnsNotFoundSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);

        $this->api('GET', 'categories/999999', $token)->assertNotFound();
        $this->api('PUT', 'categories/999999', $token, ['name' => 'X'])->assertNotFound();
        $this->api('DELETE', 'categories/999999', $token)->assertNotFound();
    }

    public function testCategoriesAreIsolatedBetweenTenantsSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $other = $this->createTenant();
        $otherToken = $this->tokenFor(UserRole::ADMIN, $other);
        [$root] = $this->buildTree();

        $this->api('GET', 'categories', $otherToken, [], $other)->assertOk()->assertJsonCount(0, 'data');
        $this->api('GET', 'categories/' . $root->id, $otherToken, [], $other)->assertNotFound();
        $this->api('POST', 'categories', $otherToken, ['name' => 'Hardware', 'parent_id' => $root->id], $other)
            ->assertUnprocessable();

        // The same root name may exist in another tenant.
        $this->api('POST', 'categories', $otherToken, ['name' => 'Hardware'], $other)->assertCreated();
        $this->api('GET', 'categories', $token)->assertOk()->assertJsonPath('meta.total', 3);
    }

    public function testExpiredTenantCannotWriteButCanReadSadPath(): void
    {
        $expired = $this->createTenant([
            'status' => TenantStatus::SUSPENDED,
            'paid_until' => now()->utc()->subDays(60),
            'trial_ends_at' => now()->utc()->subDays(90),
        ]);
        $token = $this->tokenFor(UserRole::ADMIN, $expired);

        $this->api('POST', 'categories', $token, ['name' => 'Hardware'], $expired)->assertForbidden();
        $this->api('GET', 'categories', $token, [], $expired)->assertOk();
    }
}
