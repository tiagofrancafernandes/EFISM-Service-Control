<?php

declare(strict_types=1);

namespace App\Services\Domain;

use App\Enums\TenantPermission;
use App\Enums\TicketStatus;
use App\Enums\TimelineEntryType;
use App\Models\Attachment;
use App\Models\ServiceRecord;
use App\Models\Ticket;
use App\Models\TicketTimeline;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

if (!class_exists(TicketTimelineService::class)) {
    /**
     * Single write point of the immutable ticket timeline, and the read rules of who sees which entries.
     *
     * Internal entries (notes, assignments, service records, OS conversions) are filtered in the query itself,
     * so a client never receives them regardless of how the result is serialised.
     */
    final class TicketTimelineService
    {
        public const DEFAULT_PER_PAGE = 30;

        public const MAX_PER_PAGE = 100;

        /**
         * Upper bound of the entries embedded in the public lookup.
         */
        public const PUBLIC_LOOKUP_LIMIT = 100;

        public static function isStaff(User $viewer): bool
        {
            return $viewer->checkPermissionTo(TenantPermission::TICKETS_VIEW_ANY->value);
        }

        /**
         * @return Builder<TicketTimeline>
         */
        public static function visibleTo(Ticket $ticket, User $viewer): Builder
        {
            $query = TicketTimeline::query()->where('ticket_id', $ticket->getKey());

            if (static::isStaff($viewer)) {
                return $query;
            }

            return $query->where('is_internal', false);
        }

        /**
         * @param array<string, mixed> $filters type (string or list), order (asc|desc)
         *
         * @return LengthAwarePaginator<int, TicketTimeline>
         */
        public static function paginate(
            Ticket $ticket,
            User $viewer,
            array $filters = [],
            int $perPage = self::DEFAULT_PER_PAGE,
        ): LengthAwarePaginator {
            $query = static::visibleTo($ticket, $viewer)->with(['author:id,name', 'attachments']);

            $types = static::normalizeTypes($filters['type'] ?? null);

            if ($types !== []) {
                $query->whereIn('type', $types);
            }

            $direction = ($filters['order'] ?? 'asc') === 'desc' ? 'desc' : 'asc';

            $query->orderBy('created_at', $direction)->orderBy('id', $direction);

            return $query->paginate(min(max($perPage, 1), static::MAX_PER_PAGE));
        }

        /**
         * Entries that exist for the viewer; internal ones behave as if they did not exist (404).
         */
        public static function findVisible(Ticket $ticket, User $viewer, int $entryId): TicketTimeline
        {
            return static::visibleTo($ticket, $viewer)
                ->with(['author:id,name', 'attachments'])
                ->whereKey($entryId)
                ->firstOrFail();
        }

        /**
         * Entries exposed by the unauthenticated lookup: replies and status changes only, oldest first.
         *
         * @return Collection<int, TicketTimeline>
         */
        public static function publicEntries(Ticket $ticket): Collection
        {
            return TicketTimeline::query()
                ->where('ticket_id', $ticket->getKey())
                ->where('is_internal', false)
                ->whereIn('type', [TimelineEntryType::PUBLIC_REPLY->value, TimelineEntryType::STATUS_CHANGE->value])
                ->orderBy('created_at')
                ->orderBy('id')
                ->limit(static::PUBLIC_LOOKUP_LIMIT)
                ->get();
        }

        /**
         * Reply visible to the requester. The first reply of a staff member sets `first_responded_at`.
         *
         * @param list<UploadedFile> $files
         *
         * @throws ValidationException
         * @throws Throwable
         */
        public static function reply(Ticket $ticket, User $author, string $content, array $files = []): TicketTimeline
        {
            return static::writeMessage($ticket, $author, TimelineEntryType::PUBLIC_REPLY, $content, $files);
        }

        /**
         * Staff-only note.
         *
         * @param list<UploadedFile> $files
         *
         * @throws ValidationException
         * @throws Throwable
         */
        public static function addInternalNote(Ticket $ticket, User $author, string $content, array $files = []): TicketTimeline
        {
            return static::writeMessage($ticket, $author, TimelineEntryType::INTERNAL_NOTE, $content, $files);
        }

        public static function recordStatusChange(Ticket $ticket, TicketStatus $from, TicketStatus $to, ?User $actor): TicketTimeline
        {
            return static::write($ticket, TimelineEntryType::STATUS_CHANGE, $actor, null, [
                'from' => $from->value,
                'to' => $to->value,
            ]);
        }

        /**
         * Written by the `sla:check-breaches` command (no author); `$kind` is first_response or resolution.
         */
        public static function recordSlaBreach(Ticket $ticket, string $kind, CarbonInterface $dueAt): TicketTimeline
        {
            return static::write($ticket, TimelineEntryType::SLA_BREACH, null, null, [
                'kind' => $kind,
                'due_at' => $dueAt->copy()->utc()->toIso8601String(),
            ]);
        }

        public static function recordAssignment(Ticket $ticket, ?int $previousAssigneeId, ?User $actor): TicketTimeline
        {
            return static::write($ticket, TimelineEntryType::ASSIGNMENT, $actor, null, [
                'from' => static::userSnapshot($previousAssigneeId),
                'to' => static::userSnapshot($ticket->assignee_id),
            ]);
        }

        public static function recordAttachment(Ticket $ticket, Attachment $attachment, ?User $actor): TicketTimeline
        {
            return static::write($ticket, TimelineEntryType::ATTACHMENT, $actor, null, [
                'attachment_id' => $attachment->getKey(),
                'original_name' => $attachment->original_name,
                'mime_type' => $attachment->mime_type,
                'size' => $attachment->size,
            ]);
        }

        /**
         * Written when the ticket is converted into a service order.
         *
         * @param array<string, mixed> $metadata e.g. the service order id and code
         */
        public static function recordOsConverted(Ticket $ticket, ?User $actor, array $metadata = []): TicketTimeline
        {
            return static::write($ticket, TimelineEntryType::OS_CONVERTED, $actor, null, $metadata);
        }

        /**
         * @param array<string, mixed> $metadata e.g. the service order id and code
         */
        public static function recordOsStarted(Ticket $ticket, ?User $actor, array $metadata = []): TicketTimeline
        {
            return static::write($ticket, TimelineEntryType::OS_STARTED, $actor, null, $metadata);
        }

        /**
         * @param array<string, mixed> $metadata e.g. the service order id and code
         */
        public static function recordOsCompleted(Ticket $ticket, ?User $actor, array $metadata = []): TicketTimeline
        {
            return static::write($ticket, TimelineEntryType::OS_COMPLETED, $actor, null, $metadata);
        }

        /**
         * @param array<string, mixed> $metadata e.g. the service order id, code and cancellation reason
         */
        public static function recordOsCancelled(Ticket $ticket, ?User $actor, array $metadata = []): TicketTimeline
        {
            return static::write($ticket, TimelineEntryType::OS_CANCELLED, $actor, null, $metadata);
        }

        public static function recordServiceRecord(Ticket $ticket, ServiceRecord $record, ?User $actor): TicketTimeline
        {
            return static::write($ticket, TimelineEntryType::SERVICE_RECORD, $actor, $record->summary, [
                'service_record_id' => $record->getKey(),
                'channel' => $record->channel->value,
                'minutes_spent' => $record->minutes_spent,
            ]);
        }

        /**
         * A closed ticket is read-only for new conversation and registries.
         *
         * @throws ValidationException
         */
        public static function guardAcceptsInput(Ticket $ticket): void
        {
            if (!$ticket->status->isFinal()) {
                return;
            }

            throw ValidationException::withMessages([
                'ticket' => ['A closed ticket cannot receive new entries.'],
            ]);
        }

        /**
         * @param list<UploadedFile> $files
         *
         * @throws ValidationException
         * @throws Throwable
         */
        private static function writeMessage(
            Ticket $ticket,
            User $author,
            TimelineEntryType $type,
            string $content,
            array $files,
        ): TicketTimeline {
            static::guardAcceptsInput($ticket);

            $stored = [];

            try {
                return DB::transaction(static function () use ($ticket, $author, $type, $content, $files, &$stored): TicketTimeline {
                    $isFirstResponse = $type === TimelineEntryType::PUBLIC_REPLY
                        && static::isStaff($author)
                        && static::claimFirstResponse($ticket);

                    $entry = static::write($ticket, $type, $author, $content, static::messageMetadata($author, $isFirstResponse));

                    foreach ($files as $file) {
                        $stored[] = AttachmentService::store($file, $entry, $author);
                    }

                    return $entry->load(['author:id,name', 'attachments']);
                });
            } catch (Throwable $exception) {
                static::discardFiles($stored);

                throw $exception;
            }
        }

        /**
         * Sets `first_responded_at` once; the conditional update keeps concurrent first replies from both winning.
         */
        private static function claimFirstResponse(Ticket $ticket): bool
        {
            if ($ticket->first_responded_at !== null) {
                return false;
            }

            $now = now()->utc();

            $claimed = Ticket::query()
                ->whereKey($ticket->getKey())
                ->whereNull('first_responded_at')
                ->update(['first_responded_at' => $now]);

            if ($claimed === 0) {
                return false;
            }

            $ticket->forceFill(['first_responded_at' => $now])->syncOriginalAttribute('first_responded_at');

            return true;
        }

        /**
         * @return array<string, mixed>
         */
        private static function messageMetadata(User $author, bool $isFirstResponse): array
        {
            $metadata = ['author_kind' => static::isStaff($author) ? 'staff' : 'requester'];

            if ($isFirstResponse) {
                $metadata['first_response'] = true;
            }

            return $metadata;
        }

        /**
         * @param array<string, mixed> $metadata
         */
        private static function write(
            Ticket $ticket,
            TimelineEntryType $type,
            ?User $author,
            ?string $content,
            array $metadata = [],
        ): TicketTimeline {
            return TicketTimeline::query()->create([
                'ticket_id' => $ticket->getKey(),
                'type' => $type,
                'is_internal' => $type->isInternal(),
                'content' => $content,
                'metadata' => $metadata === [] ? null : $metadata,
                'author_id' => $author?->getKey(),
            ]);
        }

        /**
         * @return array{id: int, name: string}|null
         */
        private static function userSnapshot(?int $userId): ?array
        {
            if ($userId === null) {
                return null;
            }

            $user = User::query()->find($userId);

            if ($user === null) {
                return ['id' => $userId, 'name' => ''];
            }

            return ['id' => (int) $user->getKey(), 'name' => (string) $user->name];
        }

        /**
         * @param list<Attachment> $attachments
         */
        private static function discardFiles(array $attachments): void
        {
            foreach ($attachments as $attachment) {
                try {
                    Storage::disk($attachment->disk)->delete($attachment->path);
                } catch (Throwable) {
                    // Best effort: the rows were rolled back, an orphan file is the worst outcome.
                    continue;
                }
            }
        }

        /**
         * @return list<string>
         */
        private static function normalizeTypes(mixed $types): array
        {
            if ($types === null || $types === '' || $types === []) {
                return [];
            }

            $list = is_array($types) ? $types : explode(',', (string) $types);

            return array_values(array_filter(array_map(static fn (mixed $type): string => trim((string) $type), $list)));
        }
    }
}
