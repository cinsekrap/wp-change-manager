<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\ContentPublished;
use App\Mail\RequestAssigned;
use App\Mail\RequestStatusChanged;
use App\Models\ChangeRequest;
use App\Models\ChangeRequestStatusLog;
use App\Models\EmailLog;
use App\Models\User;
use App\Services\ApprovalWorkflowService;
use App\Services\AuditService;
use Illuminate\Http\Request;

class BulkActionController extends Controller
{
    /**
     * Statuses that can be set on several requests at once. The rest each need
     * something per request that a bulk action cannot carry: a reason (declined,
     * cancelled, on hold), a question (awaiting user) or a date (scheduled).
     */
    public const STATUSES = [
        'suggested', 'scoped', 'in_progress', 'awaiting_approval',
        'requested', 'requires_referral', 'referred', 'approved', 'training', 'trained', 'done',
        'investigating', 'confirmed', 'planned', 'in_development',
    ];

    public function bulkUpdateStatus(Request $request)
    {
        $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer|exists:change_requests,id',
            'status' => 'required|in:' . implode(',', self::STATUSES),
        ]);

        $newStatus = $request->status;
        $updated = 0;
        $skips = [];

        foreach (ChangeRequest::whereIn('id', $request->ids)->get() as $cr) {
            $oldStatus = $cr->status;
            // Named in this row's own lane: content that is done is "Live".
            $newLabel = ChangeRequest::statusLabel($newStatus, $cr->request_type);

            // Checked in this order so each skip names the real reason: a lane
            // mismatch used to be reported as "outstanding approvals", and content
            // with nobody asked to sign it off is not waiting on anyone.
            $reason = match (true) {
                $oldStatus === $newStatus => "already {$newLabel}",
                !in_array($newStatus, $cr->statusOptions()) => "{$newLabel} is not a step for {$cr->request_type} requests",
                in_array($newStatus, ChangeRequest::POST_REFERRED_STATUSES) && !$cr->canMovePastReferred() => $cr->approvalBlockReason() ?? 'still waiting on approval',
                default => null,
            };

            if ($reason !== null) {
                $skips[] = ['reference' => $cr->reference, 'reason' => $reason];
                continue;
            }

            // As the single-request form: none of the bulk statuses carries a
            // reason or a date, and leaving Scheduled restarts the SLA clock.
            $cr->update([
                'status' => $newStatus,
                'rejection_reason' => null,
                'scheduled_date' => null,
            ]);

            // Mark any unresolved items as not done when closing a request,
            // and clear pending approval tokens so stale links die with it
            if (in_array($newStatus, ChangeRequest::TERMINAL_STATUSES)) {
                $cr->items()->where('status', 'in_progress')->update(['status' => 'not_done']);
                $cr->approvers()->where('status', 'pending')->update(['token' => null]);
            }

            ChangeRequestStatusLog::create([
                'change_request_id' => $cr->id,
                'user_id' => auth()->id(),
                'old_status' => $oldStatus,
                'new_status' => $newStatus,
            ]);

            AuditService::log(
                action: 'status_changed',
                model: $cr,
                description: "Bulk status change on {$cr->reference}: {$oldStatus} → {$newStatus}",
                oldValues: ['status' => $oldStatus],
                newValues: ['status' => $newStatus],
            );

            $this->notifyRequester($cr, $oldStatus, $newStatus);

            if ($newStatus === 'approved' && $cr->isAccessRequest()) {
                ApprovalWorkflowService::startTraining($cr, auth()->id());
            }

            if ($newStatus === 'done') {
                ApprovalWorkflowService::notifyAccessGranted($cr);
            }

            $updated++;
        }

        return response()->json([
            'success' => true,
            'message' => $this->summary($updated, $skips),
            'updated' => $updated,
            'skipped' => count($skips),
            'skips' => $skips,
        ]);
    }

    /**
     * The same emails a single status change sends, so selecting several
     * requests is not a quiet way round telling their requesters.
     */
    private function notifyRequester(ChangeRequest $cr, string $oldStatus, string $newStatus): void
    {
        // On hold has its own email, but needs a reason, so it is never set in bulk.
        if ($newStatus === 'done' && $cr->isContentRequest()) {
            // Content going live tells the suggester, and everyone watching it, where it landed.
            EmailLog::dispatch($cr->requester_email, new ContentPublished($cr), $cr);

            $cr->watchers()->confirmed()->get()
                ->reject(fn ($w) => $w->email === $cr->requester_email)
                ->each(fn ($w) => EmailLog::dispatch($w->email, new ContentPublished($cr, $w), $cr));
        } else {
            EmailLog::dispatch($cr->requester_email, new RequestStatusChanged($cr, $oldStatus, $newStatus), $cr);
        }
    }

    /** "2 requests updated. Skipped WCR-…-003 (waiting on 1 approver)." */
    private function summary(int $updated, array $skips): string
    {
        $message = $updated === 1 ? '1 request updated.' : "{$updated} requests updated.";

        if ($skips === []) {
            return $message;
        }

        $byReason = collect($skips)
            ->groupBy('reason')
            ->map(fn ($group, $reason) => $group->pluck('reference')->join(', ')." ({$reason})")
            ->join('; ');

        return "{$message} Skipped {$byReason}.";
    }

    public function bulkAssign(Request $request)
    {
        $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer|exists:change_requests,id',
            'assigned_to' => 'nullable|exists:users,id',
        ]);

        $assignedTo = $request->assigned_to ?: null;
        $assignee = $assignedTo ? User::find($assignedTo) : null;

        $updated = 0;
        foreach (ChangeRequest::whereIn('id', $request->ids)->get() as $cr) {
            $cr->update(['assigned_to' => $assignedTo]);

            $cr->notes()->create([
                'user_id' => auth()->id(),
                'note' => $assignee ? 'Bulk assigned to ' . $assignee->name : 'Bulk unassigned',
            ]);

            if ($assignee && (int) $assignedTo !== auth()->id()) {
                EmailLog::dispatch($assignee->email, new RequestAssigned($cr, $assignee), $cr);
            }

            AuditService::log(
                action: 'assigned',
                model: $cr,
                description: $assignee
                    ? "Bulk assigned {$cr->reference} to {$assignee->name}"
                    : "Bulk unassigned {$cr->reference}",
                newValues: ['assigned_to' => $assignedTo],
            );

            $updated++;
        }

        $message = $assignee
            ? "{$updated} request(s) assigned to {$assignee->name}."
            : "{$updated} request(s) unassigned.";

        return response()->json(['success' => true, 'message' => $message, 'updated' => $updated]);
    }
}
