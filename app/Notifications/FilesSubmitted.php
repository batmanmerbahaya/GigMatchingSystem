<?php

namespace App\Notifications;

use App\Models\Submission;
use App\Support\MailText;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * The Gig Worker submitted files, which may be a draft. Nothing is asked of
 * the Contract Entity until the Gig Worker clicks Finish job.
 */
class FilesSubmitted extends GigNotification
{
    public function __construct(public Submission $submission) {}

    public function toMail(object $notifiable): MailMessage
    {
        $application = $this->submission->application;
        $note = $this->submission->note;

        return (new MailMessage)
            ->subject('Files submitted: '.$application->job->title)
            ->greeting(MailText::line('Dear :name,', ['name' => $notifiable->name]))
            ->line(MailText::line(':worker has submitted files for ":title".', ['worker' => $application->worker->name, 'title' => $application->job->title]))
            ->when($note, fn (MailMessage $mail) => $mail->line(MailText::line('Note: :note', ['note' => $note])))
            ->line('No response is needed. You will be asked to respond once the Gig Worker clicks Finish job.')
            ->action('View files', route('applications.show', $application).'#files');
    }
}
