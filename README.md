# Gig Matching System

Web-Based Gig Matching System with Faceted Search and Job Tracking. Final Year Project, UiTM Jasin.

Gig Workers search and apply for short-term jobs of up to 30 days. Contract Entities post jobs, accept one Gig Worker, and both parties click Finish job when the job is over. Payment is arranged outside the system. Built with Laravel 13, Blade, custom CSS and JavaScript, and MySQL.

## Quick start

```powershell
php artisan migrate:fresh --seed   # wipes all data, then seeds locations and demo data
php artisan serve                  # http://localhost:8000
php artisan schedule:work          # in a second terminal: automatic closing, Finish job reminders and automatic completion
```

### Demo accounts

All demo accounts use the password `Password123`.

| Email | Name | Role | What is seeded |
|---|---|---|---|
| employer@example.com | Rosli Hassan (Kopitiam Jasin Enterprise) | Contract Entity, business | Open jobs, two applicants on "Event crew", a poster job where the Gig Worker has submitted two drafts and clicked Finish job, past jobs, an average rating of 4.3 |
| employer2@example.com | Aisyah Rahman | Contract Entity, individual | Open jobs, a job that starts in 4 days and can still be cancelled, completed jobs, one of them ready for feedback. Shown as New, with 2 reviews |
| worker@example.com | Nurul Aina | Gig Worker | One application waiting, one job in progress, one completed job ready for feedback, one withdrawn application, an average rating of 4.7 |
| worker2@example.com | Hafiz Kamal | Gig Worker | One application waiting, one accepted job that has not started, one rejected application, two cancelled jobs, and a review from Aisyah Rahman that stays hidden until Hafiz writes one or 7 days have passed. Shown as New, with 2 reviews |

Every seeded job, application message, submission note, review and bio is written as a real one would be, so pages are ready for screenshots. The three submitted files are real pictures, copied from `database/seeders/files`. All dates are counted from the day of seeding, so open jobs close as the days pass. Seed again on the day of a demo for fresh dates.

To see the date warning in Find Jobs, log in as worker@example.com and open "Wedding card and signage design". It overlaps the poster job.

## Setup this machine still needs

1. **Upload limits.** Submit files allows 5 files of 10 MB each. In `C:\Program Files\php-8.5.8\php.ini`, set the lines below, then restart `php artisan serve`.

   ```ini
   upload_max_filesize = 10M
   post_max_size = 55M
   ```

2. **Gmail.** Emails go to `storage/logs/laravel.log` until you add your Gmail address and a Google App Password to `.env`. The `.env.example` file shows the lines to change.
3. **Scheduler.** Automatic closing, Finish job reminders and automatic completion only run while `php artisan schedule:work` is running, or when Windows Task Scheduler runs `php artisan schedule:run` every minute.

## Rules that can be changed without code

These live in `config/gigs.php`. The two in capital letters are set in `.env`.

| Setting | Default | Meaning |
|---|---|---|
| GIG_AUTO_COMPLETE_DAYS | 7 | When only one party has clicked Finish job, the job is Completed after this many days, counted from the click, or from the end date if the click was earlier |
| GIG_FINISH_REMINDER_DAYS | 5 | One reminder email to the party who has not responded, counted the same way. Checked every hour from 8:00 to 21:00, so a reminder due while the computer was off goes out the next time the scheduler runs. Never sent twice for the same click (`applications.finish_reminded_at`) |
| max_job_days | 30 | Longest job, counting both the start and end date |
| review_hidden_days | 7 | Reviews of a job stay hidden for this many days, unless both are written earlier |
| review_min_ratings | 3 | The average is shown from this many ratings. Before that the user is shown as New |
| review_invite_days | 7 | The home page invites a user to review a Completed job for this many days |

## Database

Ten tables: users, gig_workers, contract_entities, locations, jobs, applications, submissions, submission_files, not_finished_answers, reviews. Category is an ENUM on jobs, so there is no category table. Locations are seeded with Malaysian states and districts.

Where Laravel conventions are kept, the ERD names map like this:

