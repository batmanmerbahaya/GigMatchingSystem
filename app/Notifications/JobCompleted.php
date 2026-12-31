<?php

namespace App\Notifications;

use App\Models\Application;
use App\Support\MailText;
use App\Support\WorkWording;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Tells the Contract Entity that the scheduled task approved the work and
 * completed the job. After a manual approval the page itself says so.
 */
class JobCompleted extends GigNotification
{
    public function __construct(public Application $application) {}

    public function toMail(object $notifiable): MailMessage
    {
        $job = $this->application->job;

        return (new MailMessage)
            ->subject('Job completed: '.$job->title)
            ->greeting(MailText::line('Dear :name,', ['name' => $notifiable->name]))
            ->line(MailText::line(WorkWording::for($job)->choose(
                'The submission from :worker for ":title" was approved automatically',
                'The report from :worker for ":title" was confirmed automatically',
            ).' because there was no response within :days days. The job is now Completed.', [
                'worker' => $this->application->worker->name,
                'title' => $job->title,
                'days' => config('gigs.auto_approve_days'),
            ]))
            ->line('Please pay the Gig Worker directly, then confirm the payment on the job tracker.')
            ->action('Confirm payment', route('applications.show', $this->application));
    }
}
