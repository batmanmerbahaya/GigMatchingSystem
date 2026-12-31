<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The comments table only holds the Not finished notes now. They are not
     * replies and do not belong to a submission.
     */
    public function up(): void
    {
        Schema::table('comments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parent_id');
        });

        Schema::table('comments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('submission_id');
        });
    }

    /**
     * The columns come back empty.
     */
    public function down(): void
    {
        Schema::table('comments', function (Blueprint $table) {
            $table->foreignId('submission_id')->nullable()->after('application_id')->constrained('submissions');
            $table->foreignId('parent_id')->nullable()->after('submission_id')->constrained('comments');
        });
    }
};
