<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\UserRole;
use App\Models\ServiceOrder;
use App\Models\SlaPolicy;
use App\Models\Tenant;
use App\Models\Ticket;
use App\Models\User;
use App\Policies\CategoryPolicy;
use App\Policies\CustomerPolicy;
use App\Policies\DepartmentPolicy;
use App\Policies\ServiceOrderPolicy;
use App\Policies\SlaPolicyPolicy;
use App\Policies\TagPolicy;
use App\Policies\TicketPolicy;
use Illuminate\Database\Eloquent\Model;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithTenantSchemas;
use Tests\TestCase;

class TenantRbacPolicyTest extends TestCase
{
    use InteractsWithTenantSchemas;

    private Tenant $tenant;

    /** @var array<string, User> */
    private array $users = [];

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
        });

        tenancy()->initialize($this->tenant);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function ticket(array $attributes = []): Ticket
    {
        return (new Ticket())->forceFill($attributes);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function serviceOrder(array $attributes = []): ServiceOrder
    {
        return (new ServiceOrder())->forceFill($attributes);
    }

    private function model(array $attributes = []): Model
    {
        return (new class() extends Model {
            protected $guarded = [];
        })->forceFill($attributes);
    }

    /**
     * @return array<string, array{string, string, bool}>
     */
    public static function resourceMatrix(): array
    {
        $cases = [];

        $matrix = [
            // [policy method on a resource, [role => allowed]]
            'ticket.create' => ['admin' => true, 'agent' => true, 'technician' => false, 'client' => true],
            'ticket.update' => ['admin' => true, 'agent' => true, 'technician' => false, 'client' => false],
            'ticket.assign' => ['admin' => true, 'agent' => true, 'technician' => false, 'client' => false],
            'ticket.replyInternal' => ['admin' => true, 'agent' => true, 'technician' => true, 'client' => false],
            'ticket.convertToServiceOrder' => ['admin' => true, 'agent' => true, 'technician' => false, 'client' => false],
            'ticket.delete' => ['admin' => true, 'agent' => false, 'technician' => false, 'client' => false],
            'serviceOrder.create' => ['admin' => true, 'agent' => true, 'technician' => false, 'client' => false],
            'serviceOrder.cancel' => ['admin' => true, 'agent' => true, 'technician' => false, 'client' => false],
            'customer.viewAny' => ['admin' => true, 'agent' => true, 'technician' => false, 'client' => false],
            'customer.create' => ['admin' => true, 'agent' => false, 'technician' => false, 'client' => false],
            'department.viewAny' => ['admin' => true, 'agent' => true, 'technician' => true, 'client' => false],
            'department.update' => ['admin' => true, 'agent' => false, 'technician' => false, 'client' => false],
            'category.viewAny' => ['admin' => true, 'agent' => true, 'technician' => true, 'client' => true],
            'category.create' => ['admin' => true, 'agent' => false, 'technician' => false, 'client' => false],
            'category.update' => ['admin' => true, 'agent' => false, 'technician' => false, 'client' => false],
            'category.delete' => ['admin' => true, 'agent' => false, 'technician' => false, 'client' => false],
            'tag.viewAny' => ['admin' => true, 'agent' => true, 'technician' => true, 'client' => false],
            'tag.create' => ['admin' => true, 'agent' => true, 'technician' => false, 'client' => false],
            'tag.delete' => ['admin' => true, 'agent' => false, 'technician' => false, 'client' => false],
            'sla.viewAny' => ['admin' => true, 'agent' => true, 'technician' => false, 'client' => false],
            'sla.update' => ['admin' => true, 'agent' => false, 'technician' => false, 'client' => false],
        ];

        foreach ($matrix as $ability => $roles) {
            foreach ($roles as $role => $allowed) {
                $cases[$ability . ' as ' . $role] = [$ability, $role, $allowed];
            }
        }

        return $cases;
    }

    #[DataProvider('resourceMatrix')]
    public function testRoleMatrixAllowsAndDeniesActions(string $ability, string $role, bool $allowed): void
    {
        [$resource, $method] = explode('.', $ability);

        $policy = match ($resource) {
            'ticket' => new TicketPolicy(),
            'serviceOrder' => new ServiceOrderPolicy(),
            'customer' => new CustomerPolicy(),
            'department' => new DepartmentPolicy(),
            'sla' => new SlaPolicyPolicy(),
            'category' => new CategoryPolicy(),
            'tag' => new TagPolicy(),
        };

        $subject = match ($resource) {
            'ticket' => $this->ticket(),
            'sla' => new SlaPolicy(),
            'serviceOrder' => $this->serviceOrder(),
            default => $this->model(),
        };
        $arguments = in_array($method, ['viewAny', 'create'], true) ? [] : [$subject];

        $this->assertSame($allowed, $policy->{$method}($this->users[$role], ...$arguments));
    }

    public function testClientSeesOnlyOwnTicketsHappyAndSadPath(): void
    {
        $policy = new TicketPolicy();
        $client = $this->users['client'];

        $this->assertTrue($policy->view($client, $this->ticket(['requester_id' => $client->id])));
        $this->assertFalse($policy->view($client, $this->ticket(['requester_id' => $client->id + 100])));
        $this->assertFalse($policy->view($client, $this->ticket(['requester_id' => null])));
        $this->assertTrue($policy->viewAny($client));
    }

    public function testClientCannotReplyPublicOnSomeoneElsesTicket(): void
    {
        $policy = new TicketPolicy();
        $client = $this->users['client'];

        $this->assertTrue($policy->replyPublic($client, $this->ticket(['requester_id' => $client->id])));
        $this->assertFalse($policy->replyPublic($client, $this->ticket(['requester_id' => $client->id + 100])));
        $this->assertTrue($policy->replyPublic($this->users['agent'], $this->ticket(['requester_id' => 999])));
        $this->assertFalse($policy->replyPublic($this->users['technician'], $this->ticket(['requester_id' => 999])));
    }

    public function testAgentAndAdminSeeAnyTicket(): void
    {
        $policy = new TicketPolicy();
        $ticket = $this->ticket(['requester_id' => 999]);

        $this->assertTrue($policy->view($this->users['admin'], $ticket));
        $this->assertTrue($policy->view($this->users['agent'], $ticket));
        $this->assertFalse($policy->view($this->users['technician'], $ticket));
    }

    public function testTechnicianSeesAndExecutesOnlyAssignedServiceOrders(): void
    {
        $policy = new ServiceOrderPolicy();
        $technician = $this->users['technician'];
        $assigned = $this->serviceOrder(['technician_id' => $technician->id]);
        $other = $this->serviceOrder(['technician_id' => $technician->id + 100]);

        $this->assertTrue($policy->view($technician, $assigned));
        $this->assertTrue($policy->execute($technician, $assigned));
        $this->assertFalse($policy->view($technician, $other));
        $this->assertFalse($policy->execute($technician, $other));
    }

    public function testClientSeesOnlyOwnServiceOrdersAndCannotExecute(): void
    {
        $policy = new ServiceOrderPolicy();
        $client = $this->users['client'];
        $own = $this->serviceOrder(['requester_id' => $client->id, 'technician_id' => $client->id]);

        $this->assertTrue($policy->view($client, $own));
        $this->assertFalse($policy->view($client, $this->serviceOrder(['requester_id' => $client->id + 100])));
        $this->assertFalse($policy->execute($client, $own));
    }

    public function testAgentCannotExecuteServiceOrders(): void
    {
        $policy = new ServiceOrderPolicy();
        $agent = $this->users['agent'];

        $this->assertTrue($policy->view($agent, $this->serviceOrder(['technician_id' => 999])));
        $this->assertFalse($policy->execute($agent, $this->serviceOrder(['technician_id' => $agent->id])));
    }

    public function testEveryRoleHasExactlyItsPermissionsAndNothingElse(): void
    {
        foreach (UserRole::cases() as $role) {
            $expected = array_map(static fn ($permission): string => $permission->value, $role->permissions());
            $actual = $this->users[$role->value]->getAllPermissions()->pluck('name')->all();

            sort($expected);
            sort($actual);

            $this->assertSame($expected, $actual, 'Permissions mismatch for ' . $role->value);
        }
    }
}
