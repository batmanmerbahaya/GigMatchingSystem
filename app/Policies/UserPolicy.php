<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    /**
     * Read the reviews of another user before a decision (FBK-10): a Gig
     * Worker can read those of any Contract Entity, and a Contract Entity
     * those of a Gig Worker who applied for one of its jobs.
     */
    public function viewReviews(User $viewer, User $user): bool
    {
        return match (true) {
            $viewer->id === $user->id => true,
            $viewer->isGigWorker() => $user->isContractEntity(),
            default => $user->isGigWorker() && $viewer->applicationsAsParty()->where('user_id', $user->id)->exists(),
        };
    }
}
