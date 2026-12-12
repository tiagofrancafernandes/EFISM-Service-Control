<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\TenantPermission;
use App\Enums\UserRole;
use App\Models\Attachment;
use App\Models\Customer;
use App\Models\Tenant;
use App\Models\User;
use App\Policies\AttachmentPolicy;
use Database\Seeders\TenantRolesAndPermissionsSeeder;
use Spatie\Permission\Models\Permission;
use Tests\Concerns\InteractsWithTenantSchemas;
use Tests\TestCase;

class AttachmentPolicyTest extends TestCase
{
    use InteractsWithTenantSchemas;

    private Tenant $tenant;

    /** @var array<string, User> */
    private array $users = [];

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = $this->createTenant();

        $this->tenant->run(function (): void {
            foreach (UserRole::cases() as $role) {
                $user = User::factory()->create(['email' => $role->value . '@acme.test']);
                $user->assignRole($role->value);
                $this->users[$role->value] = $user;
            }

            $this->customer = Customer::factory()->create();
        });

        tenancy()->initialize($this->tenant);
    }

    private function attachment(?int $uploadedBy = null, ?Customer $customer = null): Attachment
    {
        return Attachment::factory()->create([
            'attachable_type' => 'customer',
            'attachable_id' => ($customer ?? $this->customer)->id,
            'uploaded_by' => $uploadedBy,
        ]);
    }

    public function testViewRequiresPermissionAndParentVisibility(): void
    {
        $policy = new AttachmentPolicy();
        $attachment = $this->attachment();

        $this->assertTrue($policy->view($this->users['admin'], $attachment));
        $this->assertTrue($policy->view($this->users['agent'], $attachment));
        $this->assertFalse($policy->view($this->users['technician'], $attachment));
        $this->assertFalse($policy->view($this->users['client'], $attachment));
    }

    public function testOrphanAttachmentIsNotVisibleToAnyone(): void
    {
        $policy = new AttachmentPolicy();
        $attachment = $this->attachment();
        $attachment->forceFill(['attachable_id' => 999999]);

        foreach ($this->users as $user) {
            $this->assertFalse($policy->view($user, $attachment));
        }
    }

    public function testListAndUploadFollowParentVisibility(): void
    {
        $policy = new AttachmentPolicy();

        $this->assertTrue($policy->viewAny($this->users['agent'], $this->customer));
        $this->assertTrue($policy->create($this->users['agent'], $this->customer));
        $this->assertFalse($policy->viewAny($this->users['technician'], $this->customer));
        $this->assertFalse($policy->create($this->users['technician'], $this->customer));
        $this->assertFalse($policy->viewAny($this->users['client'], $this->customer));
        $this->assertFalse($policy->create($this->users['client'], $this->customer));
    }

    public function testDeleteIsLimitedToManagersAndUploaders(): void
    {
        $policy = new AttachmentPolicy();
        $ownedByAgent = $this->attachment($this->users['agent']->id);
        $ownedByAdmin = $this->attachment($this->users['admin']->id);

        $this->assertTrue($policy->delete($this->users['admin'], $ownedByAgent));
        $this->assertTrue($policy->delete($this->users['agent'], $ownedByAgent));
        $this->assertFalse($policy->delete($this->users['agent'], $ownedByAdmin));
        $this->assertFalse($policy->delete($this->users['technician'], $ownedByAgent));
        $this->assertFalse($policy->delete($this->users['client'], $ownedByAgent));
    }

    public function testUploaderLosesDeleteRightWhenParentBecomesInvisible(): void
    {
        $policy = new AttachmentPolicy();
        $technician = $this->users['technician'];

        // The technician uploaded it, but cannot see customers, so the parent rule wins.
        $this->assertFalse($policy->delete($technician, $this->attachment($technician->id)));
    }

    public function testSeederIsIdempotentAndGrantsNewPermissions(): void
    {
        $before = Permission::query()->count();

        (new TenantRolesAndPermissionsSeeder())->run();
        (new TenantRolesAndPermissionsSeeder())->run();

        $this->assertSame($before, Permission::query()->count());
        $this->assertSame(count(TenantPermission::cases()), $before);
        $this->assertTrue($this->users['client']->fresh()->checkPermissionTo(TenantPermission::ATTACHMENTS_UPLOAD->value));
        $this->assertFalse($this->users['client']->fresh()->checkPermissionTo(TenantPermission::ATTACHMENTS_MANAGE->value));
        $this->assertTrue($this->users['agent']->fresh()->checkPermissionTo(TenantPermission::TAGS_CREATE->value));
        $this->assertFalse($this->users['technician']->fresh()->checkPermissionTo(TenantPermission::TAGS_CREATE->value));
    }
}