| ERD | Code |
|---|---|
| USER.user_id, JOB.job_id and every other `<table>_id` primary key | `id` on each table. Foreign keys keep the ERD names, such as `job_id` and `application_id` |
| USER.full_name | users.name |
| USER.password_hash | users.password, nullable so it can be cleared on account deletion |
| USER.created_at | users.created_at and users.updated_at |
| not in ERD | users.remember_token, for "remember me" |
| Singular table names | Plural table names, such as `jobs` and `submission_files` |

Laravel's database queue also wants a table called `jobs`, so the queue stays on `sync`. Emails are sent immediately.

## Use cases

| ID | Use case | Where |
|---|---|---|
| UC01 | Search Job | JobController@index |
| UC02 | View Job Details | JobController@show |
| UC03 | Apply Job | ApplicationController@store |
| UC04 | Withdraw Application | ApplicationController@withdraw |
| UC05 | View Application | ApplicationController@index and @show |
| UC06 | Submit files and Finish job, by the Gig Worker | WorkController@submitFiles and @finishAsWorker |
| UC07 | Report Listing | Removed on 1 January 2027 |
| UC08 | Post Job, also Post this job again | JobController@create, @repost and @store |
| UC09 | View Posted Job | JobController@postings and @manage |
| UC10 | Edit Posted Job | JobController@edit and @update |
| UC11 | Close Job, also Cancel job for an accepted job | JobController@close and ApplicationController@cancel |
| UC12 | Review Applicants | ApplicationController@accept and @reject |
| UC13 | Finish job and Not finished, by the Contract Entity | WorkController@finishAsEmployer and @notFinished |
| UC14 | Confirm Payment | Removed on 31 December 2026 |
| UC15 | Manage Profile | ProfileController@edit and @update |
| UC16 | View History | ApplicationController@history and JobController@history |
| UC17 | Track Job Progress | ApplicationController@show |
| UC18 | Post Comment | Removed on 1 January 2027. The answers Not finished are in the not_finished_answers table |
| UC19 | Give Feedback, also reading reviews | FeedbackController@store and @index |
| UC20 | Delete Account | ProfileController@destroy |

The job tracker rules from spec section 4 are in `app/Policies/ApplicationPolicy.php`. From the start date both parties can click Finish job, and the job is Completed and closed once both have. If the other party does not respond, the job is Completed automatically. Nobody is stopped from posting or applying in the meantime. Before the start date the Contract Entity can cancel an accepted job instead, which closes it and hides the phone numbers again. The next listing can be started with Post this job again, which copies the details and leaves the dates empty. Every move is made by `app/Support/JobTracker.php`, which locks the job, checks the rule again, saves and then sends the emails, so two people acting at the same moment cannot break a job. Give Feedback is outside it, because it does not move the job. Scheduled tasks are `gigs:close-ended` (closes jobs whose end date has passed with nobody accepted), `gigs:finish-reminders` and `gigs:auto-complete`.

**Reviews.** Both parties can review each other once the job is Completed, or when it was cancelled after acceptance. The reviews of a job stay hidden until both are written or 7 days have passed since the first, and the other party is emailed only the date. A Gig Worker can then read the reviews of any Contract Entity, and a Contract Entity those of a Gig Worker who applied for one of its jobs (`app/Policies/UserPolicy.php`). The average appears from 3 ratings and leaves out cancelled jobs. Before that the user is shown as New. The numbers are in `config/gigs.php`.

**Emails.** Every email is listed in `app/Notifications`. Names, job titles, messages and notes in them go through `App\Support\MailText`, so whatever people type is shown as plain text and never becomes a link or a picture. If an email can't be sent, the action still goes ahead and the failure is written to the log (`App\Support\Notifier`); Forgot password and Resend link say "try again in a few minutes" instead. Forgot password gives the same answer whether or not an account uses the email.

## Security

