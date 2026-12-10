<?php

namespace App\Notifications;

use App\Models\Application;
use App\Support\MailText;
use App\Support\WorkWording;
use Illuminate\Notifications\Messages\MailMessage;

class ApplicationAccepted extends GigNotification
{
    public function __construct(public Application $application) {}

    public function toMail(object $notifiable): MailMessage
    {
        $job = $this->application->job;
        $words = WorkWording::for($job);

        return (new MailMessage)
            ->subject('Application accepted: '.$job->title)
            ->greeting(MailText::line('Dear :name,', ['name' => $notifiable->name]))
            ->line(MailText::line(':employer has accepted your application for ":title".', ['employer' => $job->employer->displayName(), 'title' => $job->title]))
            ->line($words->choose(
                'You may now view each other\'s phone numbers, submit your work and use the comment thread on the job tracker.',
                'You may now view each other\'s phone numbers and use the comment thread on the job tracker. Once the work is completed, mark the job as completed there.',
            ))
            ->action('Open job tracker', route('applications.show', $this->application));
    }
}
