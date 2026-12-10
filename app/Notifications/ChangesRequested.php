<?php

namespace App\Notifications;

use App\Models\Comment;
use App\Models\Submission;
use App\Support\MailText;
use App\Support\WorkWording;
use Illuminate\Notifications\Messages\MailMessage;

class ChangesRequested extends GigNotification
{
    public function __construct(public Submission $submission, public Comment $comment) {}

    public function toMail(object $notifiable): MailMessage
    {
        $application = $this->submission->application;
        $title = $application->job->title;
        $words = WorkWording::for($application->job);

        return (new MailMessage)
            ->subject($words->choose('Changes requested: ', 'Report returned: ').$title)
            ->greeting(MailText::line('Dear :name,', ['name' => $notifiable->name]))
            ->line(MailText::line($words->choose(
                'Changes were requested on your submission for ":title".',
                'The Contract Entity has returned your report for ":title".',
            ), ['title' => $title]))
            ->line(MailText::line($words->choose('Comment: :comment', 'Outstanding items: :comment'), ['comment' => $this->comment->body]))
            ->line($words->choose(
                'Please upload a new submission with the changes.',
                'Once the outstanding items are completed, mark the job as completed again.',
            ))
            ->action('Open job tracker', route('applications.show', $application));
    }
}
