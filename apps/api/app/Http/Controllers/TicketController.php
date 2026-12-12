<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Http\Requests\TicketRequest;
use App\Http\Resources\TicketResource;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Domain\TicketAssignmentService;
use App\Services\Domain\TicketService;
use App\Services\Domain\TicketStatusTransitionService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class TicketController extends Controller
{
    use AuthorizesRequests;

    private const RELATIONS = ['department', 'category', 'customer', 'requester', 'assignee', 'tags', 'slaPolicy'];

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Ticket::class);

        $filters = $request->validate([
            'status' => ['sometimes', 'nullable'],
            'status.*' => ['string', Rule::enum(TicketStatus::class)],
            'priority' => ['sometimes', 'nullable'],
            'priority.*' => ['string', Rule::enum(TicketPriority::class)],
            'department_id' => ['sometimes', 'nullable'],
            'department_id.*' => ['integer'],
            'assignee_id' => ['sometimes', 'integer'],
            'customer_id' => ['sometimes', 'integer'],
            'category_id' => ['sometimes', 'integer'],
            'requester_id' => ['sometimes', 'integer'],
            'unassigned' => ['sometimes', 'boolean'],
            'mine' => ['sometimes', 'boolean'],
            'tag' => ['sometimes', 'nullable'],
            'tag.*' => ['string', 'max:100'],
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'created_from' => ['sometimes', 'date'],
            'created_to' => ['sometimes', 'date'],
            'sort' => ['sometimes', 'string', 'max:30'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:' . TicketService::MAX_PER_PAGE],
        ]);

        $this->validateCsvFilter($request, 'status', TicketStatus::values());
        $this->validateCsvFilter($request, 'priority', TicketPriority::values());
        $this->validateCsvFilter($request, 'department_id', null);

        /** @var User $user */
        $user = $request->user();

        $filters['unassigned'] = $request->boolean('unassigned');
        $filters['mine'] = $request->boolean('mine');

        $tickets = TicketService::paginate(
            $user,
            $filters,
            (int) $request->input('per_page', TicketService::DEFAULT_PER_PAGE),
        );

        return TicketResource::collection($tickets);
    }

    public function store(TicketRequest $request): JsonResponse
    {
        $this->authorize('create', Ticket::class);

        /** @var User $user */
        $user = $request->user();

        $ticket = TicketService::open($user, $request->validated());

        return (new TicketResource($ticket->load(static::RELATIONS)))->response()->setStatusCode(201);
    }

    public function show(Ticket $ticket): TicketResource
    {
        $this->authorize('view', $ticket);

        return new TicketResource($ticket->load(static::RELATIONS));
    }

    public function update(TicketRequest $request, Ticket $ticket): TicketResource
    {
        $this->authorize('update', $ticket);

        /** @var User $user */
        $user = $request->user();

        $ticket = TicketService::update($ticket, $user, $request->validated());

        return new TicketResource($ticket->load(static::RELATIONS));
    }

    public function destroy(Ticket $ticket): JsonResponse
    {
        $this->authorize('delete', $ticket);

        TicketService::delete($ticket);

        return response()->json(['message' => 'Ticket deleted.']);
    }

    public function changeStatus(Request $request, Ticket $ticket): TicketResource
    {
        $this->authorize('update', $ticket);

        $validated = $request->validate([
            'status' => ['required', 'string', Rule::enum(TicketStatus::class)],
        ]);

        /** @var User $user */
        $user = $request->user();

        $ticket = TicketStatusTransitionService::transition(
            $ticket,
            TicketStatus::from((string) $validated['status']),
            $user,
        );

        return new TicketResource($ticket->load(static::RELATIONS));
    }

    public function assign(Request $request, Ticket $ticket): TicketResource
    {
        $this->authorize('assign', $ticket);

        $validated = $request->validate([
            'assignee_id' => ['present', 'nullable', 'integer', Rule::exists('users', 'id')],
        ]);

        /** @var User $user */
        $user = $request->user();

        $assignee = null;

        if ($validated['assignee_id'] !== null) {
            $assignee = User::query()->findOrFail((int) $validated['assignee_id']);
        }

        $ticket = TicketAssignmentService::assign($ticket, $assignee, $user);

        return new TicketResource($ticket->load(static::RELATIONS));
    }

    /**
     * `status` and `priority` also accept a comma separated list (`?status=open,in_progress`).
     *
     * @param list<string>|null $allowed Accepted values; `null` means integer ids
     */
    private function validateCsvFilter(Request $request, string $key, ?array $allowed): void
    {
        $value = $request->input($key);

        if (!is_string($value) || $value === '') {
            return;
        }

        $request->validate([
            $key => [static function (string $attribute, mixed $given, \Closure $fail) use ($allowed): void {
                foreach (explode(',', (string) $given) as $item) {
                    $item = trim($item);
                    $isValid = $allowed === null ? ctype_digit($item) : in_array($item, $allowed, true);

                    if (!$isValid) {
                        $fail('The selected ' . $attribute . ' is invalid.');
                    }
                }
            }],
        ]);
    }
}
