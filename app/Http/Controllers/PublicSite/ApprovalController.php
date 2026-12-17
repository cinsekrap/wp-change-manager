<?php

namespace App\Http\Controllers\PublicSite;

use App\Http\Controllers\Controller;
use App\Models\ChangeRequestApprover;
use App\Services\ApprovalWorkflowService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

class ApprovalController extends Controller
{
    public function show(string $token)
    {
        $approver = ChangeRequestApprover::where('token', $token)
            ->where('status', 'pending')
            ->firstOrFail();

        $changeRequest = $approver->changeRequest()->with(['site', 'items', 'additionalSites'])->first();

        if ($changeRequest->approval_overridden) {
            return view('public.approval-overridden', compact('approver', 'changeRequest'));
        }

        if (in_array($changeRequest->status, ['declined', 'cancelled'])) {
            return view('public.approval-closed', compact('approver', 'changeRequest'));
        }

        // Another approver asked for changes: the requester is updating it.
        if ($this->beingUpdated($changeRequest)) {
            return view('public.approval-being-updated', compact('approver', 'changeRequest'));
        }

        if ($approver->group && $changeRequest->groupSatisfied($approver->group)) {
            return view('public.approval-group-satisfied', compact('approver', 'changeRequest'));
        }

        // Content: the first clinician to answer decides.
        if ($decider = $this->decidedByColleague($changeRequest, $approver)) {
            return view('public.approval-group-satisfied', compact('approver', 'changeRequest', 'decider'));
        }

        $queue = $this->getApproverQueue($approver);

        return view('public.approval', compact('approver', 'changeRequest', 'queue'));
    }

    public function showFromQueue(Request $request, ChangeRequestApprover $approver)
    {
        if (!$approver->token || $approver->status !== 'pending') {
            return view('public.approval-complete', [
                'status' => $approver->status,
                'changeRequest' => $approver->changeRequest,
                'queue' => [],
            ]);
        }

        return $this->show($approver->token);
    }

