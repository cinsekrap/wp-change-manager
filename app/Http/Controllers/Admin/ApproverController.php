<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\ApprovalOverridden;
use App\Models\ChangeRequest;
use App\Models\ChangeRequestApprover;
use App\Models\EmailLog;
use App\Services\ApprovalWorkflowService;
use App\Services\AuditService;
use Illuminate\Http\Request;

class ApproverController extends Controller
{
    public function addApprover(Request $request, ChangeRequest $changeRequest)
    {
        // A closed request is not waiting on anyone. Asking a named clinician to
        // approve something that was already declined, cancelled or completed
        // sends them a decision that has already been taken — and the link they
        // follow tells them so. Reopen it first if it genuinely needs approval.
        if (in_array($changeRequest->status, ChangeRequest::TERMINAL_STATUSES)) {
            return back()->with('error', 'This request is '.ChangeRequest::statusLabel($changeRequest->status).'. Change its status to ask someone for approval.');
        }

        // A clinical sign-off has to name someone from the managed list. Free-text
        // name-and-email is fine for a wording change on a site; it is not a
        // defensible clinical record.
        if ($changeRequest->isContentRequest()) {
            $validated = $request->validate([
                'clinical_approver_id' => [
                    'required',
                    \Illuminate\Validation\Rule::exists('clinical_approvers', 'id')->where('is_active', true),
                ],
            ], [], ['clinical_approver_id' => 'clinical approver']);

            $clinical = \App\Models\ClinicalApprover::findOrFail($validated['clinical_approver_id']);

            if ($changeRequest->approvers()->where('email', $clinical->email)->exists()) {
                return back()->with('error', "{$clinical->name} has already been asked to approve this.");
            }

            $approver = $changeRequest->approvers()->create([
                'name' => $clinical->label(),
                'email' => $clinical->email,
                'token' => ChangeRequestApprover::generateToken(),
            ]);
        } else {
            $request->validate([
                'name' => 'required|string|max:255',
                'email' => 'nullable|email|max:255',
                'group' => 'nullable|string|max:255',
            ]);

            $approver = $changeRequest->approvers()->create([
                'name' => $request->name,
                'email' => $request->email,
                'group' => $request->group ?: null,
                'token' => ChangeRequestApprover::generateToken(),
            ]);
        }

        // Adding someone with an email asks them there and then, and the request
        // moves into its approval state. "Send for approval" is only for people
        // not yet asked about this version.
        $emailed = ApprovalWorkflowService::emailApprover($changeRequest, $approver);

        if ($changeRequest->approval_overridden) {
            $changeRequest->update([
                'approval_overridden' => false,
                'approval_overridden_by' => null,
                'approval_overridden_at' => null,
            ]);
            $changeRequest->notes()->create([
                'user_id' => auth()->id(),
                'note' => 'Approval override cleared — new approver added.',
            ]);
        }

        $who = $approver->name.($approver->email ? " <{$approver->email}>" : '');

        $changeRequest->notes()->create([
            'user_id' => auth()->id(),
            'note' => 'Added approver: '.$who
                .($approver->group ? " (group: {$approver->group})" : '')
                .($emailed ? ' — approval email sent.' : ''),
        ]);

        AuditService::log(
            action: 'approver_added',
            model: $changeRequest,
            description: "Approver added to {$changeRequest->reference}: {$approver->name}",
            newValues: ['approver_name' => $approver->name, 'approver_email' => $approver->email, 'emailed' => $emailed],
        );

        $newStatus = ApprovalWorkflowService::moveToApproval($changeRequest, $emailed, auth()->id());

        $message = match (true) {
            $emailed => "{$approver->displayName()} has been emailed for approval.",
            !$approver->email => "{$approver->displayName()} added. They have no email, so follow up with them yourself and record their answer here.",
            $changeRequest->isContentRequest() && blank($changeRequest->draft_content) => "{$approver->displayName()} added. They'll be emailed when you send the copy for approval.",
            default => "{$approver->displayName()} added, but the approval email could not be sent. Try \"Send for approval\" again.",
        };

        if ($newStatus) {
            $message .= ' Status moved to '.ChangeRequest::statusLabel($newStatus, $changeRequest->request_type).'.';
        }

        return back()->with('success', $message);
    }

