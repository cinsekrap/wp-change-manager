<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Funding approval is gone: the Funding page, funding rounds, funding
     * approvers, the Awaiting Funding status and the estimated hours they ran on.
     * The process never took hold in practice.
     *
     * Content waiting for funding goes back to Sized Up, where the team decides
     * when to start writing. The move is logged like any other status change, so
     * each request's history still says where it had been. Requests on hold or
     * awaiting a reply from Awaiting Funding resume to Sized Up as well.
     */
    public function up(): void
    {
        $now = now();

        $waiting = DB::table('change_requests')->where('status', 'awaiting_funding')->pluck('id');

        foreach ($waiting as $id) {
            DB::table('change_request_status_log')->insert([
                'change_request_id' => $id,
                'user_id' => null,
                'old_status' => 'awaiting_funding',
                'new_status' => 'scoped',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        DB::table('change_requests')->whereIn('id', $waiting)->update(['status' => 'scoped', 'updated_at' => $now]);
        DB::table('change_requests')->where('previous_status', 'awaiting_funding')->update(['previous_status' => 'scoped']);

        // Saved wording for the two emails that no longer exist.
        DB::table('settings')->whereIn('key', [
            'email_funding_requested_subject',
            'email_funding_requested_body',
            'email_content_awaiting_funding_subject',
            'email_content_awaiting_funding_body',
        ])->delete();

        Schema::dropIfExists('funding_round_items');
        Schema::dropIfExists('funding_rounds');
        Schema::dropIfExists('funding_approvers');

        if (Schema::hasColumn('change_requests', 'estimated_hours')) {
            Schema::table('change_requests', function (Blueprint $table) {
                $table->dropColumn('estimated_hours');
            });
        }
    }

    public function down(): void
    {
        // The tables and column dropped here held data that cannot be brought
        // back; restore from the pre-update backup if it is needed.
    }
};