    public function respond(Request $request, string $token)
    {
        $request->validate([
            'status' => 'required|in:approved,rejected,declined',
            'notes' => 'nullable|string|max:1000',
            'share_details' => 'nullable|boolean',
            'content_hash' => 'nullable|string|max:64',
        ]);

        $approver = ChangeRequestApprover::where('token', $token)
            ->where('status', 'pending')
            ->firstOrFail();

        $changeRequest = $approver->changeRequest()->with(['site', 'items', 'additionalSites'])->first();

        if ($changeRequest->approval_overridden) {
            $queue = $this->getApproverQueue($approver);

            return view('public.approval-overridden', compact('approver', 'changeRequest', 'queue'));
        }

        if (in_array($changeRequest->status, ['declined', 'cancelled'])) {
            return view('public.approval-closed', compact('approver', 'changeRequest'));
        }

        if ($this->beingUpdated($changeRequest)) {
            return view('public.approval-being-updated', compact('approver', 'changeRequest'));
        }

        // A clinician's "no" sends content back to be revised; only the team
        // declines content, as a deliberate status change.
        if ($request->status === 'declined' && $changeRequest->isContentRequest()) {
            abort(422);
        }

        // Guard against race condition: another group member may have already responded
        if ($approver->group && $changeRequest->groupSatisfied($approver->group)) {
            return view('public.approval-group-satisfied', compact('approver', 'changeRequest'));
        }

        // A colleague answered first, between this page loading and the click.
        if ($decider = $this->decidedByColleague($changeRequest, $approver)) {
            return view('public.approval-group-satisfied', compact('approver', 'changeRequest', 'decider'));
        }

        // The page posts a fingerprint of the copy it showed. If the draft has
        // been edited since, approving now would put the clinician's name to
        // text they never read — show them the new version instead. A form
        // without a fingerprint (one loaded before this check existed) is let
        // through; the approval is still bound to the copy as it stands.
        if ($request->status === 'approved'
            && $changeRequest->isContentRequest()
            && $request->filled('content_hash')
            && ! hash_equals((string) $changeRequest->draftContentHash(), (string) $request->input('content_hash'))) {
            return response()->view('public.approval', [
                'approver' => $approver,
                'changeRequest' => $changeRequest,
                'queue' => $this->getApproverQueue($approver),
                'copyChanged' => true,
                'previousNotes' => $request->notes,
            ], 409);
        }

        // Bind a clinical approval to the exact copy it was given against, so a
        // later edit cannot inherit the sign-off.
        $boundCopy = ($request->status === 'approved' && $changeRequest->isContentRequest())
            ? $changeRequest->draft_content
            : null;

        $approver->update([
            'status' => $request->status,
            'notes' => $request->notes,
            'responded_at' => now(),
            'recorded_by' => null,
            'token' => null,
            'approved_content_hash' => $boundCopy === null ? null : hash('sha256', $boundCopy),
            'approved_content_snapshot' => $boundCopy,
        ]);

        ApprovalWorkflowService::recordDecision($changeRequest, $approver, 'pending');

        $changeRequest = $approver->changeRequest;
        $changeRequest->refresh();

        // Notify remaining group members if this approval satisfies the group
        if ($request->status === 'approved' && $approver->group) {
            ApprovalWorkflowService::handleGroupSatisfied($changeRequest, $approver);
        }

        // On content one approval decides: the others no longer need to answer.
        if ($request->status === 'approved' && $changeRequest->isContentRequest()) {
            ApprovalWorkflowService::handleContentApproved($changeRequest, $approver);
        }

        // Auto-advance to approved: every approver on a change request, the
        // first clinician on content. Whoever suggested content hears when a
        // clinician asks for changes, so they hear when the copy is approved too.
        if ($changeRequest->isContentRequest() ? $changeRequest->isCopySignedOff() : $changeRequest->approvalsAllApproved()) {
            ApprovalWorkflowService::advanceToApproved(
                $changeRequest,
                userId: null,
                notifyRequester: $changeRequest->isContentRequest(),
            );
        }

        // Asking for changes sends content back to the designer and anything
        // else back to the requester; declining closes the request.
        $outForApproval = in_array($changeRequest->status, ['referred', 'requires_referral', 'awaiting_approval']);
        if ($request->status === 'rejected' && $outForApproval) {
            ApprovalWorkflowService::handleRejection(
                $changeRequest,
                $approver,
                $request->notes,
                (bool) $request->share_details,
            );
        } elseif ($request->status === 'declined' && $outForApproval) {
            ApprovalWorkflowService::handleDecline(
                $changeRequest,
                $approver,
                $request->notes,
                (bool) $request->share_details,
            );
        }

        $queue = $this->getApproverQueue($approver);

        return view('public.approval-complete', [
            'status' => $request->status,
            'changeRequest' => $changeRequest,
            'queue' => $queue,
        ]);
    }

    private function getApproverQueue(ChangeRequestApprover $currentApprover): array
    {
        // Only what they have actually been sent. Someone chosen as approver on
        // a draft not yet emailed to them has nothing to decide yet.
        return ChangeRequestApprover::outForDecision()
            ->where('email', $currentApprover->email)
            ->where('id', '!=', $currentApprover->id)
            ->with(['changeRequest.site'])
            ->get()
            ->filter(fn ($a) => !$a->changeRequest->approval_overridden
                && !in_array($a->changeRequest->status, \App\Models\ChangeRequest::TERMINAL_STATUSES)
                && !$this->beingUpdated($a->changeRequest))
            ->map(fn ($a) => [
                'reference' => $a->changeRequest->reference,
                'site_name' => $a->changeRequest->site->name ?? '—',
                'page_title' => $a->changeRequest->isAccessRequest()
                    ? ($a->changeRequest->cptType->name ?? $a->changeRequest->cpt_slug) . ' access request'
                    : $a->changeRequest->subjectDescription(),
                'url' => URL::signedRoute('approval.queue', ['approver' => $a->id], now()->addHours(4)),
            ])
            ->values()
            ->toArray();
    }

    /**
     * The requester is updating a change or access request after an approver
     * asked for changes. Nobody should approve the old version meanwhile.
     */
    private function beingUpdated($changeRequest): bool
    {
        return ! $changeRequest->isContentRequest() && $changeRequest->status === 'awaiting_user';
    }

    /**
     * On content the first clinician to answer decides. Whoever that was, if
     * it wasn't this approver.
     */
    private function decidedByColleague($changeRequest, ChangeRequestApprover $approver): ?ChangeRequestApprover
    {
        if (! $changeRequest->isContentRequest()) {
            return null;
        }

        $decider = $changeRequest->clinicalDecider();

        return $decider && ! $decider->is($approver) ? $decider : null;
    }
}
