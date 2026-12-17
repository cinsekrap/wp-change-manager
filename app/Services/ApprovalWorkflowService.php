<?php

namespace App\Services;

use App\Mail\AccessGranted;
use App\Mail\ApprovalDeclined;
use App\Mail\ApprovalRequested;
use App\Mail\ClarificationRequested;
use App\Mail\ContentChangesAsked;
use App\Mail\ContentRevisionNeeded;
use App\Mail\GroupApprovalSatisfied;
use App\Mail\RequestStatusChanged;
use App\Mail\TrainingRequested;
use App\Models\ChangeRequest;
use App\Models\ChangeRequestApprover;
use App\Models\ChangeRequestStatusLog;
use App\Models\EmailLog;

class ApprovalWorkflowService
{
    /**
     * Advance a change request to "approved" once all approvals are in.
     *
     * Centralises the auto-advance previously duplicated across the public
     * approval response, admin approval recording, and the override path.
     * For access requests this also kicks off the training step.
     *
     * @param  int|null  $userId  The admin user ID who triggered the advance (null for public responses)
     * @param  bool  $notifyRequester  Whether to email the requester about the status change
     */
    public static function advanceToApproved(
        ChangeRequest $changeRequest,
        ?int $userId = null,
        bool $notifyRequester = true,
    ): void {
        // The content lane waits at awaiting_approval rather than referred, so it
        // needs naming here too — otherwise an all-approved content request never
        // leaves approval: no status change, no log, no email.
        if (!in_array($changeRequest->status, ['requires_referral', 'referred', 'awaiting_approval'])) {
            return;
        }

        // Content is only approved once a clinician has signed off this exact
        // copy (or the gate was overridden); every approver saying yes to an
        // earlier version, or to no copy at all, is not that.
        if ($changeRequest->isContentRequest() && !$changeRequest->canMovePastReferred()) {
            return;
        }

        $oldStatus = $changeRequest->status;
        $changeRequest->update(['status' => 'approved']);

        ChangeRequestStatusLog::create([
            'change_request_id' => $changeRequest->id,
            'user_id' => $userId,
            'old_status' => $oldStatus,
            'new_status' => 'approved',
        ]);

        if ($notifyRequester) {
            EmailLog::dispatch(
                $changeRequest->requester_email,
                new RequestStatusChanged($changeRequest, $oldStatus, 'approved'),
                $changeRequest,
            );
        }

        if ($changeRequest->isAccessRequest()) {
            static::startTraining($changeRequest, $userId);
        }
    }

    /**
     * Keep an approver's answer for good, the moment it is given. Their row
     * holds only the latest answer and is reset when the copy changes, which
     * erased who approved the copy that went live and every earlier round.
     * History and the dashboard read these entries instead.
     */
    public static function recordDecision(
        ChangeRequest $changeRequest,
        ChangeRequestApprover $approver,
        ?string $previousStatus = null,
    ): void {
        $said = match ($approver->status) {
            'approved' => 'approved',
            'declined' => 'declined',
            default => 'asked for changes to',
        };
        $recordedBy = $approver->recorded_by ? auth()->user()?->name : null;

        AuditService::log(
            action: ChangeRequest::DECISION_ACTION,
            model: $changeRequest,
            description: "{$approver->name} {$said} {$changeRequest->reference}"
                .($recordedBy ? " (recorded by {$recordedBy})" : ''),
            oldValues: $previousStatus === null ? null : ['approver_status' => $previousStatus],
            newValues: [
                'approver_id' => $approver->id,
                'approver_name' => $approver->name,
                'approver_email' => $approver->email,
                'decision' => $approver->status,
                'notes' => $approver->notes,
                'approved_content_hash' => $approver->approved_content_hash,
                // Kept here because the row's own dates are cleared next round.
                'asked_at' => ($approver->requested_at ?? $approver->created_at)?->toIso8601String(),
                'responded_at' => $approver->responded_at?->toIso8601String(),
                'recorded_by' => $recordedBy,
            ],
        );
    }

