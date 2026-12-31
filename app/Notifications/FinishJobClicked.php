<?php

namespace App\Notifications;

use App\Models\Application;
use App\Support\MailText;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * One party clicked Finish job. Asks the other party to respond.
 */
class FinishJobClicked extends GigNotification
{
    public function __construct(public Application $application) {}

    public function toMail(object $notifiable): MailMessage
    {
        $title = $this->application->job->title;
        $toWorker = $notifiable->id === $this->application->user_id;

        return (new MailMessage)
            ->subject('Please respond to Finish job: '.$title)
            ->greeting(MailText::line('Dear :name,', ['name' => $notifiable->name]))
            ->line(MailText::line(':other has clicked Finish job for ":title".', [
                'other' => $this->application->otherParty($notifiable)->displayName(),
                'title' => $title,
            ]))
            ->line($toWorker
                ? 'Please click Finish job as well if the job is over.'
                : 'Please click Finish job if the job is over, or Not finished if there is still work to do.')
            ->line('If there is no response by '.$this->application->autoCompletesAt()->format('j M Y, g:i A').', the job is Completed automatically.')
            ->action('Respond', route('applications.show', $this->application).'#work');
    }
}
