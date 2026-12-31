<?php

namespace App\Policies;

use App\Enums\ApplicationStage;
use App\Models\Application;
use App\Models\User;

/**
 * Job tracker transitions (spec section 4). Every rule checks both who
 * the user is and which stage the application is at, so a request can
 * never skip or repeat a stage.
 */
class ApplicationPolicy
{
    /**
     * UC05 View Application and UC17 Track Job Progress: the two parties.
     */
    public function view(User $user, Application $application): bool
    {
        return $application->isParty($user);
    }

    /**
     * UC04 Withdraw Application: only while still at Applied.
     */
    public function withdraw(User $user, Application $application): bool
    {
        return $this->isWorker($user, $application)
            && $application->isAt(ApplicationStage::Applied);
    }

    /**
     * UC12 accept. A hidden job's applicants cannot be accepted.
     */
    public function accept(User $user, Application $application): bool
    {
        return $this->isOwner($user, $application)
            && $application->isAt(ApplicationStage::Applied)
            && $application->job->isOpen();
    }

    /**
     * UC12 reject.
     */
    public function reject(User $user, Application $application): bool
    {
        return $this->accept($user, $application);
    }

    /**
     * Finish job (UC06, UC13): either party, once, from the start date.
     */
    public function finish(User $user, Application $application): bool
    {
        return $application->isParty($user)
            && $application->isAt(ApplicationStage::Accepted)
            && $application->job->hasStarted()
            && $application->finishedAt($user) === null;
    }

    /**
     * Submit files (UC06): the Gig Worker, from the start date until they
     * click Finish job, and again after Not finished.
     */
    public function submitFiles(User $user, Application $application): bool
    {
        return $this->isWorker($user, $application) && $this->finish($user, $application);
    }

    /**
     * Not finished (UC13): the Contract Entity's answer to the Gig Worker's
     * Finish job click.
     */
    public function notFinished(User $user, Application $application): bool
    {
        return $this->isOwner($user, $application)
            && $application->isAt(ApplicationStage::Accepted)
            && $application->worker_finished_at !== null;
    }

    /**
     * Cancel job: the Contract Entity, before the start date only. From the
     * start date an accepted job ends through Finish job.
     */
    public function cancel(User $user, Application $application): bool
    {
        return $this->isOwner($user, $application)
            && $application->isAt(ApplicationStage::Accepted)
            && ! $application->job->hasStarted();
    }

    /**
     * UC18 Post Comment: thread is open from Accepted until Completed.
     */
    public function comment(User $user, Application $application): bool
    {
        return $application->isParty($user) && $application->threadIsOpen();
    }

    /**
     * UC19 Give Feedback: once the job is Completed, or was cancelled after
     * acceptance, once per party.
     */
    public function review(User $user, Application $application): bool
    {
        return $application->isParty($user)
            && $application->canBeReviewed()
            && ! $application->reviews()->where('reviewer_id', $user->id)->exists();
    }

    private function isWorker(User $user, Application $application): bool
    {
        return $user->id === $application->user_id;
    }

    private function isOwner(User $user, Application $application): bool
    {
        return $user->id === $application->job->user_id;
    }
}
