<?php

namespace App\Notifications;

use App\Models\Application;
use App\Support\MailText;
use Illuminate\Notifications\Messages\MailMessage;

class NewApplication extends GigNotification
{
    public function __construct(public Application $application) {}

    public function toMail(object $notifiable): MailMessage
    {
        $job = $this->application->job;

        $mail = (new MailMessage)
            ->subject('New application: '.$job->title)
            ->greeting(MailText::line('Dear :name,', ['name' => $notifiable->name]))
            ->line(MailText::line(':worker has applied for your job ":title".', ['worker' => $this->application->worker->name, 'title' => $job->title]));

        if (filled($this->application->message)) {
            $mail->line(MailText::line('Their message: :message', ['message' => $this->application->message]));
        }

        return $mail->action('Review applicants', route('employer.jobs.show', $job));
    }
}
