<?php

namespace App\Notifications;

use App\Models\Application;
use App\Support\MailText;
use Illuminate\Notifications\Messages\MailMessage;

class PaymentConfirmed extends GigNotification
{
    public function __construct(public Application $application) {}

    public function toMail(object $notifiable): MailMessage
    {
        $job = $this->application->job;

        return (new MailMessage)
            ->subject('Payment confirmed: '.$job->title)
            ->greeting(MailText::line('Dear :name,', ['name' => $notifiable->name]))
            ->line(MailText::line(':employer has confirmed payment for ":title".', ['employer' => $job->employer->displayName(), 'title' => $job->title]))
            ->line('You may now rate this job. Rating is optional.')
            // Straight to the rating form on the job tracker.
            ->action('Submit feedback', route('applications.show', $this->application).'#feedback');
    }
}