    /**
     * Email one approver asking for their decision, and record when. Returns
     * false when nothing was sent: no address, a withdrawn link, content with
     * no copy to approve yet, or a send that failed.
     */
    public static function emailApprover(ChangeRequest $changeRequest, ChangeRequestApprover $approver): bool
    {
        if (!$approver->canBeEmailed()) {
            return false;
        }

        // A clinician can't approve copy that hasn't been written. They are
        // asked once there is some, from "Send for approval".
        if ($changeRequest->isContentRequest() && blank($changeRequest->draft_content)) {
            return false;
        }

        $log = EmailLog::dispatch($approver->email, new ApprovalRequested($changeRequest, $approver), $changeRequest);

        if ($log?->status !== 'sent') {
            return false;
        }

        $approver->update(['requested_at' => now()]);

        return true;
    }

    /**
     * Move a request into its approval state after approvers were asked (or
     * added without an email), logging the change. Returns the new status, or
     * null when it stays where it is.
     */
    public static function moveToApproval(ChangeRequest $changeRequest, bool $emailed, ?int $userId = null): ?string
    {
        $oldStatus = $changeRequest->status;
        $postApproval = in_array($oldStatus, ChangeRequest::POST_REFERRED_STATUSES);

        if ($changeRequest->isContentRequest()) {
            // Waiting on a clinician only once one has the copy. A new approver on
            // content that was already approved takes it back to be written and
            // sent, since nobody has been asked yet.
            $newStatus = match (true) {
                $emailed && ($postApproval || in_array($oldStatus, ['suggested', 'scoped', 'in_progress'])) => 'awaiting_approval',
                !$emailed && $postApproval => 'in_progress',
                default => null,
            };
        } else {
            $newStatus = ($postApproval || in_array($oldStatus, ['requested', 'requires_referral']))
                ? ($emailed ? 'referred' : 'requires_referral')
                : null;
        }

        if ($newStatus === null || $newStatus === $oldStatus) {
            return null;
        }

        $changeRequest->update(['status' => $newStatus]);

        ChangeRequestStatusLog::create([
            'change_request_id' => $changeRequest->id,
            'user_id' => $userId,
            'old_status' => $oldStatus,
            'new_status' => $newStatus,
        ]);

        return $newStatus;
    }

    /**
     * Send the training email to the access recipient and move the request
     * to "training". Safe to re-call as a resend: the token is reused, the
     * email re-dispatched, and the status only transitions from "approved".
     *
     * Returns false when no training video URL is configured for the CPT —
     * the request stays at "approved" and a system note records why.
     */
    public static function startTraining(ChangeRequest $changeRequest, ?int $userId = null): bool
    {
        $trainingUrl = $changeRequest->cptType?->training_url;

        if (!$trainingUrl || !$changeRequest->access_recipient_email) {
            $cptName = $changeRequest->cptType->name ?? $changeRequest->cpt_slug;
            $reason = !$trainingUrl
                ? "no training video URL configured for content type \"{$cptName}\""
                : 'no access recipient email on the request';

            $changeRequest->notes()->create([
                'user_id' => $userId,
                'note' => "Training email not sent — {$reason}.",
            ]);

            return false;
        }

        if (!$changeRequest->training_token) {
            $changeRequest->training_token = ChangeRequest::generateTrainingToken();
        }
        $changeRequest->training_sent_at = now();
        $changeRequest->save();

        EmailLog::dispatch(
            $changeRequest->access_recipient_email,
            new TrainingRequested($changeRequest),
            $changeRequest,
        );

        if ($changeRequest->status === 'approved') {
            $changeRequest->update(['status' => 'training']);

            ChangeRequestStatusLog::create([
                'change_request_id' => $changeRequest->id,
                'user_id' => $userId,
                'old_status' => 'approved',
                'new_status' => 'training',
            ]);
        }

        return true;
    }

