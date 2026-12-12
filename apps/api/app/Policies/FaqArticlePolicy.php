<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\TenantPermission;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class FaqArticlePolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, TenantPermission::FAQ_VIEW);
    }

    /**
     * Drafts are only visible to FAQ managers; everyone else must receive a 404 from the lookup.
     */
    public function view(User $user, Model $article): bool
    {
        if (!$this->allows($user, TenantPermission::FAQ_VIEW)) {
            return false;
        }

        if ((bool) $article->getAttribute('is_published')) {
            return true;
        }

        return $this->allows($user, TenantPermission::FAQ_MANAGE);
    }

    public function viewDrafts(User $user): bool
    {
        return $this->allows($user, TenantPermission::FAQ_MANAGE);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, TenantPermission::FAQ_MANAGE);
    }

    public function update(User $user, Model $article): bool
    {
        return $this->allows($user, TenantPermission::FAQ_MANAGE);
    }

    public function delete(User $user, Model $article): bool
    {
        return $this->allows($user, TenantPermission::FAQ_MANAGE);
    }
}
