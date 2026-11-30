<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * When the approver was last emailed asking for a decision. Null means
     * they have not been asked about the current version yet, which is what
     * "Send for approval" looks for so nobody is emailed twice.
     */
    public function up(): void
    {
        Schema::table('change_request_approvers', function (Blueprint $table) {
            $table->timestamp('requested_at')->nullable();
        });

        // Until now every approver with an email was emailed the moment they
        // were added, so the row's creation time is when they were asked.
        DB::table('change_request_approvers')
            ->whereNotNull('email')
            ->update(['requested_at' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        Schema::table('change_request_approvers', function (Blueprint $table) {
            $table->dropColumn('requested_at');
        });
    }
};
