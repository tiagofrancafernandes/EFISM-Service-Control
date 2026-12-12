<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Attachment;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Dispatched after a file was stored for any attachable model.
 */
final class AttachmentUploaded
{
    public function __construct(
        public readonly Attachment $attachment,
        public readonly Model $attachable,
        public readonly ?User $uploader,
    ) {
    }
}
