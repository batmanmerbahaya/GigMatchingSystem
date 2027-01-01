<?php

namespace App\Notifications;

use App\Models\Application;
use App\Models\NotFinishedAnswer;
use App\Support\MailText;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * The Contract Entity answered Not finished. Tells the Gig Worker what remains.
 */
class NotFinished extends GigNotification
{
    public function __construct(public Application $application, public NotFinishedAnswer $answer) {}

    public function toMail(object $notifiable): MailMessage
    {
        $job = $this->application->job;

        $reason = $this->answer->reasonText();

        return (new MailMessage)
            ->subject('Not finished: '.$job->title)
            ->greeting(MailText::line('Dear :name,', ['name' => $notifiable->name]))
            ->line(MailText::line(':employer has marked ":title" as Not finished.', ['employer' => $job->employer->displayName(), 'title' => $job->title]))
            ->when($reason, fn (MailMessage $mail) => $mail->line(MailText::line('Reason: :reason', ['reason' => $reason])))
            ->when(filled($this->answer->note), fn (MailMessage $mail) => $mail->line(MailText::line('Note: :note', ['note' => $this->answer->note])))
            ->line('Please complete the remaining work, then click Finish job again.')
            ->action('Open job tracker', route('applications.show', $this->application).'#work');
    }
}
