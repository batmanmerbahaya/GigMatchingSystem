<?php

namespace App\Notifications;

use App\Models\Submission;
use App\Support\MailText;
use App\Support\WorkWording;
use Illuminate\Notifications\Messages\MailMessage;

class ApprovalReminder extends GigNotification
{
    public function __construct(public Submission $submission) {}

    public function toMail(object $notifiable): MailMessage
    {
        $application = $this->submission->application;
        $title = $application->job->title;
        $words = WorkWording::for($application->job);
        $deadline = $this->submission->autoApprovesAt()->format('j M Y, g:i A');

        return (new MailMessage)
            ->subject($words->choose('Reminder: review the submission for ', 'Reminder: confirm completion of ').$title)
            ->greeting(MailText::line('Dear :name,', ['name' => $notifiable->name]))
            ->line(MailText::line($words->choose(
                ':worker submitted work for ":title" on :date and is still awaiting your response.',
                ':worker marked ":title" as completed on :date and is still awaiting your response.',
            ), [
                'worker' => $application->worker->name,
                'title' => $title,
                'date' => $this->submission->submitted_at->format('j M Y'),
            ]))
            ->line($words->choose(
                "Please approve it or request changes. If there is no response by {$deadline}, it will be approved automatically and the job will be marked as Completed.",
                "Please confirm it or send it back. If there is no response by {$deadline}, it will be confirmed automatically and the job will be marked as Completed.",
            ))
            ->action($words->choose('Review submission', 'Review report'), route('applications.show', $application));
    }
}
