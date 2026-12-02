<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Content now needs one clinician's approval: the first answer decides. On
 * open requests where someone has already approved the copy as it stands,
 * withdraw the links the other clinicians still hold, as approving now does.
 * Nobody is emailed — they were asked under the old rule, and their link now
 * simply stops working. Statuses are left alone: the request page says the
 * copy is signed off and to move it to Approved.
 */
return new class extends Migration
{
    public function up(): void
    {
        $requests = DB::table('change_requests')
            ->where('request_type', 'content')
            ->whereNotIn('status', ['done', 'declined', 'cancelled'])
            ->whereNotNull('draft_content')
            ->get(['id', 'draft_content']);

        foreach ($requests as $request) {
            $hash = hash('sha256', $request->draft_content);

            $approved = DB::table('change_request_approvers')
                ->where('change_request_id', $request->id)
                ->where('status', 'approved')
                ->where('approved_content_hash', $hash)
                ->exists();
            $rejected = DB::table('change_request_approvers')
                ->where('change_request_id', $request->id)
                ->where('status', 'rejected')
                ->exists();

            if ($approved && ! $rejected) {
                DB::table('change_request_approvers')
                    ->where('change_request_id', $request->id)
                    ->where('status', 'pending')
                    ->whereNotNull('token')
                    ->update(['token' => null]);
            }
        }
    }

    public function down(): void
    {
        // Withdrawn links are not restored: their holders were never told they
        // had been withdrawn, but a new link means a new email anyway.
    }
};