    public function updateApprover(Request $request, ChangeRequest $changeRequest, ChangeRequestApprover $approver)
    {
        abort_unless($approver->change_request_id === $changeRequest->id, 404);

        // A response can't come before they were asked or after now. A free
        // date let a backdated entry make the dashboard's response time
        // negative. Minute precision, as the form posts it.
        $addedAt = $approver->created_at->copy()->startOfMinute();

        $request->validate([
            'status' => 'required|in:approved,rejected,declined',
            'notes' => 'nullable|string|max:1000',
            'responded_at' => ['required', 'date', 'before_or_equal:now', 'after_or_equal:'.$addedAt->toDateTimeString()],
            'share_details' => 'nullable|boolean',
        ], [
            'responded_at.before_or_equal' => 'The response date can\'t be in the future.',
            'responded_at.after_or_equal' => 'The response date can\'t be before '.$approver->displayName().' was added ('.$addedAt->format('j M Y H:i').').',
        ]);

        // Content is never declined by a clinician; only the team declines it.
        if ($request->status === 'declined' && $changeRequest->isContentRequest()) {
            return back()->with('error', 'A clinician can only ask for changes to content. To decline it, change its status.');
        }

        $oldApproverStatus = $approver->status;

        // A recorded-on-their-behalf approval binds to the copy just as a
        // self-service one does.
        $boundCopy = ($request->status === 'approved' && $approver->changeRequest->isContentRequest())
            ? $approver->changeRequest->draft_content
            : null;

        $approver->update([
            'status' => $request->status,
            'notes' => $request->notes,
            'responded_at' => $request->responded_at,
            'recorded_by' => auth()->id(),
            'approved_content_hash' => $boundCopy === null ? null : hash('sha256', $boundCopy),
            'approved_content_snapshot' => $boundCopy,
        ]);

        ApprovalWorkflowService::recordDecision($changeRequest, $approver, $oldApproverStatus);

        // Notify remaining group members if this approval satisfies the group
        if ($request->status === 'approved' && $approver->group) {
            ApprovalWorkflowService::handleGroupSatisfied($changeRequest, $approver);
        }

        // On content the first answer decides, so the others are let go.
        if ($request->status === 'approved' && $changeRequest->isContentRequest()) {
            ApprovalWorkflowService::handleContentApproved($changeRequest, $approver);
        }

        // Auto-advance once everyone has approved — on content, once one
        // clinician has. advanceToApproved decides which statuses can move.
        $changeRequest->refresh();
        if ($changeRequest->isContentRequest() ? $changeRequest->isCopySignedOff() : $changeRequest->approvalsAllApproved()) {
            $before = $changeRequest->status;
            ApprovalWorkflowService::advanceToApproved($changeRequest, auth()->id());

            if ($changeRequest->status !== $before) {
                return back()->with('success', 'Approval recorded. All approvers approved — status moved to '
                    .ChangeRequest::statusLabel($changeRequest->status, $changeRequest->request_type).'.');
            }
        }

        // On a request out for approval (by email or by hand), asking for
        // changes returns content to the designer and anything else to the
        // requester; declining closes it. The form says which before it is
        // pressed.
        $outForApproval = in_array($changeRequest->status, ['requires_referral', 'referred', 'awaiting_approval']);

        if ($request->status === 'rejected' && $outForApproval) {
            ApprovalWorkflowService::handleRejection(
                $changeRequest,
                $approver,
                $request->notes,
                (bool) $request->share_details,
                auth()->id(),
            );

            return back()->with('success', $changeRequest->isContentRequest()
                ? 'Recorded. The copy has gone back to be revised and the designer has the feedback.'
                : 'Recorded. '.($changeRequest->requester_name ?: 'The requester').' has been asked to update the request, and the approvers will be asked again once they have.');
        }

        if ($request->status === 'declined' && $outForApproval) {
            ApprovalWorkflowService::handleDecline(
                $changeRequest,
                $approver,
                $request->notes,
                (bool) $request->share_details,
                auth()->id(),
            );

            return back()->with('success', 'Decline recorded. The request has been declined and notifications sent.');
        }

        return back()->with('success', 'Approval recorded.');
    }

