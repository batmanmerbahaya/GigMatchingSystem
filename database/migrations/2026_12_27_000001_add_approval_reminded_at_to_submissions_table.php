<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * When the approval reminder was sent, so each submission gets exactly
     * one. Finish Job is gone, so jobs whose work was already approved but
     * not finished move to Completed, using the time of that submission.
     */
    public function up(): void
    {
        Schema::table('submissions', function (Blueprint $table) {
            $table->timestamp('approval_reminded_at')->nullable()->after('submitted_at');
        });

        $approved = DB::table('applications')->where('stage', 'accepted')->whereNotNull('approved_at')->get(['id', 'approved_at']);

        foreach ($approved as $application) {
            $submittedAt = DB::table('submissions')
                ->where('application_id', $application->id)
                ->where('status', 'approved')
                ->max('submitted_at');

            DB::table('applications')->where('id', $application->id)->update([
                'stage' => 'completed',
                'completed_at' => $submittedAt ?? $application->approved_at,
            ]);
        }
    }

    /**
     * Removes the column. Jobs moved to Completed stay there.
     */
    public function down(): void
    {
        Schema::table('submissions', function (Blueprint $table) {
            $table->dropColumn('approval_reminded_at');
        });
    }
};