- **Role-based access.** `role:gig_worker` and `role:contract_entity` middleware return 403 across roles. Policies check ownership and the tracker stage on every action.
- **Verify-later email.** Accounts work straight away. Posting and applying need a verified email.
- **Private files.** Uploads are stored in `storage/app/private` and only the two parties of a job can download them.
- **Validation.** Every form goes through a Form Request. Eloquent bindings prevent SQL injection and Blade escaping prevents stored XSS.
- **Headers and sessions.** A strict Content-Security-Policy with no inline scripts or styles, CSRF tokens on every form, bcrypt password hashing and rate limits on login, registration, posting and applying.
- **Fixed details.** The role, name, email, account type and organisation name are set at registration and cannot be changed. The profile page is read only until Edit profile is clicked, and then only the phone number and the bio can be changed.
- **Personal data.** Phone numbers are shown only after acceptance. Deleting an account anonymises the name, email, phone and profile but keeps job records for the other party.

## Interface

- **Logo.** A job ticket with an amber spark, matching the ticket-style job cards. Drawn inline by `<x-logo>`. Files for the report and slides are in `public/images` (`logo.svg`, `logo-on-teal.svg` for teal or dark backgrounds, `logo-512.png`). Tab and home-screen icons are `public/favicon.svg`, `public/favicon.ico` and `public/apple-touch-icon.png`.
- **Look.** Deep teal for actions, amber for pay and ratings, and job tickets: torn edges, dashed tear lines and cut-out corners. Colours, corners and spacing are variables at the top of `public/css/app.css`. Each part of the look has its own file:

  | File | What it styles |
  |---|---|
  | `public/css/app.css` | Colours, buttons, forms, tables, job details, tracker, skeletons |
  | `public/css/tickets.css` | The torn page inside the app, the green stub, Coming up, My Postings |
  | `public/css/find.css` | The Find Jobs search, the job tickets and the details that open from them |
  | `public/css/gate.css` | The Log in / Sign up ticket and the piece that flies to the next page |
  | `public/css/home.css` | The homepage town, How it works, the closing strip |

