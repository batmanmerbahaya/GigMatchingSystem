<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The reason for Withdraw, Reject, Cancel job, Close job and Not finished
     * (App\Enums\Reason). The notes hold the user's own words for Other. Not
     * finished has none, because its comment is already required. Records from
     * before this have no reason.
     */
    public function up(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->string('end_reason', 40)->nullable()->after('ended_at');
            $table->string('end_note', 500)->nullable()->after('end_reason');
        });

        Schema::table('jobs', function (Blueprint $table) {
            $table->string('close_reason', 40)->nullable()->after('status');
            $table->string('close_note', 500)->nullable()->after('close_reason');
        });

        Schema::table('submissions', function (Blueprint $table) {
            $table->string('return_reason', 40)->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('applications', fn (Blueprint $table) => $table->dropColumn(['end_reason', 'end_note']));
        Schema::table('jobs', fn (Blueprint $table) => $table->dropColumn(['close_reason', 'close_note']));
        Schema::table('submissions', fn (Blueprint $table) => $table->dropColumn('return_reason'));
    }
};