    /**
     * Tell the access recipient their access has been set up. Sent when an
     * access request is completed; skipped when the recipient is also the
     * requester, who already gets the standard status-changed email.
     */
    public static function notifyAccessGranted(ChangeRequest $changeRequest): void
    {
        if (!$changeRequest->isAccessRequest() || !$changeRequest->access_recipient_email) {
            return;
        }

        if (strcasecmp($changeRequest->access_recipient_email, $changeRequest->requester_email) === 0) {
            return;
        }

        EmailLog::dispatch(
            $changeRequest->access_recipient_email,
            new AccessGranted($changeRequest),
            $changeRequest,
        );
    }

    /**
     * An approver asked for changes.
     *
     * Content goes back to the designer who wrote it, keeping the brief and the
     * work already done: a clinician turning down copy is saying it is not
     * safe as written, not that the page should not exist.
     *
     * Any other request goes back to the requester, with the approver's notes,
     * to update on the clarification page. Once they reply, every approver is
     * asked again about the updated request (see reaskApprovers).
     *
     * @param  int|null  $userId  The admin user ID who recorded it (null for public responses)
     */
    public static function handleRejection(
        ChangeRequest $changeRequest,
        ChangeRequestApprover $approver,
        ?string $notes,
        bool $shareDetails,
        ?int $userId = null,
    ): void {
        if (! $changeRequest->isContentRequest()) {
            static::askRequesterForChanges($changeRequest, $approver, $notes, $shareDetails, $userId);

            return;
        }

        $oldStatus = $changeRequest->status;

        $changeRequest->update([
            'status' => 'in_progress',
            // Revision feedback lives on the approver's row and in history.
            'rejection_reason' => null,
        ]);

        ChangeRequestStatusLog::create([
            'change_request_id' => $changeRequest->id,
            'user_id' => $userId,
            'old_status' => $oldStatus,
            'new_status' => 'in_progress',
        ]);

        // The designer wrote the copy and is the only person who can act on
        // the feedback. History shows the request for changes from
        // recordDecision(), so it is not written down a second time here.
        EmailLog::dispatch(
            $changeRequest->assignee?->email,
            new ContentRevisionNeeded($changeRequest, $approver),
            $changeRequest,
        );

        // Whoever asked for it, if anyone did — content the team started itself
        // has no requester.
        EmailLog::dispatch(
            $changeRequest->requester_email,
            new RequestStatusChanged($changeRequest, $oldStatus, 'in_progress'),
            $changeRequest,
        );

        // Whoever had this version is told a colleague asked for changes and
        // that the new version will come to them; their link is withdrawn.
        // Anyone never sent it has nothing to be told about.
        $pendingApprovers = $changeRequest->approvers()
            ->where('status', 'pending')
            ->where('id', '!=', $approver->id)
            ->get();

        foreach ($pendingApprovers as $pending) {
            if ($pending->isOutForDecision() && $pending->email) {
                EmailLog::dispatch(
                    $pending->email,
                    new ContentChangesAsked($changeRequest, $pending, $approver),
                    $changeRequest,
                );
            }

            $pending->update(['token' => null]);
        }
    }

    /**
     * Send a change or access request back to its requester with the
     * approver's notes. It waits at awaiting_user, so the SLA clock stops,
     * and resumes where it was once they reply. The other approvers keep
     * their links, but the approval page tells them it is being updated
     * until it comes back to them.
     */
    private static function askRequesterForChanges(
        ChangeRequest $changeRequest,
        ChangeRequestApprover $approver,
        ?string $notes,
        bool $shareDetails,
        ?int $userId,
    ): void {
        $who = $shareDetails ? $approver->name : 'An approver';
        $message = trim("{$who} asked for changes before approving this:\n\n".($notes ?: 'No notes given.'));
        $oldStatus = $changeRequest->status;

        $changeRequest->update([
            'status' => 'awaiting_user',
            'clarification_message' => $message,
            'clarification_requested_at' => now(),
        ]);

        ChangeRequestStatusLog::create([
            'change_request_id' => $changeRequest->id,
            'user_id' => $userId,
            'old_status' => $oldStatus,
            'new_status' => 'awaiting_user',
        ]);

        EmailLog::dispatch(
            $changeRequest->requester_email,
            new ClarificationRequested($changeRequest),
            $changeRequest,
        );
    }

