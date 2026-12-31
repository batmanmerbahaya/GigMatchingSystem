<?php

namespace App\Notifications;

use App\Models\Application;
use App\Support\MailText;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Sent once to the party who has not responded to Finish job, before the job
 * is Completed automatically.
 */
class FinishReminder extends GigNotification
{
    public function __construct(public Application $application) {}

    public function toMail(object $notifiable): MailMessage
    {
        $title = $this->application->job->title;
        $other = $this->application->otherParty($notifiable);
        $toWorker = $notifiable->id === $this->application->user_id;

        return (new MailMessage)
            ->subject('Reminder: respond to Finish job for '.$title)
            ->greeting(MailText::line('Dear :name,', ['name' => $notifiable->name]))
            ->line(MailText::line(':other clicked Finish job for ":title" on :date and is still awaiting your response.', [
                'other' => $other->displayName(),
                'title' => $title,
                'date' => $this->application->finishedAt($other)->format('j M Y'),
            ]))
            ->line(($toWorker ? 'Please click Finish job.' : 'Please click Finish job or Not finished.')
                .' If there is no response by '.$this->application->autoCompletesAt()->format('j M Y, g:i A').', the job is Completed automatically.')
            ->action('Respond', route('applications.show', $this->application).'#work');
    }
}
