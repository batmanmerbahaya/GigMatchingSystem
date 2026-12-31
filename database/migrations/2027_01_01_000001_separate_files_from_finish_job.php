<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Submit files and Finish job are two separate actions. A submission is now
     * only a note with files, and a Finish job click makes none.
     *
     * The answer Not finished used to be the status of a submission. It is now
     * the Contract Entity's note itself: a comment with a reason. Notes from
     * before reasons existed get Other, for which the note is the reason.
     * Clicks that carried neither a note nor a file are removed, because they
     * hold nothing. When the job was finished is saved with the application.
     */
    public function up(): void
    {
        Schema::table('comments', function (Blueprint $table) {
            $table->string('return_reason', 40)->nullable()->after('body');
        });

        $returned = DB::table('submissions')
            ->join('applications', 'applications.id', '=', 'submissions.application_id')
            ->join('jobs', 'jobs.id', '=', 'applications.job_id')
            ->where('submissions.status', 'changes_requested')
            ->get(['submissions.id', 'submissions.return_reason', 'jobs.user_id']);

        foreach ($returned as $submission) {
            // The first note by the Contract Entity about it. Later ones are ordinary comments.
            $note = DB::table('comments')
                ->where('submission_id', $submission->id)
                ->where('user_id', $submission->user_id)
                ->whereNull('parent_id')
                ->min('id');

            DB::table('comments')->where('id', $note)->update(['return_reason' => $submission->return_reason ?? 'other']);
        }

        $empty = DB::table('submissions')
            ->whereNull('note')
            ->whereNotIn('id', DB::table('submission_files')->select('submission_id'))
            ->pluck('id');

        DB::table('comments')->whereIn('submission_id', $empty)->update(['submission_id' => null]);
        DB::table('submissions')->whereIn('id', $empty)->delete();

        Schema::table('submissions', function (Blueprint $table) {
            $table->dropIndex(['status', 'submitted_at']);
        });

        Schema::table('submissions', function (Blueprint $table) {
            $table->dropColumn(['status', 'return_reason']);
        });
    }

    /**
     * Every Finish job click needs a submission again, so an open click gets
     * an empty one.
     */
    public function down(): void
    {
        Schema::table('submissions', function (Blueprint $table) {
            $table->enum('status', ['pending', 'approved', 'changes_requested'])->default('changes_requested')->after('note');
            $table->string('return_reason', 40)->nullable()->after('status');
            $table->index(['status', 'submitted_at']);
        });

        foreach (DB::table('comments')->whereNotNull('return_reason')->whereNotNull('submission_id')->get() as $note) {
            DB::table('submissions')->where('id', $note->submission_id)->update(['return_reason' => $note->return_reason]);
        }

        DB::table('submissions')
            ->whereIn('application_id', DB::table('applications')->where('stage', 'completed')->select('id'))
            ->update(['status' => 'approved']);

        foreach (DB::table('applications')->where('stage', 'accepted')->whereNotNull('worker_finished_at')->get() as $application) {
            DB::table('submissions')->insert([
                'application_id' => $application->id,
                'status' => 'pending',
                'submitted_at' => $application->worker_finished_at,
            ]);
        }

        Schema::table('comments', function (Blueprint $table) {
            $table->dropColumn('return_reason');
        });
    }
};
