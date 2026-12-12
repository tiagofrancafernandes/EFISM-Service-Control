<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Models\Attachment;
use App\Services\Domain\AttachmentService;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Makes a model able to receive attachments. Files are removed from storage together with the model.
 */
trait HasAttachments
{
    public static function bootHasAttachments(): void
    {
        static::deleting(static function ($model): void {
            AttachmentService::deleteFor($model);
        });
    }

    /**
     * @return MorphMany<Attachment, $this>
     */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }
}
