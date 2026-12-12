<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\UserRole;
use App\Models\Department;
use App\Models\Tenant;
use App\Models\User;
use App\Policies\DepartmentPolicy;
use App\Policies\TicketPolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Tests\Concerns\InteractsWithTenantSchemas;
use Tests\TestCase;

class DepartmentScopingPolicyTest extends TestCase
{
    use InteractsWithTenantSchemas;

    private Tenant $tenant;

    private User $admin;

    private User $agent;

    private int $ownDepartmentId;

    private int $otherDepartmentId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = $this->createTenant();

        $this->tenant->run(function (): void {
            $this->admin = User::factory()->create(['email' => 'admin@acme.test']);
            $this->admin->assignRole(UserRole::ADMIN->value);

            $this->agent = User::factory()->create(['email' => 'agent@acme.test']);
            $this->agent->assignRole(UserRole::AGENT->value);

            $this->ownDepartmentId = Department::factory()->create(['slug' => 'own'])->id;
            $this->otherDepartmentId = Department::factory()->create(['slug' => 'other'])->id;

            $this->agent->departments()->attach($this->ownDepartmentId);
        });

        tenancy()->initialize($this->tenant);
    }

    private function ticket(?int $departmentId): Model
    {
        return (new class() extends Model {
            protected $guarded = [];
        })->forceFill(['department_id' => $departmentId]);
    }

    public function testPoliciesAreRegisteredForModels(): void
    {
        $this->assertInstanceOf(DepartmentPolicy::class, Gate::getPolicyFor(Department::class));
    }

    public function testAgentSeesOnlyTicketsOfOwnDepartmentsAndUnscopedOnes(): void
    {
        $policy = new TicketPolicy();

        $this->assertTrue($policy->view($this->agent, $this->ticket($this->ownDepartmentId)));
        $this->assertFalse($policy->view($this->agent, $this->ticket($this->otherDepartmentId)));
        $this->assertTrue($policy->view($this->agent, $this->ticket(null)));
    }

    public function testAgentCannotUpdateAssignOrConvertTicketsOfOtherDepartments(): void
    {
        $policy = new TicketPolicy();
        $foreign = $this->ticket($this->otherDepartmentId);
        $own = $this->ticket($this->ownDepartmentId);

        $this->assertFalse($policy->update($this->agent, $foreign));
        $this->assertFalse($policy->assign($this->agent, $foreign));
        $this->assertFalse($policy->convertToServiceOrder($this->agent, $foreign));

        $this->assertTrue($policy->update($this->agent, $own));
        $this->assertTrue($policy->assign($this->agent, $own));
        $this->assertTrue($policy->convertToServiceOrder($this->agent, $own));
    }

    public function testAdminIsNotDepartmentScoped(): void
    {
        $policy = new TicketPolicy();

        $this->assertTrue($policy->view($this->admin, $this->ticket($this->otherDepartmentId)));
        $this->assertTrue($policy->update($this->admin, $this->ticket($this->otherDepartmentId)));
    }

    public function testDepartmentViewIsScopedToMembership(): void
    {
        $policy = new DepartmentPolicy();

        $this->tenant->run(function () use ($policy): void {
            $this->assertTrue($policy->view($this->agent, Department::query()->findOrFail($this->ownDepartmentId)));
            $this->assertFalse($policy->view($this->agent, Department::query()->findOrFail($this->otherDepartmentId)));
            $this->assertTrue($policy->view($this->admin, Department::query()->findOrFail($this->otherDepartmentId)));
        });
    }

    public function testUnsavedDepartmentIsNotViewableByStaff(): void
    {
        $this->assertFalse((new DepartmentPolicy())->view($this->agent, new Department()));
    }
}
