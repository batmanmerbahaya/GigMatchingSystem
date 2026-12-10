<?php

namespace App\Notifications;

use App\Models\Job;
use App\Support\MailText;
use Illuminate\Notifications\Messages\MailMessage;

class ListingHidden extends GigNotification
{
    public function __construct(public Job $job) {}

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your listing was hidden: '.$this->job->title)
            ->greeting(MailText::line('Dear :name,', ['name' => $notifiable->name]))
            ->line(MailText::line('Your listing ":title" was reported by several users and is now hidden from search.', ['title' => $this->job->title]))
            ->line('A hidden listing cannot be edited and its applicants cannot be accepted. You may close it and post a new one.')
            ->action('View listing', route('employer.jobs.show', $this->job));
    }
}
