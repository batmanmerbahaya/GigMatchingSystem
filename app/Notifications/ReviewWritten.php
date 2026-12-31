<?php

namespace App\Notifications;

use App\Models\Application;
use App\Support\MailText;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * The first review for a job was written. Tells the other party when it
 * appears, but not the stars or the text.
 */
class ReviewWritten extends GigNotification
{
    public function __construct(public Application $application) {}

    public function toMail(object $notifiable): MailMessage
    {
        $title = $this->application->job->title;

        return (new MailMessage)
            ->subject('A review was written: '.$title)
            ->greeting(MailText::line('Dear :name,', ['name' => $notifiable->name]))
            ->line(MailText::line(':other has written a review of you for ":title".', [
                'other' => $this->application->otherParty($notifiable)->displayName(),
                'title' => $title,
            ]))
            ->line('It appears on '.$this->application->reviewsAppearAt()->format('j M Y, g:i A').', or as soon as you have written yours. Writing a review is optional.')
            ->action('Submit feedback', route('applications.show', $this->application).'#feedback');
    }
}
