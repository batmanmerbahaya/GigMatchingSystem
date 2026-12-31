<?php

namespace App\Notifications;

use App\Enums\ApprovalMethod;
use App\Models\Submission;
use App\Support\MailText;
use App\Support\WorkWording;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Tells the worker that the work was approved, manually or by the scheduled
 * task, and that the job is now Completed.
 */
class SubmissionApproved extends GigNotification
{
    public function __construct(public Submission $submission, public ApprovalMethod $method) {}

    public function toMail(object $notifiable): MailMessage
    {
        $application = $this->submission->application;
        $title = $application->job->title;
        $words = WorkWording::for($application->job);

        $mail = (new MailMessage)
            ->subject($words->choose('Submission approved: ', 'Job completion confirmed: ').$title)
            ->greeting(MailText::line('Dear :name,', ['name' => $notifiable->name]));

        if ($this->method === ApprovalMethod::Automatic) {
            $mail->line(MailText::line($words->choose(
                'The submission for ":title" was approved automatically',
                'The report for ":title" was confirmed automatically',
            ).' because there was no response within :days days.', ['title' => $title, 'days' => config('gigs.auto_approve_days')]));
        } else {
            $mail->line(MailText::line($words->choose(
                'Your submission for ":title" was approved.',
                'The Contract Entity has confirmed that ":title" is completed.',
            ), ['title' => $title]));
        }

        return $mail
            ->line('The job is now Completed. You will be notified by email once the Contract Entity confirms the payment.')
            ->action('Open job tracker', route('applications.show', $application));
    }
}
