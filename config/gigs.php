<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Gig rules
    |--------------------------------------------------------------------------
    |
    | Business rules from the system specification. Values that are still
    | pending a decision can be changed in .env without touching any code.
    |
    */

    'currency' => 'RM',

    // A job may last at most this many days, counting both start and end date.
    'max_job_days' => 30,

    // When only one party has clicked Finish job, the job is Completed after
    // this many days, counted from the click or, if later, from the end date.
    'auto_complete_days' => (int) env('GIG_AUTO_COMPLETE_DAYS', 7),

    // One reminder email goes to the party who has not responded after this
    // many days, counted the same way.
    'finish_reminder_days' => (int) env('GIG_FINISH_REMINDER_DAYS', 5),

    // The home page invites a user to review a Completed job for this many days.
    'review_invite_days' => 7,

    // Reviews of a job stay hidden until both are written, or for this many
    // days after the first one.
    'review_hidden_days' => 7,

    // The average is shown from this many ratings. Before that a user is New.
    'review_min_ratings' => 3,

    // A listing is hidden once this many distinct users report it. Section 8.
    'report_threshold' => (int) env('GIG_REPORT_THRESHOLD', 3),

    // Files sent with Submit files. Section 5.
    'submissions' => [
        'max_files' => 5,
        'max_file_kb' => 10240,
        'extensions' => ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png', 'gif', 'webp', 'zip'],
    ],

];
