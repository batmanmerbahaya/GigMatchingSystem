<?php

namespace App\Notifications;

use App\Models\Application;
use App\Support\MailText;
use Illuminate\Notifications\Messages\MailMessage;

class ApplicationRejected extends GigNotification
{
    public function __construct(public Application $application, public bool $anotherApplicantAccepted = false) {}

    public function toMail(object $notifiable): MailMessage
    {
        $job = $this->application->job;

        $reason = $this->application->endReasonText();

        return (new MailMessage)
            ->subject('Update on your application: '.$job->title)
            ->greeting(MailText::line('Dear :name,', ['name' => $notifiable->name]))
            ->line(MailText::line($this->anotherApplicantAccepted
                ? 'Another applicant has been selected for ":title".'
                : 'Your application for ":title" was not accepted.', ['title' => $job->title]))
            ->when($reason, fn (MailMessage $mail) => $mail->line(MailText::line('Reason: :reason', ['reason' => $reason])))
            ->action('Find more jobs', route('worker.jobs.index'));
    }
}
