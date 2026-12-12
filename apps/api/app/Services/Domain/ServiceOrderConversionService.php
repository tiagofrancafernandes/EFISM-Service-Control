<?php

declare(strict_types=1);

namespace App\Services\Domain;

use App\Enums\ServiceOrderStatus;
use App\Enums\TicketStatus;
use App\Models\Customer;
use App\Models\ServiceOrder;
use App\Models\Ticket;
use App\Models\TicketTimeline;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

if (!class_exists(ServiceOrderConversionService::class)) {
    /**
     * Converts a ticket into a service order in a single transaction: the order, its code and the
     * `os_converted` timeline entry are created together or not at all.
     *
     * Rule: a ticket has at most one active order (pending, scheduled or in progress). A second one is
     * accepted only with a written justification (e.g. a follow-up visit while the first one is still open),
     * which is stored on the order and written on the ticket timeline.
     */
    final class ServiceOrderConversionService
    {
        /**
         * Upper bound of the timeline entries copied into the order as its inherited history.
         */
        public const HISTORY_LIMIT = 100;

        /**
         * @param array<string, mixed> $data justification, technician_id, scheduled_for (CarbonInterface|string)
         *
         * @throws ValidationException
         * @throws Throwable
         */
        public static function fromTicket(Ticket $ticket, User $actor, array $data = []): ServiceOrder
        {
            $technician = static::resolveTechnician($data);
            $scheduledFor = static::resolveSchedule($data, $technician);
            $justification = static::resolveJustification($data);

            return DB::transaction(static function () use ($ticket, $actor, $technician, $scheduledFor, $justification): ServiceOrder {
                // The row lock serializes concurrent conversions of the same ticket (duplicate check below).
                $locked = Ticket::query()->whereKey($ticket->getKey())->lockForUpdate()->firstOrFail();

                static::guardConvertible($locked);
                static::guardNoActiveOrder($locked, $justification);

                $order = ServiceOrder::query()->create([
                    'code' => ServiceOrderCodeService::nextCode(),
                    'protocol' => $locked->protocol,
                    'ticket_id' => $locked->getKey(),
                    'customer_id' => $locked->customer_id,
                    'department_id' => $locked->department_id,
                    'requester_id' => $locked->requester_id,
                    'technician_id' => $technician?->getKey(),
                    'created_by' => $actor->getKey(),
                    'status' => $scheduledFor === null ? ServiceOrderStatus::PENDING : ServiceOrderStatus::SCHEDULED,
                    'title' => $locked->title,
                    'description' => $locked->description,
                    'address' => static::composeAddress($locked->customer),
                    'ticket_history' => static::snapshotHistory($locked),
                    'conversion_justification' => $justification,
                    'scheduled_for' => $scheduledFor,
                ]);

                TicketTimelineService::recordOsConverted($locked, $actor, [
                    'service_order_id' => $order->getKey(),
                    'code' => $order->code,
                    'technician_id' => $order->technician_id,
                    'scheduled_for' => $scheduledFor?->copy()->utc()->toIso8601String(),
                    'justification' => $justification,
                ]);

                return $order->load(ServiceOrderService::RELATIONS);
            });
        }

        /**
         * @param array<string, mixed> $data
         *
         * @throws ValidationException
         */
        private static function resolveTechnician(array $data): ?User
        {
            $technicianId = $data['technician_id'] ?? null;

            if ($technicianId === null) {
                return null;
            }

            return ServiceOrderService::resolveTechnician((int) $technicianId);
        }

        /**
         * @param array<string, mixed> $data
         *
         * @throws ValidationException
         */
        private static function resolveSchedule(array $data, ?User $technician): ?CarbonInterface
        {
            $scheduledFor = $data['scheduled_for'] ?? null;

            if ($scheduledFor === null) {
                return null;
            }

            if ($technician === null) {
                throw ValidationException::withMessages([
                    'technician_id' => ['A technician is required to schedule the service order.'],
                ]);
            }

            return ServiceOrderService::parseSchedule($scheduledFor);
        }

        /**
         * @param array<string, mixed> $data
         */
        private static function resolveJustification(array $data): ?string
        {
            $justification = trim((string) ($data['justification'] ?? ''));

            if ($justification === '') {
                return null;
            }

            return $justification;
        }

        /**
         * @throws ValidationException
         */
        private static function guardConvertible(Ticket $ticket): void
        {
            if (!$ticket->status->isFinal() && $ticket->status !== TicketStatus::RESOLVED) {
                return;
            }

            throw ValidationException::withMessages([
                'ticket' => ['A ' . $ticket->status->value . ' ticket cannot be converted into a service order.'],
            ]);
        }

        /**
         * @throws ValidationException
         */
        private static function guardNoActiveOrder(Ticket $ticket, ?string $justification): void
        {
            $hasActiveOrder = ServiceOrder::query()
                ->where('ticket_id', $ticket->getKey())
                ->whereIn('status', ServiceOrderStatus::activeValues())
                ->exists();

            if (!$hasActiveOrder) {
                return;
            }

            if ($justification !== null) {
                return;
            }

            throw ValidationException::withMessages([
                'justification' => ['The ticket already has an active service order; a justification is required to open another one.'],
            ]);
        }

        private static function composeAddress(?Customer $customer): ?string
        {
            if ($customer === null) {
                return null;
            }

            $street = trim(implode(', ', array_filter([
                (string) $customer->address_street,
                (string) $customer->address_number,
            ], static fn (string $part): bool => $part !== '')));

            $cityState = trim(implode('/', array_filter([
                (string) $customer->address_city,
                (string) $customer->address_state,
            ], static fn (string $part): bool => $part !== '')));

            $parts = array_filter([
                $street,
                (string) $customer->address_complement,
                (string) $customer->address_district,
                $cityState,
                (string) $customer->address_zipcode,
            ], static fn (string $part): bool => trim($part) !== '');

            if ($parts === []) {
                return null;
            }

            return implode(' - ', $parts);
        }

        /**
         * Copy of the ticket history at conversion time (oldest first), so the technician reads it on the order.
         *
         * @return list<array<string, mixed>>
         */
        private static function snapshotHistory(Ticket $ticket): array
        {
            return TicketTimeline::query()
                ->where('ticket_id', $ticket->getKey())
                ->with('author:id,name')
                ->orderBy('created_at')
                ->orderBy('id')
                ->limit(static::HISTORY_LIMIT)
                ->get()
                ->map(static fn (TicketTimeline $entry): array => [
                    'type' => $entry->type->value,
                    'is_internal' => $entry->is_internal,
                    'content' => $entry->content,
                    'author' => $entry->author?->name,
                    'created_at' => $entry->created_at?->toIso8601String(),
                ])
                ->values()
                ->all();
        }
    }
}