    public function removeApprover(ChangeRequest $changeRequest, ChangeRequestApprover $approver)
    {
        abort_unless($approver->change_request_id === $changeRequest->id, 404);

        $name = $approver->name;
        $approver->delete();

        $changeRequest->notes()->create([
            'user_id' => auth()->id(),
            'note' => 'Removed approver: ' . $name,
        ]);

        AuditService::log(
            action: 'approver_removed',
            model: $changeRequest,
            description: "Approver removed from {$changeRequest->reference}: {$name}",
            oldValues: ['approver_name' => $name],
        );

        return back()->with('success', 'Approver removed.');
    }

    public function sendForApproval(ChangeRequest $changeRequest)
    {
        // A closed request is not waiting on anyone. Asking a named clinician to
        // approve something that was already declined, cancelled or completed
        // sends them a decision that has already been taken — and the link they
        // follow tells them so. Reopen it first if it genuinely needs approval.
        if (in_array($changeRequest->status, ChangeRequest::TERMINAL_STATUSES)) {
            return back()->with('error', 'This request is '.ChangeRequest::statusLabel($changeRequest->status).'. Change its status to ask someone for approval.');
        }

        // Content is not approved *for a site* — one clinical sign-off covers every
        // site it goes to — so borrowing the main home's approvers would be an
        // arbitrary choice among them. A clinical approver is named explicitly.
        if ($changeRequest->isContentRequest()) {
            if ($changeRequest->approvers->isEmpty()) {
                return back()->with('error', 'Choose a clinical approver before sending this for approval.');
            }

            if (blank($changeRequest->draft_content)) {
                return back()->with('error', 'Write the copy before sending it for approval.');
            }
        }

        $changeRequest->loadMissing(['site', 'additionalSites']);
        $defaultApprovers = \App\Support\SharedChange::defaultApprovers($changeRequest);
        $groupApprovers = \App\Support\SharedChange::groupFor($changeRequest)?->default_approvers;

        // Auto-add site's default approvers if none exist yet
        if (!$changeRequest->isContentRequest() && $changeRequest->approvers->isEmpty() && !empty($defaultApprovers)) {
            foreach ($defaultApprovers as $approver) {
                $changeRequest->approvers()->create([
                    'name' => $approver['name'],
                    'email' => $approver['email'] ?? null,
                    'group' => $approver['group'] ?? null,
                    'token' => ChangeRequestApprover::generateToken(),
                ]);
            }

            $changeRequest->notes()->create([
                'user_id' => auth()->id(),
                'note' => (!empty($groupApprovers)
                    ? 'Added the approvers for '.$changeRequest->site->group->name.': '
                    : 'Added default approvers from site: ') . collect($defaultApprovers)->pluck('name')->implode(', '),
            ]);
        }

        $changeRequest->refresh();

        // Only people not yet asked about this version. Anyone already emailed
        // is chased with "Resend email" on their own row, never in bulk.
        $toEmail = $changeRequest->approvers->filter(fn ($a) => $a->awaitingEmail());
        $manual = $changeRequest->approvers->filter(fn ($a) => $a->isPending() && blank($a->email));

        if ($toEmail->isEmpty() && $manual->isEmpty()) {
            return back()->with('error', 'Everyone has already been emailed about this version. Use "Resend email" to remind someone.');
        }

        $emailed = $toEmail->filter(fn ($a) => ApprovalWorkflowService::emailApprover($changeRequest, $a));
        $sent = $emailed->count();

        $oldStatus = $changeRequest->status;
        $newStatus = ApprovalWorkflowService::moveToApproval($changeRequest, $sent > 0, auth()->id()) ?? $oldStatus;

        AuditService::log(
            action: 'sent_for_approval',
            model: $changeRequest,
            description: "Sent {$changeRequest->reference} for approval ({$sent} emails sent)",
            oldValues: ['status' => $oldStatus],
            newValues: ['status' => $newStatus],
        );

        $changeRequest->notes()->create([
            'user_id' => auth()->id(),
            'note' => $sent > 0
                ? 'Sent for approval to '.$emailed->map(fn ($a) => $a->displayName())->implode(', ').'.'
                : 'Sent for approval (manual follow-up required — no approver emails configured).',
        ]);

        $moved = $newStatus !== $oldStatus
            ? ' Status moved to '.ChangeRequest::statusLabel($newStatus, $changeRequest->request_type).'.'
            : '';

        return back()->with('success', $sent > 0
            ? "Approval emails sent to {$sent} " . str('approver')->plural($sent) . '.' . $moved
            : 'No approver has an email, so follow up with them yourself and record their answers here.' . $moved);
    }

