<?php

namespace App\Notifications;

use App\Models\Application;
use App\Support\MailText;
use Illuminate\Notifications\Messages\MailMessage;

class ApplicationAccepted extends GigNotification
{
    public function __construct(public Application $application) {}

    public function toMail(object $notifiable): MailMessage
    {
        $job = $this->application->job;

        return (new MailMessage)
            ->subject('Application accepted: '.$job->title)
            ->greeting(MailText::line('Dear :name,', ['name' => $notifiable->name]))
            ->line(MailText::line(':employer has accepted your application for ":title".', ['employer' => $job->employer->displayName(), 'title' => $job->title]))
            ->line('You may now view each other\'s phone numbers on the job tracker and contact each other by phone or WhatsApp. Once the job is over, click Finish job there. The button is available from the start date, '.$job->start_date->format('j M Y').'.')
            ->action('Open job tracker', route('applications.show', $this->application));
    }
}
