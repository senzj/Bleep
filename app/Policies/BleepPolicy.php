<?php

namespace App\Policies;

use App\Models\Bleep;
use App\Models\User;

class BleepPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return false;
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Bleep $bleep): bool
    {
        return false;
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return false;
    }

    /**
     * Determine whether the user can update the model.
     *
     * Authors can always edit their own bleeps. The time window is still
     * enforced for comments and chat messages, where edits would otherwise
     * rewrite a conversation other people already read.
     */
    public function update(User $user, Bleep $bleep): bool
    {
        return $bleep->user()->is($user);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Bleep $bleep): bool
    {
        return $bleep->user()->is($user);
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, Bleep $bleep): bool
    {
        return false;
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, Bleep $bleep): bool
    {
        return false;
    }

    /**
     * Determine whether the user can like the model.
     */
    public function like(?User $user): bool
    {
        return $user !== null;
    }

    /**
     * Determine whether the user can view analytics page of their own posts.
     */
    public function viewAnalytics(User $user, Bleep $bleep): bool
    {
        return $bleep->user()->is($user);
    }
}
