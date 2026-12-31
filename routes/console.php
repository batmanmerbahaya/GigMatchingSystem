<?php

use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Scheduled tasks
|--------------------------------------------------------------------------
| Run "php artisan schedule:work" during development, or point Windows
| Task Scheduler at "php artisan schedule:run" every minute.
*/

// Close jobs whose end date has passed with nobody accepted. Search, Apply and
// Accept check the date themselves, so a late run never leaves an old job open.
Schedule::command('gigs:close-ended')->hourly()->withoutOverlapping();

// Approve submissions that had no response within gigs.auto_approve_days.
Schedule::command('gigs:auto-approve')->hourly();

// Remind employers once, gigs.approval_reminder_days after a submission, that it
// is about to be approved automatically (submissions.approval_reminded_at).
Schedule::command('gigs:approval-reminders')->hourly()->between('8:00', '21:00')->withoutOverlapping();

// Remind employers to confirm payment gigs.payment_reminder_days after the
// completion time. Each job gets one reminder (payment_reminded_at), so it can
// run every hour: a reminder that came due while the computer was off goes out
// the next time the scheduler runs, but never at night.
Schedule::command('gigs:payment-reminders')->hourly()->between('8:00', '21:00')->withoutOverlapping();
