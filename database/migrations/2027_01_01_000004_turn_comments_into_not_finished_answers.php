<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The comments table held only the answers Not finished, so it is now
     * named after them. Every answer has a reason, the note is optional and
     * the writer is always the owner of the job, so it is not saved again.
     * Messages from the old comment box have no reason and no page shows
     * them. They are not copied.
     */
    public function up(): void
    {
        Schema::create('not_finished_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->constrained('applications');
            $table->string('reason', 40);
            $table->text('note')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        DB::table('not_finished_answers')->insertUsing(
            ['id', 'application_id', 'reason', 'note', 'created_at'],
            DB::table('comments')->whereNotNull('return_reason')->orderBy('id')
                ->select('id', 'application_id', 'return_reason', DB::raw("nullif(body, '')"), 'created_at'),
        );

        Schema::drop('comments');
    }

    public function down(): void
    {
        Schema::create('comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->constrained('applications');
            $table->foreignId('user_id')->constrained('users');
            $table->text('body');
            $table->string('return_reason', 40)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        DB::table('comments')->insertUsing(
            ['id', 'application_id', 'user_id', 'body', 'return_reason', 'created_at'],
            DB::table('not_finished_answers')
                ->join('applications', 'applications.id', '=', 'not_finished_answers.application_id')
                ->join('jobs', 'jobs.id', '=', 'applications.job_id')
                ->orderBy('not_finished_answers.id')
                ->select('not_finished_answers.id', 'not_finished_answers.application_id', 'jobs.user_id', DB::raw("coalesce(not_finished_answers.note, '')"), 'not_finished_answers.reason', 'not_finished_answers.created_at'),
        );

        Schema::drop('not_finished_answers');
    }
};