    /**
     * A requester has updated their request after an approver asked for
     * changes. Everyone's earlier answer was about the old version, so every
     * approver is asked again about this one. Returns how many were emailed.
     */
    public static function reaskApprovers(ChangeRequest $changeRequest): int
    {
        $emailed = 0;

        foreach ($changeRequest->approvers()->get() as $approver) {
            if (! $approver->isPending()) {
                $approver->update([
                    'status' => 'pending',
                    'notes' => null,
                    'responded_at' => null,
                    'requested_at' => null,
                    'recorded_by' => null,
                    'token' => ChangeRequestApprover::generateToken(),
                ]);
            }

            if (static::emailApprover($changeRequest, $approver->fresh())) {
                $emailed++;
            }
        }

        return $emailed;
    }

    /**
     * An approver declined a change or access request outright. It is closed
     * with their reason, the requester is told, and the other approvers are
     * told their answer is no longer needed.
     *
     * @param  int|null  $userId  The admin user ID who recorded it (null for public responses)
     */
    public static function handleDecline(
        ChangeRequest $changeRequest,
        ChangeRequestApprover $approver,
        ?string $notes,
        bool $shareDetails,
        ?int $userId = null,
    ): void {
        $oldStatus = $changeRequest->status;

        $changeRequest->update([
            'status' => 'declined',
            'rejection_reason' => $shareDetails
                ? "Declined by {$approver->name}: {$notes}"
                : ($notes ?: 'Declined by an approver.'),
        ]);

        ChangeRequestStatusLog::create([
            'change_request_id' => $changeRequest->id,
            'user_id' => $userId,
            'old_status' => $oldStatus,
            'new_status' => 'declined',
        ]);

        EmailLog::dispatch(
            $changeRequest->requester_email,
            new RequestStatusChanged($changeRequest, $oldStatus, 'declined'),
            $changeRequest,
        );

        // Clear the other pending approvers' tokens so stale links can't be
        // used and the request leaves their queues.
        $pendingApprovers = $changeRequest->approvers()
            ->where('status', 'pending')
            ->where('id', '!=', $approver->id)
            ->get();

        foreach ($pendingApprovers as $pending) {
            if ($pending->email) {
                EmailLog::dispatch(
                    $pending->email,
                    new ApprovalDeclined($changeRequest, $pending),
                    $changeRequest,
                );
            }

            $pending->update(['token' => null]);
        }
    }

    /**
     * A clinician approved the copy. The first answer decides, so everyone
     * else asked about this version is told they are no longer needed and
     * their link stops working. Anyone chosen but never emailed has nothing
     * to be told.
     */
    public static function handleContentApproved(
        ChangeRequest $changeRequest,
        ChangeRequestApprover $approver,
    ): void {
        $others = $changeRequest->approvers()
            ->where('status', 'pending')
            ->where('id', '!=', $approver->id)
            ->get();

        foreach ($others as $other) {
            if ($other->isOutForDecision() && $other->email) {
                EmailLog::dispatch(
                    $other->email,
                    new \App\Mail\ContentApprovedByColleague($changeRequest, $other, $approver),
                    $changeRequest,
                );
            }

            $other->update(['token' => null]);
        }
    }

    /**
     * Handle a group approval being satisfied.
     *
     * Notifies remaining pending group members that their approval is no
     * longer needed and clears their tokens to prevent stale approval links.
     */
    public static function handleGroupSatisfied(
        ChangeRequest $changeRequest,
        ChangeRequestApprover $respondent,
    ): void {
        $pendingMembers = $changeRequest->approvers()
            ->where('group', $respondent->group)
            ->where('status', 'pending')
            ->where('id', '!=', $respondent->id)
            ->get();

        foreach ($pendingMembers as $member) {
            if ($member->email) {
                EmailLog::dispatch(
                    $member->email,
                    new GroupApprovalSatisfied($changeRequest, $member, $respondent->name),
                    $changeRequest,
                );
            }

            $member->update(['token' => null]);
        }
    }
}
