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

// Complete jobs where only one party clicked Finish job and the other did not
// respond within gigs.auto_complete_days.
Schedule::command('gigs:auto-complete')->hourly()->withoutOverlapping();

// Remind the party who has not responded once, after gigs.finish_reminder_days
// (applications.finish_reminded_at). A reminder that came due while the computer
// was off goes out the next time the scheduler runs, but never at night.
Schedule::command('gigs:finish-reminders')->hourly()->between('8:00', '21:00')->withoutOverlapping();
