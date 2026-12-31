<?php

namespace App\Notifications;

use App\Enums\ApprovalMethod;
use App\Models\Application;
use App\Support\MailText;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Tells both parties that the job is Completed, by both clicks or
 * automatically, and invites them to give feedback.
 */
class JobCompleted extends GigNotification
{
    public function __construct(public Application $application) {}

    public function toMail(object $notifiable): MailMessage
    {
        $title = $this->application->job->title;

        return (new MailMessage)
            ->subject('Job completed: '.$title)
            ->greeting(MailText::line('Dear :name,', ['name' => $notifiable->name]))
            ->line(MailText::line($this->application->approval_method === ApprovalMethod::Automatic
                ? '":title" is Completed. Only one party clicked Finish job and there was no response within :days days, so it was completed automatically.'
                : 'Both parties have clicked Finish job, so ":title" is Completed.', [
                    'title' => $title,
                    'days' => config('gigs.auto_complete_days'),
                ]))
            ->line(MailText::line('You may now rate and review :other. Feedback is optional.', [
                'other' => $this->application->otherParty($notifiable)->displayName(),
            ]))
            // Straight to the rating form on the job tracker.
            ->action('Submit feedback', route('applications.show', $this->application).'#feedback');
    }
}
