<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\AttachmentUploaded;
use App\Models\Ticket;
use App\Services\Domain\TicketTimelineService;

/**
 * Files uploaded straight to a ticket appear in its timeline. Files sent with a reply or note belong to
 * that entry and are not logged again.
 */
final class RecordTicketAttachmentInTimeline
{
    public function handle(AttachmentUploaded $event): void
    {
        if (!$event->attachable instanceof Ticket) {
            return;
        }

        TicketTimelineService::recordAttachment($event->attachable, $event->attachment, $event->uploader);
    }
}
