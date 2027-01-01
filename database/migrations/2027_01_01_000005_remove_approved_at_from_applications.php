<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * approved_at was from when the Contract Entity approved a submission. It
     * was saved at the same moment as completed_at and nothing read it.
     */
    public function up(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->dropColumn('approved_at');
        });
    }

    public function down(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->timestamp('approved_at')->nullable()->after('end_note');
        });

        DB::table('applications')->where('stage', 'completed')->update(['approved_at' => DB::raw('completed_at')]);
    }
};
