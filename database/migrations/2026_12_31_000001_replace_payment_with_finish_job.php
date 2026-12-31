<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Finish job: when each party clicked, and when the other was reminded.
     *
     * Confirm Payment and the Rated stage are gone, so Completed is the last
     * stage and closes the job. Work that was waiting for approval becomes a
     * Finish job click by the Gig Worker. The note with it is now optional.
     */
    public function up(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->timestamp('worker_finished_at')->nullable()->after('accepted_at');
            $table->timestamp('employer_finished_at')->nullable()->after('worker_finished_at');
            $table->timestamp('finish_reminded_at')->nullable()->after('employer_finished_at');
        });

        $pending = DB::table('submissions')
            ->join('applications', 'applications.id', '=', 'submissions.application_id')
            ->where('submissions.status', 'pending')
            ->where('applications.stage', 'accepted')
            ->get(['submissions.application_id', 'submissions.submitted_at', 'submissions.approval_reminded_at']);

        foreach ($pending as $submission) {
            DB::table('applications')->where('id', $submission->application_id)->update([
                'worker_finished_at' => $submission->submitted_at,
                'finish_reminded_at' => $submission->approval_reminded_at,
            ]);
        }

        DB::table('applications')->whereIn('stage', ['confirmed', 'rated'])->update(['stage' => 'completed']);

        DB::table('jobs')
            ->whereIn('id', fn (Builder $query) => $query->select('job_id')->from('applications')->where('stage', 'completed'))
            ->update(['status' => 'closed']);

        Schema::table('applications', function (Blueprint $table) {
            $table->enum('stage', ['applied', 'accepted', 'completed', 'withdrawn', 'rejected', 'cancelled'])
                ->default('applied')->change();
        });

        Schema::table('applications', function (Blueprint $table) {
            $table->dropColumn(['confirmed_at', 'rated_at', 'payment_reminded_at']);
        });

        Schema::table('submissions', function (Blueprint $table) {
            $table->text('note')->nullable()->change();
        });

        Schema::table('submissions', function (Blueprint $table) {
            $table->dropColumn('approval_reminded_at');
        });
    }

    /**
     * Completed jobs are closed, so they go back to Payment confirmed. The
     * times of payment and rating, and which jobs were at Rated, are lost.
     */
    public function down(): void
    {
        Schema::table('submissions', function (Blueprint $table) {
            $table->timestamp('approval_reminded_at')->nullable()->after('submitted_at');
        });

        DB::table('submissions')->whereNull('note')->update(['note' => '']);

        Schema::table('submissions', function (Blueprint $table) {
            $table->text('note')->nullable(false)->change();
        });

        Schema::table('applications', function (Blueprint $table) {
            $table->enum('stage', ['applied', 'accepted', 'completed', 'confirmed', 'rated', 'withdrawn', 'rejected', 'cancelled'])
                ->default('applied')->change();
            $table->timestamp('payment_reminded_at')->nullable()->after('completed_at');
            $table->timestamp('confirmed_at')->nullable()->after('payment_reminded_at');
            $table->timestamp('rated_at')->nullable()->after('confirmed_at');
        });

        DB::table('applications')->where('stage', 'completed')
            ->update(['stage' => 'confirmed', 'confirmed_at' => DB::raw('completed_at')]);

        Schema::table('applications', function (Blueprint $table) {
            $table->dropColumn(['worker_finished_at', 'employer_finished_at', 'finish_reminded_at']);
        });
    }
};
