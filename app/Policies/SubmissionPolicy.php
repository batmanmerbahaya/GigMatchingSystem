<?php

namespace App\Policies;

use App\Enums\ApplicationStage;
use App\Models\Submission;
use App\Models\User;

class SubmissionPolicy
{
    /**
     * UC13 Not finished: the Contract Entity's answer to a Finish job click
     * that is still waiting for one.
     */
    public function notFinished(User $user, Submission $submission): bool
    {
        $application = $submission->application;

        return $user->id === $application->job->user_id
            && $submission->isPending()
            && $application->isAt(ApplicationStage::Accepted);
    }
}
