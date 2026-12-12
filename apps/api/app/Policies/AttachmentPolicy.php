<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\TenantPermission;
use App\Models\Attachment;
use App\Models\TicketTimeline;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/**
 * Attachments inherit the visibility of their parent record: a user reaches an attachment only if the
 * parent's own policy lets them `view` it, on top of the attachment permissions.
 */
class AttachmentPolicy extends TenantPolicy
{
    /**
     * Listing the attachments of a parent record.
     */
    public function viewAny(User $user, Model $attachable): bool
    {
        if (!$this->allows($user, TenantPermission::ATTACHMENTS_VIEW)) {
            return false;
        }

        return $this->canViewParent($user, $attachable);
    }

    public function view(User $user, Attachment $attachment): bool
    {
        if (!$this->allows($user, TenantPermission::ATTACHMENTS_VIEW)) {
            return false;
        }

        return $this->canViewParent($user, $attachment->attachable);
    }

    /**
     * Uploading to a parent record.
     */
    public function create(User $user, Model $attachable): bool
    {
        if (!$this->allows($user, TenantPermission::ATTACHMENTS_UPLOAD)) {
            return false;
        }

        // Timeline entries are immutable: their files are only sent together with the reply or note.
        if ($attachable instanceof TicketTimeline) {
            return false;
        }

        return $this->canViewParent($user, $attachable);
    }

    /**
     * Managers remove any attachment; other users only the ones they uploaded and can still see.
     */
    public function delete(User $user, Attachment $attachment): bool
    {
        if ($this->allows($user, TenantPermission::ATTACHMENTS_MANAGE)) {
            return true;
        }

        if (!$this->allows($user, TenantPermission::ATTACHMENTS_UPLOAD)) {
            return false;
        }

        if (!$this->owns($user, $attachment, 'uploaded_by')) {
            return false;
        }

        return $this->canViewParent($user, $attachment->attachable);
    }

    private function canViewParent(User $user, ?Model $attachable): bool
    {
        if ($attachable === null) {
            return false;
        }

        return Gate::forUser($user)->allows('view', $attachable);
    }
}
