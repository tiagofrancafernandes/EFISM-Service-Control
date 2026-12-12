<?php

declare(strict_types=1);

namespace App\Services\Domain;

use App\Enums\ServiceChannel;
use App\Models\ServiceRecord;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

if (!class_exists(ServiceRecordService::class)) {
    /**
     * Registry of the services (atendimentos) performed on a ticket: channel, time spent and summary.
     * Records are append-only; each one also leaves an internal entry in the ticket timeline.
     */
    final class ServiceRecordService
    {
        public const DEFAULT_PER_PAGE = 15;

        public const MAX_PER_PAGE = 100;

        /**
         * @return LengthAwarePaginator<int, ServiceRecord>
         */
        public static function paginate(Ticket $ticket, int $perPage = self::DEFAULT_PER_PAGE): LengthAwarePaginator
        {
            return ServiceRecord::query()
                ->where('ticket_id', $ticket->getKey())
                ->with('author:id,name')
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->paginate(min(max($perPage, 1), static::MAX_PER_PAGE));
        }

        public static function totalMinutes(Ticket $ticket): int
        {
            return (int) ServiceRecord::query()
                ->where('ticket_id', $ticket->getKey())
                ->sum('minutes_spent');
        }

        /**
         * @param array{channel: string, minutes_spent: int, summary: string} $data
         *
         * @throws ValidationException
         */
        public static function record(Ticket $ticket, User $author, array $data): ServiceRecord
        {
            TicketTimelineService::guardAcceptsInput($ticket);

            return DB::transaction(static function () use ($ticket, $author, $data): ServiceRecord {
                $record = ServiceRecord::query()->create([
                    'ticket_id' => $ticket->getKey(),
                    'channel' => ServiceChannel::from($data['channel']),
                    'minutes_spent' => (int) $data['minutes_spent'],
                    'summary' => $data['summary'],
                    'author_id' => $author->getKey(),
                ]);

                TicketTimelineService::recordServiceRecord($ticket, $record, $author);

                return $record->load('author:id,name');
            });
        }
    }
}