- **Font.** Plus Jakarta Sans, stored in `public/fonts` so it works offline and with the Content-Security-Policy. SIL Open Font Licence, see `public/fonts/OFL-plus-jakarta-sans.txt`.
- **Icons.** Line icons from [Lucide](https://lucide.dev) (ISC licence), drawn inline through `<x-icon name="...">`. The paths are in `app/Support/Icons.php`. Each job category has its own icon and tint (`JobCategory::icon()` and `tone()`).
- **Homepage.** A small Malaysian town behind the hero shows day, evening or night by Malaysia's clock (`App\Support\DayPart`). Shop lights come on and palm trees sway where the mouse passes (`public/js/town.js`), and a rider passes by. How it works is a road with four kilometre stones, one set of stops for both roles with nothing to click, so a visitor who is not logged in only reads the page. The three newest jobs never cover each other's pay.
- **Log in and Sign up.** One job ticket: Log in on the front, Sign up on the back. Clicking Sign up turns it over and it grows to fit (0.6 s), and the address changes, so Back turns it back. Sign up comes in two short steps and the ticket prints the name and role while you type. Both forms have show password, a Caps Lock warning, checks while typing and, for new passwords, a checklist of the server's three rules. The form is sent in the background (`public/js/gate.js`; the controllers answer JSON when asked): a wrong password or a used email shows under its box and nothing typed is lost. Only when the server accepts does the ticket tear; the torn piece then flies to the next page and becomes its green stub (`public/js/landing.js`). It never keeps a password. Forgot, Reset and Verify use the same ticket. Without JavaScript they are normal pages.
- **Inside the app.** Every page is a torn ticket: mint paper on top, warmer paper below. Find Jobs and My Postings start with the green stub, which shows what needs you first (`App\Support\UpNext`, same size for every message), and Coming up beside it, your next two jobs (`App\Support\ComingUp`). With nothing coming up, the stub takes the full width. On small screens Coming up is under the stub. `App\Support\NextStep` decides whose turn it is on each job, and every page asks it, so they always agree. My Postings lists each job as a ticket.
- **Find Jobs.** The search is four tickets, What, Where, When and Pay, with a green Search stub. Where, When and Pay open panels that never move the page; they show how many jobs your choices would find before you apply them. Pay starts with Any, Per hour, Per day or Fixed, because those amounts can't be compared, then a two-handle slider with a dot for every matching gig (`JobController::payRange`). Results, chips, sorting and pages update in place, nine jobs a page. Sorting is a row of four choices on computers and tablets, and a small ticket on phones whose list slides up from the bottom; until a pay type is chosen, the list says that per hour, per day and fixed pay are mixed. Each job is a ticket with its pay on a side stub; clicking it rips the stub off and the stub opens into the job's details, which stay frozen under the top bar while you scroll (on phones they fill the screen, and Back closes them). A job whose dates overlap an accepted job shows "You already have a job on these dates", and the Gig Worker can still apply. There is no separate job details page: the address of a job opens Find Jobs with that job in the panel, and the job description is also on the Gig Worker's job tracker (About this job). Opening a job that is no longer open returns to Find Jobs with a message. Without JavaScript the plain filter boxes and pages still work, but a job cannot be opened.
- **Top bar and account menu.** Your name opens your account menu, a paper ticket: your details, Manage your profile, and Log out as the strip you tear off. On phones and tablets there is no menu button: your avatar sits on the far right, and the pages are in a bar frozen to the bottom of the screen. It steps aside while you type and under full-screen panels, and pages leave room for it.
- **Phones.** Buttons and fields are at least 44 pixels high (small buttons 40), and field text is 16 pixels so that an iPhone does not zoom. On phones and tablets each applicant on Posted Job is a card with Accept and Reject in view. After acceptance, the phone number on the job tracker can be pressed to call.
- **Notes on the job.** The job tracker has no chat. The Gig Worker can add a note to Submit files, and the Contract Entity can add one to Not finished. Both parties see them there. Everything else goes by phone or WhatsApp.
- **Submit files and Finish job.** Submit files sends a draft or finished work, any number of times, and needs no response. Finish job is only a click that says the job is over; it asks the other party to respond and starts the seven days.
- **Same buttons for every category.** Submit files, Finish job and Not finished are the same for every job. Only the hints for Submit files and the warning before finishing without files differ between online jobs (Design & Digital, Data Entry & Admin) and in-person jobs. They live in `app/Support/WorkWording.php`.
- **Wording.** Formal throughout: no contractions or exclamations, and sentences name the roles (Contract Entity, Gig Worker). Statuses use Pending decision, Accepted (In progress for the Contract Entity), Awaiting response and Not finished. Emails open with "Dear name,". Page text is in the Blade views, server messages in the controllers, step wording in `app/Support/NextStep.php`.
- **Loading and confirmations.** Skeleton screens in the shape of each page show while pages load. Forms with `data-confirm` open a styled dialog, and short messages appear as a toast.
- **Motion.** Everything that moves is skipped when the device asks for less motion, and nothing that moves is needed to use the app.

## Tests

```powershell
php artisan test
```

The tests cover registration, roles, posting and editing rules, search facets, every tracker transition, file validation and privacy, feedback and account deletion. `SubmitFilesTest` covers Submit files. `ReviewTest` covers when reviews appear, who can read them and the average. `FinishJobTest` covers Finish job, Not finished, the reminder and the automatic completion, and `FinishJobMigrationTest` covers jobs that were under way before them. `PageRenderTest` loads the demo data, opens every page for both roles and checks that the data follows the rules. `TicketInterfaceTest` covers the stub, Coming up, the time of day, the search count and the Log in / Sign up ticket. `NextStepTest` covers whose turn it is, for both roles at every stage, and that the pages agree. `JobEndDateTest` covers closing after the end date. `CancelJobTest` covers Cancel job and Post this job again. `ReasonTest` covers the reasons for Withdraw, Reject, Close job, Cancel job and Not finished. `JobTrackerClashTest` covers two people acting on the same job at the same moment. `RemovedFeaturesTest` covers what is left after the comment box and Report listing were removed. `EmailTest` covers plain text in emails, sending failures and the links in the emails.
