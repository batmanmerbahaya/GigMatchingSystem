<?php

namespace App\Notifications;

use App\Models\Application;
use App\Support\MailText;
use Illuminate\Notifications\Messages\MailMessage;

class JobCompleted extends GigNotification
{
    public function __construct(public Application $application) {}

    public function toMail(object $notifiable): MailMessage
    {
        $job = $this->application->job;

        return (new MailMessage)
            ->subject('Job completed: '.$job->title)
            ->greeting(MailText::line('Dear :name,', ['name' => $notifiable->name]))
            ->line(MailText::line(':worker has marked ":title" as finished.', ['worker' => $this->application->worker->name, 'title' => $job->title]))
            ->line('Please pay the Gig Worker directly, then confirm the payment on the job tracker.')
            ->action('Confirm payment', route('applications.show', $this->application));
    }
}
