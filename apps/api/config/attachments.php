<?php

declare(strict_types=1);

use App\Models\Customer;
use App\Models\ServiceOrder;
use App\Models\Ticket;
use App\Models\TicketTimeline;

return [
    /*
    | Disk used for uploads. Defaults to the application default disk (S3 / MinIO in this project).
    */
    'disk' => env('ATTACHMENTS_DISK', env('FILESYSTEM_DISK', 's3')),

    /*
    | Maximum accepted file size, in kilobytes.
    */
    'max_size_kb' => (int) env('ATTACHMENTS_MAX_SIZE_KB', 10240),

    /*
    | Lifetime, in minutes, of the temporary signed download URLs.
    */
    'url_ttl_minutes' => (int) env('ATTACHMENTS_URL_TTL_MINUTES', 15),

    /*
    | Accepted MIME types (checked against the file content): screenshots, photos, audio and PDFs.
    */
    'allowed_mimetypes' => [
        'image/jpeg',
        'image/png',
        'image/gif',
        'image/webp',
        'application/pdf',
        'audio/mpeg',
        'audio/mp4',
        'audio/x-m4a',
        'audio/wav',
        'audio/x-wav',
        'audio/ogg',
        'audio/webm',
    ],

    /*
    | Field execution of service orders (task 006-02): photo limits and signature constraints.
    */
    'service_order' => [
        'photo_mimetypes' => ['image/jpeg', 'image/png', 'image/webp'],
        'max_photos_per_kind' => (int) env('SERVICE_ORDER_MAX_PHOTOS_PER_KIND', 10),
        'signature_max_kb' => (int) env('SERVICE_ORDER_SIGNATURE_MAX_KB', 512),
        'checklist_max_items' => 50,
    ],

    /*
    | Models that can receive attachments, keyed by the alias exposed by the API (also used as morph alias).
    | `ticket_timeline` holds the files sent with a reply or note (read-only through the attachments API).
    | `service_order` receives the before/after photos of the field execution (task 006-02).
    */
    'attachables' => [
        'customer' => Customer::class,
        'ticket' => Ticket::class,
        'ticket_timeline' => TicketTimeline::class,
        'service_order' => ServiceOrder::class,
    ],
];
