<?php

namespace App\Notifications;

use App\Models\Application;
use App\Support\MailText;
use Illuminate\Notifications\Messages\MailMessage;

class ApplicationCancelled extends GigNotification
{
    public const JOB_CLOSED = 'job_closed';

    public const ACCOUNT_DELETED = 'account_deleted';

    public const JOB_ENDED = 'job_ended';

    public function __construct(public Application $application, public string $reason = self::JOB_CLOSED) {}

    public function toMail(object $notifiable): MailMessage
    {
        $job = $this->application->job;

        return (new MailMessage)
            ->subject('Application cancelled: '.$job->title)
            ->greeting(MailText::line('Dear :name,', ['name' => $notifiable->name]))
            ->line(MailText::line(match ($this->reason) {
                self::ACCOUNT_DELETED => 'The account that posted ":title" was deleted, so your application was cancelled.',
                self::JOB_ENDED => 'The end date of ":title" has passed and no applicant was accepted, so the job was closed and your application was cancelled.',
                default => 'The job ":title" was closed, so your application was cancelled.',
            }, ['title' => $job->title]))
            ->action('Find more jobs', route('worker.jobs.index'));
    }
}
