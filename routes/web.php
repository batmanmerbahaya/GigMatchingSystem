<?php

use App\Http\Controllers\ApplicationController;
use App\Http\Controllers\CommentController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FeedbackController;
use App\Http\Controllers\JobController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\WorkController;
use App\Models\Job;
use Illuminate\Support\Facades\Route;

// Welcome page, with the three newest open jobs shown as a stack of cards.
Route::get('/', function () {
    return view('welcome', [
        'sampleJobs' => Job::query()->open()->with('location')->latest()->take(3)->get(),
        'openCount' => Job::query()->open()->count(),
    ]);
})->name('home');

// Lands each user on the home page for their role.
Route::get('/dashboard', DashboardController::class)
    ->middleware('auth')
    ->name('dashboard');

/*
|--------------------------------------------------------------------------
| Gig Worker routes
|--------------------------------------------------------------------------
| role:gig_worker returns 403 to Contract Entities. Applying and reporting
| also need a verified email (verify-later). Policies check ownership and
| the job tracker stage inside each action.
*/
Route::middleware(['auth', 'role:gig_worker'])
    ->prefix('worker')
    ->name('worker.')
    ->group(function () {
        Route::get('/jobs', [JobController::class, 'index'])->name('jobs.index');                       // UC01
        Route::get('/jobs/{job}', [JobController::class, 'show'])->name('jobs.show');                   // UC02
        Route::post('/jobs/{job}/apply', [ApplicationController::class, 'store'])                       // UC03
            ->middleware(['verified', 'throttle:10,1'])
            ->name('jobs.apply');
        Route::post('/jobs/{job}/report', [ReportController::class, 'store'])                           // UC07
            ->middleware(['verified', 'throttle:10,1'])
            ->name('jobs.report');

        Route::get('/applications', [ApplicationController::class, 'index'])->name('applications.index'); // UC05
        Route::patch('/applications/{application}/withdraw', [ApplicationController::class, 'withdraw'])  // UC04
            ->name('applications.withdraw');
        Route::post('/applications/{application}/files', [WorkController::class, 'submitFiles'])        // UC06
            ->middleware('throttle:10,1')
            ->name('applications.files');
        Route::post('/applications/{application}/finish', [WorkController::class, 'finishAsWorker'])
            ->middleware('throttle:10,1')
            ->name('applications.finish');

        Route::get('/history', [ApplicationController::class, 'history'])->name('history');            // UC16
    });

/*
|--------------------------------------------------------------------------
| Contract Entity routes
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'role:contract_entity'])
    ->prefix('employer')
    ->name('employer.')
    ->group(function () {
        Route::get('/jobs', [JobController::class, 'postings'])->name('jobs.index');                    // UC09
        Route::get('/jobs/create', [JobController::class, 'create'])                                    // UC08
            ->middleware('verified')
            ->name('jobs.create');
        Route::post('/jobs', [JobController::class, 'store'])
            ->middleware(['verified', 'throttle:20,1'])
            ->name('jobs.store');
        Route::get('/jobs/{job}', [JobController::class, 'manage'])->name('jobs.show');                 // UC09, UC12
        Route::get('/jobs/{job}/edit', [JobController::class, 'edit'])->name('jobs.edit');              // UC10
        Route::put('/jobs/{job}', [JobController::class, 'update'])
            ->middleware('throttle:20,1')
            ->name('jobs.update');
        Route::get('/jobs/{job}/post-again', [JobController::class, 'repost'])                          // UC08
            ->middleware('verified')
            ->name('jobs.repost');
        Route::patch('/jobs/{job}/close', [JobController::class, 'close'])->name('jobs.close');         // UC11

        Route::patch('/applications/{application}/accept', [ApplicationController::class, 'accept'])    // UC12
            ->name('applications.accept');
        Route::patch('/applications/{application}/reject', [ApplicationController::class, 'reject'])
            ->name('applications.reject');
        Route::patch('/applications/{application}/cancel', [ApplicationController::class, 'cancel'])
            ->name('applications.cancel');
        Route::patch('/applications/{application}/finish', [WorkController::class, 'finishAsEmployer']) // UC13
            ->name('applications.finish');
        Route::patch('/applications/{application}/not-finished', [WorkController::class, 'notFinished'])
            ->name('applications.not-finished');

        Route::get('/history', [JobController::class, 'history'])->name('history');                    // UC16
    });

/*
|--------------------------------------------------------------------------
| Routes for both roles
|--------------------------------------------------------------------------
| Policies make sure only the two parties of a job reach its tracker,
| comments and files.
*/
Route::middleware('auth')->group(function () {
    Route::get('/applications/{application}', [ApplicationController::class, 'show'])->name('applications.show'); // UC17
    Route::post('/applications/{application}/comments', [CommentController::class, 'store'])        // UC18
        ->middleware('throttle:30,1')
        ->name('comments.store');
    Route::post('/applications/{application}/reviews', [FeedbackController::class, 'store'])        // UC19
        ->name('reviews.store');
    Route::get('/users/{user}/reviews', [FeedbackController::class, 'index'])->name('reviews.index'); // UC02, UC12
    Route::get('/files/{file}', [WorkController::class, 'download'])->name('files.download');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');                // UC15
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');       // UC20
});

require __DIR__.'/auth.php';