    /**
     * Email a pending approver again. The one way to chase someone already
     * asked, so a reminder is always a deliberate, logged act.
     */
    public function resendApproval(ChangeRequest $changeRequest, ChangeRequestApprover $approver)
    {
        abort_unless($approver->change_request_id === $changeRequest->id, 404);

        if (in_array($changeRequest->status, ChangeRequest::TERMINAL_STATUSES)) {
            return back()->with('error', 'This request is '.ChangeRequest::statusLabel($changeRequest->status, $changeRequest->request_type).', so nobody needs reminding.');
        }

        if (!$approver->canBeEmailed()) {
            return back()->with('error', "{$approver->displayName()} isn't waiting on an approval email, so there is nothing to resend.");
        }

        if (!ApprovalWorkflowService::emailApprover($changeRequest, $approver)) {
            return back()->with('error', "The email to {$approver->displayName()} could not be sent.");
        }

        $changeRequest->notes()->create([
            'user_id' => auth()->id(),
            'note' => "Approval email resent to {$approver->name} <{$approver->email}>.",
        ]);

        AuditService::log(
            action: 'approval_resent',
            model: $changeRequest,
            description: "Approval email resent on {$changeRequest->reference} to {$approver->name}",
            newValues: ['approver_name' => $approver->name, 'approver_email' => $approver->email],
        );

        return back()->with('success', "Approval email sent to {$approver->displayName()} again.");
    }

    public function overrideApprovals(ChangeRequest $changeRequest)
    {
        abort_unless(auth()->user()->isSuperAdmin(), 403);

        if ($changeRequest->approval_overridden) {
            return back()->with('info', 'Approval gate has already been overridden.');
        }

        // Content with no clinician's sign-off on this copy is gated even with
        // nobody pending, so the override is how a deliberate exception is
        // recorded rather than worked around.
        $contentNeedsSignOff = $changeRequest->isContentRequest() && !$changeRequest->canMovePastReferred();

        if (!$changeRequest->hasPendingApprovers() && !$contentNeedsSignOff) {
            return back()->with('info', 'There are no pending approvers to override.');
        }

        $pendingApprovers = $changeRequest->approvers()->where('status', 'pending')->whereNotNull('token')->get();
        $pendingCount = $pendingApprovers->count();

        $changeRequest->update([
            'approval_overridden' => true,
            'approval_overridden_by' => auth()->id(),
            'approval_overridden_at' => now(),
        ]);

        $changeRequest->notes()->create([
            'user_id' => auth()->id(),
            'note' => 'Approval gate overridden by ' . auth()->user()->name . '. ' . $pendingCount . ' pending ' . str('approver')->plural($pendingCount) . ' bypassed.',
        ]);

        AuditService::log(
            action: 'approval_overridden',
            model: $changeRequest,
            description: "Approval gate overridden on {$changeRequest->reference} by " . auth()->user()->name,
            newValues: ['pending_approvers_bypassed' => $pendingCount],
        );

        $changeRequest->loadMissing('approvalOverriddenByUser');

        // Only those who were sent something to decide are told it was decided
        // without them; someone chosen but never emailed has nothing to stop.
        $notified = 0;
        foreach ($pendingApprovers->filter(fn ($a) => $a->isOutForDecision() && $a->email) as $approver) {
            EmailLog::dispatch($approver->email, new ApprovalOverridden($changeRequest, $approver), $changeRequest);
            $notified++;
        }

        // Auto-advance to approved if it was waiting on approval
        if (in_array($changeRequest->status, ['requires_referral', 'referred', 'awaiting_approval'])) {
            $oldStatus = $changeRequest->status;
            ApprovalWorkflowService::advanceToApproved($changeRequest, auth()->id());

            AuditService::log(
                action: 'status_changed',
                model: $changeRequest,
                description: "Status changed on {$changeRequest->reference}: {$oldStatus} → approved (approval override)",
                oldValues: ['status' => $oldStatus],
                newValues: ['status' => 'approved'],
            );
        }

        return back()->with('success', 'Approval gate overridden. ' . $notified . ' pending ' . str('approver')->plural($notified) . ' notified.');
    }
}
