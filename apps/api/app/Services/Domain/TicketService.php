<?php

declare(strict_types=1);

namespace App\Services\Domain;

use App\Enums\TenantPermission;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Events\TicketOpened;
use App\Models\Attachment;
use App\Models\Ticket;
use App\Models\TicketTimeline;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Tags\Tag;

if (!class_exists(TicketService::class)) {
    /**
     * Opens, lists and edits the tickets of the current tenant schema.
     */
    final class TicketService
    {
        public const DEFAULT_PER_PAGE = 15;

        public const MAX_PER_PAGE = 100;

        public const SORTABLE_COLUMNS = ['created_at', 'updated_at', 'priority', 'status'];

        /**
         * @param array<string, mixed> $filters
         *
         * @return LengthAwarePaginator<int, Ticket>
         */
        public static function paginate(User $viewer, array $filters, int $perPage = self::DEFAULT_PER_PAGE): LengthAwarePaginator
        {
            $query = static::visibleTo($viewer)
                ->with(['department', 'category', 'customer', 'requester', 'assignee', 'tags', 'slaPolicy']);

            static::applyFilters($query, $viewer, $filters);
            static::applySorting($query, (string) ($filters['sort'] ?? '-created_at'));

            return $query->paginate(min(max($perPage, 1), static::MAX_PER_PAGE));
        }

        /**
         * Same visibility rules as the ticket policy: admins see everything, other staff the tickets of their
         * departments (and unrouted tickets), clients only the tickets they requested.
         *
         * @return Builder<Ticket>
         */
        public static function visibleTo(User $viewer): Builder
        {
            $query = Ticket::query();

            if ($viewer->checkPermissionTo(TenantPermission::TICKETS_VIEW_ANY->value)) {
                return static::scopeToDepartments($query, $viewer);
            }

            if ($viewer->checkPermissionTo(TenantPermission::TICKETS_VIEW_OWN->value)) {
                return $query->where('requester_id', $viewer->getKey());
            }

            return $query->whereRaw('1 = 0');
        }

        /**
         * @param array<string, mixed> $data title, description, customer_id, priority, department_id, category_id,
         *                                   requester_id, assignee_id, sla_policy_id, tags
         *
         * @throws AuthorizationException
         * @throws ValidationException
         */
        public static function open(User $actor, array $data): Ticket
        {
            $data = static::resolveOwnership($actor, $data);
            $departmentId = static::resolveDepartmentId($actor, $data['department_id'] ?? null);
            $assignee = static::resolveAssignee($actor, $data['assignee_id'] ?? null);

            static::guardRequester($data);

            $ticket = DB::transaction(static function () use ($actor, $data, $departmentId, $assignee): Ticket {
                $ticket = Ticket::query()->create([
                    'protocol' => TicketProtocolService::nextProtocol(),
                    'code' => TicketProtocolService::nextCode(),
                    'public_token' => Str::random(40),
                    'title' => $data['title'],
                    'description' => $data['description'],
                    'status' => TicketStatus::OPEN,
                    'priority' => $data['priority'] ?? TicketPriority::MEDIUM,
                    'department_id' => $departmentId,
                    'category_id' => $data['category_id'] ?? null,
                    'customer_id' => $data['customer_id'],
                    'requester_id' => $data['requester_id'] ?? null,
                    'sla_policy_id' => $data['sla_policy_id'] ?? null,
                ]);

                static::syncTags($ticket, $data['tags'] ?? null);

                if ($assignee !== null) {
                    TicketAssignmentService::assign($ticket, $assignee, $actor);
                }

                return $ticket;
            });

            event(new TicketOpened($ticket, $actor));

            return $ticket->refresh();
        }

        /**
         * @param array<string, mixed> $data title, description, priority, department_id, category_id, tags
         *
         * @throws AuthorizationException
         * @throws ValidationException
         */
        public static function update(Ticket $ticket, User $actor, array $data): Ticket
        {
            if ($ticket->status->isFinal()) {
                throw ValidationException::withMessages([
                    'ticket' => ['A closed ticket cannot be edited.'],
                ]);
            }

            $changesDepartment = array_key_exists('department_id', $data)
                && (int) $data['department_id'] !== (int) $ticket->department_id;

            if ($changesDepartment) {
                static::guardDepartmentMembership($actor, (int) $data['department_id']);
            }

            DB::transaction(static function () use ($ticket, $actor, $data, $changesDepartment): void {
                $ticket->fill(array_intersect_key($data, array_flip([
                    'title',
                    'description',
                    'priority',
                    'department_id',
                    'category_id',
                ])));

                $changesPriority = $ticket->isDirty('priority');

                $ticket->save();

                static::syncTags($ticket, $data['tags'] ?? null);

                if ($changesDepartment) {
                    static::dropAssigneeOutsideDepartment($ticket, $actor);
                }

                if ($changesPriority) {
                    SlaEnrollmentService::reevaluate($ticket);
                }
            });

            return $ticket->refresh();
        }

        public static function delete(Ticket $ticket): void
        {
            // Timeline entries are removed by the database cascade; their files must be removed here.
            $entryIds = $ticket->timeline()->pluck('id')->all();

            Attachment::query()
                ->where('attachable_type', (new TicketTimeline())->getMorphClass())
                ->whereIn('attachable_id', $entryIds)
                ->get()
                ->each(static function (Attachment $attachment): void {
                    AttachmentService::delete($attachment);
                });

            $ticket->delete();
        }

        /**
         * @param array<string, mixed> $filters
         * @param Builder<Ticket> $query
         */
        private static function applyFilters(Builder $query, User $viewer, array $filters): void
        {
            static::applyListFilter($query, 'status', $filters['status'] ?? null);
            static::applyListFilter($query, 'priority', $filters['priority'] ?? null);
            static::applyListFilter($query, 'department_id', $filters['department_id'] ?? null);

            foreach (['customer_id', 'category_id', 'requester_id', 'assignee_id'] as $column) {
                if (isset($filters[$column])) {
                    $query->where($column, (int) $filters[$column]);
                }
            }

            if (!empty($filters['unassigned'])) {
                $query->whereNull('assignee_id');
            }

            if (!empty($filters['mine'])) {
                $query->where('assignee_id', $viewer->getKey());
            }

            if (isset($filters['created_from'])) {
                $query->where('created_at', '>=', $filters['created_from']);
            }

            if (isset($filters['created_to'])) {
                $query->where('created_at', '<=', $filters['created_to']);
            }

            static::applyTagFilter($query, $filters['tag'] ?? null);
            static::applySearch($query, (string) ($filters['search'] ?? ''));
        }

        /**
         * @param Builder<Ticket> $query
         */
        private static function applyListFilter(Builder $query, string $column, mixed $values): void
        {
            if ($values === null || $values === '' || $values === []) {
                return;
            }

            $list = is_array($values) ? $values : explode(',', (string) $values);

            $query->whereIn($column, array_map('trim', array_map('strval', $list)));
        }

        /**
         * @param Builder<Ticket> $query
         */
        private static function applyTagFilter(Builder $query, mixed $tags): void
        {
            if ($tags === null || $tags === '' || $tags === []) {
                return;
            }

            $names = is_array($tags) ? $tags : explode(',', (string) $tags);
            $column = $query->getQuery()->getGrammar()->wrap('tags.name->' . Tag::getLocale());

            foreach ($names as $name) {
                $query->whereHas('tags', static function (Builder $tagQuery) use ($column, $name): void {
                    $tagQuery->whereRaw('lower(' . $column . ') = ?', [mb_strtolower(trim((string) $name))]);
                });
            }
        }

        /**
         * @param Builder<Ticket> $query
         */
        private static function applySearch(Builder $query, string $search): void
        {
            $search = trim($search);

            if ($search === '') {
                return;
            }

            $term = '%' . addcslashes($search, '%_\\') . '%';

            $query->where(static function (Builder $builder) use ($term): void {
                $builder->where('protocol', 'ilike', $term)
                    ->orWhere('code', 'ilike', $term)
                    ->orWhere('title', 'ilike', $term);
            });
        }

        /**
         * @param Builder<Ticket> $query
         */
        private static function applySorting(Builder $query, string $sort): void
        {
            $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
            $column = ltrim($sort, '-');

            if (!in_array($column, static::SORTABLE_COLUMNS, true)) {
                $column = 'created_at';
                $direction = 'desc';
            }

            $query->orderBy($column, $direction)->orderBy('id', $direction);
        }

        /**
         * @param Builder<Ticket> $query
         *
         * @return Builder<Ticket>
         */
        private static function scopeToDepartments(Builder $query, User $viewer): Builder
        {
            if ($viewer->checkPermissionTo(TenantPermission::DEPARTMENTS_MANAGE->value)) {
                return $query;
            }

            return $query->where(static function (Builder $builder) use ($viewer): void {
                $builder->whereNull('department_id')
                    ->orWhereIn('department_id', $viewer->departments()->select('departments.id'));
            });
        }

        /**
         * Clients always open tickets for their own customer and as themselves; staff choose the customer.
         *
         * @param array<string, mixed> $data
         *
         * @return array<string, mixed>
         *
         * @throws AuthorizationException
         */
        private static function resolveOwnership(User $actor, array $data): array
        {
            if (static::isStaff($actor)) {
                static::guardCustomerInformed($data);

                return $data;
            }

            if ($actor->customer_id === null) {
                throw new AuthorizationException('Your account is not linked to a customer.');
            }

            $informedCustomerId = $data['customer_id'] ?? $actor->customer_id;

            if ((int) $informedCustomerId !== (int) $actor->customer_id) {
                throw new AuthorizationException('You can only open tickets for your own customer.');
            }

            if (!empty($data['assignee_id']) || !empty($data['tags']) || !empty($data['sla_policy_id'])) {
                throw new AuthorizationException('Only staff can assign, tag or choose the SLA of tickets.');
            }

            if (isset($data['requester_id']) && (int) $data['requester_id'] !== (int) $actor->getKey()) {
                throw new AuthorizationException('You can only open tickets as yourself.');
            }

            $data['customer_id'] = $actor->customer_id;
            $data['requester_id'] = $actor->getKey();

            return $data;
        }

        /**
         * @param array<string, mixed> $data
         *
         * @throws ValidationException
         */
        private static function guardCustomerInformed(array $data): void
        {
            if (!empty($data['customer_id'])) {
                return;
            }

            throw ValidationException::withMessages([
                'customer_id' => ['The customer id field is required.'],
            ]);
        }

        /**
         * Uses the informed department or falls back to the tenant default one (possibly none).
         *
         * @throws AuthorizationException
         */
        private static function resolveDepartmentId(User $actor, mixed $departmentId): ?int
        {
            if ($departmentId === null) {
                return DepartmentService::defaultDepartment()?->getKey();
            }

            if (static::isStaff($actor)) {
                static::guardDepartmentMembership($actor, (int) $departmentId);
            }

            return (int) $departmentId;
        }

        /**
         * @throws AuthorizationException
         */
        private static function guardDepartmentMembership(User $actor, int $departmentId): void
        {
            if ($actor->checkPermissionTo(TenantPermission::DEPARTMENTS_MANAGE->value)) {
                return;
            }

            if ($actor->belongsToDepartment($departmentId)) {
                return;
            }

            throw new AuthorizationException('You do not belong to the informed department.');
        }

        /**
         * @throws AuthorizationException
         */
        private static function resolveAssignee(User $actor, mixed $assigneeId): ?User
        {
            if ($assigneeId === null) {
                return null;
            }

            if (!$actor->checkPermissionTo(TenantPermission::TICKETS_ASSIGN->value)) {
                throw new AuthorizationException('You are not allowed to assign tickets.');
            }

            return User::query()->findOrFail((int) $assigneeId);
        }

        /**
         * The requester must be a client user of the ticket's customer.
         *
         * @param array<string, mixed> $data
         *
         * @throws ValidationException
         */
        private static function guardRequester(array $data): void
        {
            if (empty($data['requester_id'])) {
                return;
            }

            $requester = User::query()->find((int) $data['requester_id']);

            if ($requester !== null && (int) $requester->customer_id === (int) $data['customer_id']) {
                return;
            }

            throw ValidationException::withMessages([
                'requester_id' => ['The requester must be a user of the ticket customer.'],
            ]);
        }

        /**
         * After a department change the assignee may no longer belong to the new queue.
         */
        private static function dropAssigneeOutsideDepartment(Ticket $ticket, User $actor): void
        {
            $assignee = $ticket->assignee;

            if ($assignee === null) {
                return;
            }

            if (TicketAssignmentService::canBeAssigned($ticket, $assignee)) {
                return;
            }

            TicketAssignmentService::assign($ticket, null, $actor);
        }

        /**
         * Replaces the tags of the ticket (case-insensitive reuse of existing tags). `null` keeps them.
         *
         * @param list<string>|null $names
         */
        private static function syncTags(Ticket $ticket, ?array $names): void
        {
            if ($names === null) {
                return;
            }

            $tags = [];

            foreach ($names as $name) {
                $tags[] = TagService::findByName((string) $name) ?? Tag::findOrCreate(trim((string) $name));
            }

            $ticket->syncTags($tags);
        }

        private static function isStaff(User $user): bool
        {
            return $user->checkPermissionTo(TenantPermission::TICKETS_VIEW_ANY->value);
        }
    }
}
