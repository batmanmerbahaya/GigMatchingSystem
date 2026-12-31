<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Report listing is gone, because there is no admin to check a report. A
     * hidden job is open again; gigs:close-ended closes it if its end date has
     * passed.
     */
    public function up(): void
    {
        DB::table('jobs')->where('status', 'hidden')->update(['status' => 'open']);

        Schema::table('jobs', function (Blueprint $table) {
            $table->enum('status', ['open', 'in_progress', 'closed'])->default('open')->change();
        });

        Schema::dropIfExists('reports');
    }

    /**
     * The table comes back empty, and no job is hidden.
     */
    public function down(): void
    {
        Schema::table('jobs', function (Blueprint $table) {
            $table->enum('status', ['open', 'in_progress', 'hidden', 'closed'])->default('open')->change();
        });

        Schema::create('reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_id')->constrained('jobs');
            $table->foreignId('user_id')->constrained('users');
            $table->enum('reason', ['scam', 'spam', 'misleading_details', 'inappropriate_content', 'other']);
            $table->text('note')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['job_id', 'user_id']);
        });
    }
};
