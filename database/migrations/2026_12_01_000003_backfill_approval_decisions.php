<?php

use App\Models\ChangeRequest;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Approval decisions are now logged as they are given, so History keeps who
     * approved each version even after the copy changes and the approver's row
     * is reset. Decisions given before that only exist on the rows themselves,
     * and the first copy edit after updating would wipe them. Copy each one into
     * the log now, dated when it was given, so the audit trail starts complete.
     */
    public function up(): void
    {
        $alreadyLogged = DB::table('audit_logs')
            ->where('action', ChangeRequest::DECISION_ACTION)
            ->pluck('new_values')
            ->map(fn ($values) => json_decode((string) $values, true)['approver_id'] ?? null)
            ->filter()
            ->flip();

        $answered = DB::table('change_request_approvers as a')
            ->join('change_requests as r', 'r.id', '=', 'a.change_request_id')
            ->leftJoin('users as u', 'u.id', '=', 'a.recorded_by')
            ->whereIn('a.status', ['approved', 'rejected'])
            ->select('a.*', 'r.reference', 'r.request_type', 'u.name as recorded_by_name')
            ->orderBy('a.id')
            ->get();

        foreach ($answered as $a) {
            if ($alreadyLogged->has($a->id)) {
                continue;
            }

            $said = match (true) {
                $a->status === 'approved' => 'approved',
                $a->request_type === 'content' => 'asked for changes to',
                default => 'rejected',
            };
            $when = $a->responded_at ?? $a->updated_at;

            DB::table('audit_logs')->insert([
                'user_id' => $a->recorded_by,
                'action' => ChangeRequest::DECISION_ACTION,
                'auditable_type' => ChangeRequest::class,
                'auditable_id' => $a->change_request_id,
                'description' => "{$a->name} {$said} {$a->reference}"
                    .($a->recorded_by_name ? " (recorded by {$a->recorded_by_name})" : ''),
                'old_values' => null,
                'new_values' => json_encode([
                    'approver_id' => $a->id,
                    'approver_name' => $a->name,
                    'approver_email' => $a->email,
                    'decision' => $a->status,
                    'notes' => $a->notes,
                    'approved_content_hash' => $a->approved_content_hash,
                    'asked_at' => $a->requested_at ?? $a->created_at,
                    'responded_at' => $when,
                    'recorded_by' => $a->recorded_by_name,
                    // Marks these as copied in, so down() removes only them.
                    'backfilled' => true,
                ]),
                'created_at' => $when,
                'updated_at' => $when,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('audit_logs')
            ->where('action', ChangeRequest::DECISION_ACTION)
            ->get(['id', 'new_values'])
            ->filter(fn ($row) => (json_decode((string) $row->new_values, true)['backfilled'] ?? false) === true)
            ->each(fn ($row) => DB::table('audit_logs')->where('id', $row->id)->delete());
    }
};
