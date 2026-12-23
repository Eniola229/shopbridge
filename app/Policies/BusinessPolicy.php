<?php

namespace App\Policies;

use App\Models\Business;
use App\Models\User;

class BusinessPolicy
{
    /** Only the Owner invites people, changes roles or removes them. */
    public function manageTeam(User $user, Business $business): bool
    {
        return $business->id === $user->business()->id && $user->isBusinessOwner();
    }
}
