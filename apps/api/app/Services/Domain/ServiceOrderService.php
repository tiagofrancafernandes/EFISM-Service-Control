<?php

declare(strict_types=1);

namespace App\Services\Domain;

use App\Enums\ServiceOrderStatus;
use App\Enums\TenantPermission;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\ServiceOrder;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

if (!class_exists(ServiceOrderService::class)) {
    /**
     * Lists and drives the lifecycle of the service orders of the current tenant schema.
     *
     * Rule for the ticket when an order completes: if it was the last active order of the ticket, an open,
     * in progress or waiting ticket is moved to `resolved` (status change on the timeline). A ticket that is
     * already resolved or closed is left alone. Starting an order moves an open or waiting ticket to
     * `in_progress`. Cancelling an order never changes the ticket.
     */
    final class ServiceOrderService
    {
        public const DEFAULT_PER_PAGE = 15;

        public const MAX_PER_PAGE = 100;

        public const RELATIONS = ['ticket:id,code,protocol,title,status', 'customer', 'department:id,name', 'technician:id,name', 'creator:id,name'];

        /**
         * Same visibility as the policy: admins see everything, other staff the orders of their departments
         * (and orders without department), technicians the orders assigned to them, clients their own orders.
         *
         * @return Builder<ServiceOrder>
         */
        public static function visibleTo(User $viewer): Builder
        {
            $query = ServiceOrder::query();

            if ($viewer->checkPermissionTo(TenantPermission::SERVICE_ORDERS_VIEW_ANY->value)) {
                return static::scopeToDepartments($query, $viewer);
            }

            if ($viewer->checkPermissionTo(TenantPermission::SERVICE_ORDERS_VIEW_ASSIGNED->value)) {
                return $query->where('technician_id', $viewer->getKey());
            }

            if ($viewer->checkPermissionTo(TenantPermission::SERVICE_ORDERS_VIEW_OWN->value)) {
                return $query->where('requester_id', $viewer->getKey());
            }

            return $query->whereRaw('1 = 0');
        }

        /**
         * @param array<string, mixed> $filters status (string|list), ticket_id, technician_id, scheduled_from, scheduled_to, search
         *
         * @return LengthAwarePaginator<int, ServiceOrder>
         */
        public static function paginate(User $viewer, array $filters, int $perPage = self::DEFAULT_PER_PAGE): LengthAwarePaginator
        {
            $query = static::visibleTo($viewer)->with(static::RELATIONS);

            static::applyFilters($query, $filters);

            $query->orderByDesc('created_at')->orderByDesc('id');

            return $query->paginate(min(max($perPage, 1), static::MAX_PER_PAGE));
        }

        /**
         * Only users with the technician role can be assigned to an order.
         *
         * @throws ValidationException
         */
        public static function resolveTechnician(int $technicianId): User
        {
            $technician = User::query()->find($technicianId);

            if ($technician === null || !$technician->hasRole(UserRole::TECHNICIAN->value)) {
                throw ValidationException::withMessages([
                    'technician_id' => ['The selected user is not a technician of this workspace.'],
                ]);
            }

            return $technician;
        }

        /**
         * @throws ValidationException
         */
        public static function parseSchedule(mixed $value): CarbonInterface
        {
            try {
                $moment = $value instanceof CarbonInterface ? $value->copy() : Carbon::parse((string) $value);
            } catch (Throwable) {
                throw ValidationException::withMessages([
                    'scheduled_for' => ['The scheduled date is invalid.'],
                ]);
            }

            if ($moment->utc()->isPast()) {
                throw ValidationException::withMessages([
                    'scheduled_for' => ['The scheduled date must be in the future.'],
                ]);
            }

            return $moment->utc();
        }

        /**
         * Assigns a technician and, when a date is given, schedules the visit.
         *
         * @throws ValidationException
         * @throws Throwable
         */
        public static function schedule(ServiceOrder $order, int $technicianId, mixed $scheduledFor): ServiceOrder
        {
            $technician = static::resolveTechnician($technicianId);
            $moment = $scheduledFor === null ? null : static::parseSchedule($scheduledFor);

            return DB::transaction(static function () use ($order, $technician, $moment): ServiceOrder {
                $locked = static::lock($order);

                static::guardEditable($locked, 'scheduled');

                $locked->technician_id = $technician->getKey();

                if ($moment !== null) {
                    $locked->scheduled_for = $moment;
                    $locked->status = ServiceOrderStatus::SCHEDULED;
                }

                $locked->save();

                return $locked->load(static::RELATIONS);
            });
        }

        /**
         * @throws ValidationException
         * @throws Throwable
         */
        public static function start(ServiceOrder $order, User $actor): ServiceOrder
        {
            return DB::transaction(static function () use ($order, $actor): ServiceOrder {
                $locked = static::lock($order);

                ServiceOrderExecutionService::guardNotCompleted($locked);
                static::guardTransition($locked, ServiceOrderStatus::IN_PROGRESS);

                $locked->status = ServiceOrderStatus::IN_PROGRESS;
                $locked->started_at = now()->utc();
                $locked->save();

                TicketTimelineService::recordOsStarted($locked->ticket()->firstOrFail(), $actor, [
                    'service_order_id' => $locked->getKey(),
                    'code' => $locked->code,
                ]);

                static::moveTicketToInProgress($locked, $actor);

                return $locked->load(static::RELATIONS);
            });
        }

        /**
         * Completes an order in progress. `technical_report` and `checklist` sent here are saved first (the same
         * as a draft); the technical report, the client signature and the required checklist items are mandatory.
         * The PDF is generated inside the transaction, so a failure leaves the order in progress and no file behind.
         *
         * @param array<string, mixed> $data technical_report, checklist (both optional)
         *
         * @throws ValidationException
         * @throws Throwable
         */
        public static function complete(ServiceOrder $order, User $actor, array $data = []): ServiceOrder
        {
            $writtenPath = null;

            try {
                return DB::transaction(static function () use ($order, $actor, $data, &$writtenPath): ServiceOrder {
                    $locked = static::lock($order);

                    ServiceOrderExecutionService::guardInProgress($locked);
                    ServiceOrderExecutionService::applyDraft($locked, $data);
                    ServiceOrderExecutionService::guardReadyToComplete($locked);

                    $locked->status = ServiceOrderStatus::COMPLETED;
                    $locked->completed_at = now()->utc();

                    $writtenPath = ServiceOrderPdfService::generate($locked);

                    $locked->save();

                    $ticket = $locked->ticket()->firstOrFail();

                    TicketTimelineService::recordOsCompleted($ticket, $actor, [
                        'service_order_id' => $locked->getKey(),
                        'code' => $locked->code,
                    ]);

                    static::resolveTicketWhenLastOrderEnds($locked, $actor);

                    return $locked->load(static::RELATIONS);
                });
            } catch (Throwable $exception) {
                ServiceOrderExecutionService::discardFile($writtenPath);

                throw $exception;
            }
        }

        /**
         * @throws ValidationException
         * @throws Throwable
         */
        public static function cancel(ServiceOrder $order, User $actor, string $reason): ServiceOrder
        {
            return DB::transaction(static function () use ($order, $actor, $reason): ServiceOrder {
                $locked = static::lock($order);

                static::guardTransition($locked, ServiceOrderStatus::CANCELLED);

                $locked->status = ServiceOrderStatus::CANCELLED;
                $locked->cancelled_at = now()->utc();
                $locked->cancellation_reason = $reason;
                $locked->save();

                TicketTimelineService::recordOsCancelled($locked->ticket()->firstOrFail(), $actor, [
                    'service_order_id' => $locked->getKey(),
                    'code' => $locked->code,
                    'reason' => $reason,
                ]);

                return $locked->load(static::RELATIONS);
            });
        }

        private static function lock(ServiceOrder $order): ServiceOrder
        {
            return ServiceOrder::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();
        }

        /**
         * @throws ValidationException
         */
        private static function guardTransition(ServiceOrder $order, ServiceOrderStatus $target): void
        {
            if ($order->status->canTransitionTo($target)) {
                return;
            }

            throw ValidationException::withMessages([
                'status' => ['A service order cannot move from ' . $order->status->value . ' to ' . $target->value . '.'],
            ]);
        }

        /**
         * Assignment and scheduling are only allowed while the order is pending or scheduled.
         *
         * @throws ValidationException
         */
        private static function guardEditable(ServiceOrder $order, string $action): void
        {
            if (in_array($order->status, [ServiceOrderStatus::PENDING, ServiceOrderStatus::SCHEDULED], true)) {
                return;
            }

            throw ValidationException::withMessages([
                'status' => ['A ' . $order->status->value . ' service order cannot be ' . $action . '.'],
            ]);
        }

        private static function moveTicketToInProgress(ServiceOrder $order, User $actor): void
        {
            $ticket = $order->ticket()->firstOrFail();

            if ($ticket->status !== TicketStatus::OPEN && !$ticket->status->isWaiting()) {
                return;
            }

            TicketStatusTransitionService::transition($ticket, TicketStatus::IN_PROGRESS, $actor);
        }

        private static function resolveTicketWhenLastOrderEnds(ServiceOrder $order, User $actor): void
        {
            $hasOtherActive = ServiceOrder::query()
                ->where('ticket_id', $order->ticket_id)
                ->where('id', '!=', $order->getKey())
                ->whereIn('status', ServiceOrderStatus::activeValues())
                ->exists();

            if ($hasOtherActive) {
                return;
            }

            $ticket = $order->ticket()->firstOrFail();

            if (!$ticket->status->canTransitionTo(TicketStatus::RESOLVED)) {
                return;
            }

            TicketStatusTransitionService::transition($ticket, TicketStatus::RESOLVED, $actor);
        }

        /**
         * @param Builder<ServiceOrder> $query
         *
         * @return Builder<ServiceOrder>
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
         * @param Builder<ServiceOrder> $query
         * @param array<string, mixed> $filters
         */
        private static function applyFilters(Builder $query, array $filters): void
        {
            $statuses = static::toList($filters['status'] ?? null);

            if ($statuses !== []) {
                $query->whereIn('status', $statuses);
            }

            foreach (['ticket_id', 'technician_id', 'customer_id'] as $column) {
                if (isset($filters[$column])) {
                    $query->where($column, (int) $filters[$column]);
                }
            }

            if (isset($filters['scheduled_from'])) {
                $query->where('scheduled_for', '>=', Carbon::parse((string) $filters['scheduled_from'])->utc());
            }

            if (isset($filters['scheduled_to'])) {
                $query->where('scheduled_for', '<=', Carbon::parse((string) $filters['scheduled_to'])->utc());
            }

            $search = trim((string) ($filters['search'] ?? ''));

            if ($search === '') {
                return;
            }

            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';

            $query->where(static function (Builder $builder) use ($like): void {
                $builder->where('code', 'ilike', $like)
                    ->orWhere('protocol', 'ilike', $like)
                    ->orWhere('title', 'ilike', $like);
            });
        }

        /**
         * @return list<string>
         */
        private static function toList(mixed $value): array
        {
            if ($value === null || $value === '' || $value === []) {
                return [];
            }

            $list = is_array($value) ? $value : explode(',', (string) $value);

            return array_values(array_filter(array_map(static fn (mixed $item): string => trim((string) $item), $list)));
        }
    }
}
