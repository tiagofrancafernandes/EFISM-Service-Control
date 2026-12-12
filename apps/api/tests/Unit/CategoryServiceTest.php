<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\Category;
use App\Models\Ticket;
use App\Models\Tenant;
use App\Services\Domain\CategoryService;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\InteractsWithTenantSchemas;
use Tests\TestCase;

class CategoryServiceTest extends TestCase
{
    use InteractsWithTenantSchemas;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = $this->createTenant();

        tenancy()->initialize($this->tenant);
    }

    public function testCreateAssignsLevelFromParentHappyPath(): void
    {
        $root = CategoryService::create(['name' => 'Root']);
        $child = CategoryService::create(['name' => 'Child', 'parent_id' => $root->id]);
        $leaf = CategoryService::create(['name' => 'Leaf', 'parent_id' => $child->id]);

        $this->assertSame([1, 2, 3], [$root->level, $child->level, $leaf->level]);
        $this->assertSame($child->id, $leaf->parent_id);
    }

    public function testCreateIgnoresClientSuppliedLevelSadPath(): void
    {
        $category = CategoryService::create(['name' => 'Root', 'level' => 3]);

        $this->assertSame(1, $category->level);
    }

    public function testCreateBeyondMaxDepthThrowsSadPath(): void
    {
        $root = CategoryService::create(['name' => 'Root']);
        $child = CategoryService::create(['name' => 'Child', 'parent_id' => $root->id]);
        $leaf = CategoryService::create(['name' => 'Leaf', 'parent_id' => $child->id]);

        $this->expectException(ValidationException::class);

        CategoryService::create(['name' => 'Fourth', 'parent_id' => $leaf->id]);
    }

    public function testSubtreeHeightCountsLevelsHappyPath(): void
    {
        $root = CategoryService::create(['name' => 'Root']);

        $this->assertSame(1, CategoryService::subtreeHeight($root));

        $child = CategoryService::create(['name' => 'Child', 'parent_id' => $root->id]);

        $this->assertSame(2, CategoryService::subtreeHeight($root->refresh()));

        CategoryService::create(['name' => 'Leaf', 'parent_id' => $child->id]);

        $this->assertSame(3, CategoryService::subtreeHeight($root->refresh()));
        $this->assertSame(2, CategoryService::subtreeHeight($child->refresh()));
    }

    public function testMoveShiftsDescendantLevelsBothWaysHappyPath(): void
    {
        $a = CategoryService::create(['name' => 'A']);
        $b = CategoryService::create(['name' => 'B']);
        $child = CategoryService::create(['name' => 'Child', 'parent_id' => $a->id]);
        $leaf = CategoryService::create(['name' => 'Leaf', 'parent_id' => $child->id]);

        CategoryService::update($child, ['parent_id' => null]);

        $this->assertSame(1, $child->refresh()->level);
        $this->assertSame(2, $leaf->refresh()->level);

        CategoryService::update($leaf, ['parent_id' => $b->id]);

        $this->assertSame(2, $leaf->refresh()->level);
    }

    public function testFailedMoveLeavesTreeUntouchedSadPath(): void
    {
        $a = CategoryService::create(['name' => 'A']);
        $child = CategoryService::create(['name' => 'Child', 'parent_id' => $a->id]);
        $leaf = CategoryService::create(['name' => 'Leaf', 'parent_id' => $child->id]);
        $other = CategoryService::create(['name' => 'Other']);
        $otherChild = CategoryService::create(['name' => 'Other child', 'parent_id' => $other->id]);

        try {
            CategoryService::update($child, ['parent_id' => $otherChild->id]);
            $this->fail('Expected a ValidationException.');
        } catch (ValidationException) {
            $this->assertSame($a->id, $child->refresh()->parent_id);
            $this->assertSame(2, $child->level);
            $this->assertSame(3, $leaf->refresh()->level);
        }
    }

    public function testDeleteBlockedWithChildrenSadPath(): void
    {
        $root = CategoryService::create(['name' => 'Root']);
        CategoryService::create(['name' => 'Child', 'parent_id' => $root->id]);

        $this->expectException(ValidationException::class);

        CategoryService::delete($root);
    }

    public function testHasLinkedTicketsReflectsTicketsOfTheCategory(): void
    {
        $root = Category::factory()->create();

        $this->assertFalse(CategoryService::hasLinkedTickets($root));

        Ticket::factory()->create(['category_id' => $root->id]);

        $this->assertTrue(CategoryService::hasLinkedTickets($root));
    }
}
