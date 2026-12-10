<?php

namespace App\Notifications;

use App\Models\Application;
use App\Support\MailText;
use Illuminate\Notifications\Messages\MailMessage;

class PaymentReminder extends GigNotification
{
    public function __construct(public Application $application) {}

    public function toMail(object $notifiable): MailMessage
    {
        $job = $this->application->job;

        return (new MailMessage)
            ->subject('Reminder: confirm payment for '.$job->title)
            ->greeting(MailText::line('Dear :name,', ['name' => $notifiable->name]))
            ->line(MailText::line(':worker marked ":title" as finished on :date.', [
                'worker' => $this->application->worker->name,
                'title' => $job->title,
                'date' => $this->application->completed_at->format('j M Y'),
            ]))
            ->line('Once you have paid the Gig Worker, please confirm the payment so the job can be closed.')
            ->action('Confirm payment', route('applications.show', $this->application));
    }
}
