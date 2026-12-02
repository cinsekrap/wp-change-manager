<?php

namespace App\Mail;

use App\Models\ChangeRequest;
use App\Models\ChangeRequestApprover;
use App\Models\EmailLog;
use App\Models\Setting;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class ApprovalRequested extends Mailable
{
    use Concerns\NamesTheRequest;

    public const ASKED_FOR_CHANGES = 'asked_for_changes';
    public const APPROVED_EARLIER = 'approved_earlier';
    public const HAD_EARLIER = 'had_earlier';

    /**
     * Why a clinician is being sent this copy again, or null the first time.
     * Worked out now, before the send stamps requested_at.
     */
    public ?string $askedAgain;

    public function __construct(
        public ChangeRequest $changeRequest,
        public ChangeRequestApprover $approver,
        ?string $askedAgain = null,
    ) {
        $this->changeRequest->loadMissing(['site', 'items', 'cptType']);
        $this->askedAgain = $askedAgain ?? $this->whyAskedAgain();
    }

    /**
     * A clinician sent revised copy got the same email as the first time, which
     * read as if it had been sent twice by mistake. They are seeing it again
     * because they asked for changes, because their approval was for an earlier
     * version, or because a colleague asked for changes while they still had
     * it.
     */
    protected function whyAskedAgain(): ?string
    {
        if (!$this->changeRequest->isContentRequest() || !$this->approver->exists) {
            return null;
        }

        $decisions = $this->changeRequest->approvalDecisions();

        // Answered before and pending again: only a revision does that.
        $theirs = $decisions->last(fn ($d) => $d->approver_id === $this->approver->id);
        if ($theirs) {
            return $theirs->status === 'approved' ? self::APPROVED_EARLIER : self::ASKED_FOR_CHANGES;
        }

        // Sent an earlier version and never answered: a colleague asked for
        // changes, their link was withdrawn, and this is the revision they were
        // promised. Not a reminder about the same version, which keeps
        // requested_at.
        $someoneAskedForChanges = $decisions->contains(fn ($d) => $d->status === 'rejected');

        return $this->approver->requested_at === null
            && $someoneAskedForChanges
            && EmailLog::where('change_request_id', $this->changeRequest->id)
                ->where('mailable_class', class_basename(self::class))
                ->where('recipient_email', $this->approver->email)
                ->where('status', 'sent')
                ->exists()
            ? self::HAD_EARLIER
            : null;
    }

    public function envelope(): Envelope
    {
        $emailContent = Setting::getEmailContent($this->templateKey(), $this->placeholderValues());

        return new Envelope(
            subject: $emailContent['subject'],
        );
    }

    public function content(): Content
    {
        $emailContent = Setting::getEmailContent($this->templateKey(), $this->placeholderValues());

        return new Content(
            view: 'emails.approval-requested',
            with: [
                'approverName' => $this->approver->displayName(),
                'reference' => $this->changeRequest->reference,
                'siteName' => $this->changeRequest->site->name ?? 'Unknown site',
                'pageTitle' => $this->changeRequest->subjectDescription(),
                'isNewPage' => $this->changeRequest->is_new_page,
                'isAccessRequest' => $this->changeRequest->isAccessRequest(),
                'isContentRequest' => $this->changeRequest->isContentRequest(),
                'cptName' => $this->changeRequest->cptType->name ?? $this->changeRequest->cpt_slug,
                'recipientName' => $this->changeRequest->access_recipient_name,
                'recipientEmail' => $this->changeRequest->access_recipient_email,
                'requesterName' => $this->changeRequest->requester_name,
                'itemCount' => $this->changeRequest->items->count(),
                'deadlineDate' => $this->changeRequest->deadline_date,
                'approvalUrl' => route('approval.show', $this->approver->token),
                'askedAgain' => $this->askedAgain,
                // Content needs one clinician: whoever answers first decides.
                // Clinicians are asked as subject matter experts, so say what in.
                'expertise' => $this->changeRequest->isContentRequest() && filled($this->approver->email)
                    ? \App\Models\ClinicalApprover::where('email', $this->approver->email)->first()?->expertise() ?: null
                    : null,
                'otherClinicians' => $this->changeRequest->isContentRequest() && $this->approver->exists
                    ? $this->changeRequest->approvers()->where('id', '!=', $this->approver->id)->count()
                    : 0,
                'theirNotes' => $this->askedAgain === self::ASKED_FOR_CHANGES ? $this->approver->notes : null,
                'siteNames' => $this->changeRequest->isContentRequest()
                    ? $this->changeRequest->allSites()->pluck('name')->join(', ')
                    : null,
                'customBody' => Setting::get('email_'.$this->templateKey().'_body') ? $emailContent['body'] : null,
                'defaultBody' => $emailContent['body'],
            ],
        );
    }

    /**
     * A clinician checking copy is being asked something different from a site
     * approver agreeing to a change, so content has its own wording — and its
     * own template, so a customised change-lane template cannot leak into it.
     * Revised copy has its own again, so it never reads like the first ask.
     */
    protected function templateKey(): string
    {
        return match (true) {
            !$this->changeRequest->isContentRequest() => 'approval_requested',
            $this->askedAgain !== null => 'content_approval_requested_again',
            default => 'content_approval_requested',
        };
    }

    protected function placeholderValues(): array
    {
        // For access requests the stored page_url is a synthetic placeholder,
        // so substitute something meaningful for the {page_title} token.
        $pageTitle = $this->changeRequest->isAccessRequest()
            ? ($this->changeRequest->cptType->name ?? $this->changeRequest->cpt_slug) . ' access request'
            : ($this->changeRequest->subjectDescription());

        return [
            'reference' => $this->changeRequest->reference,
            'subject' => $this->requestSubject(),
            'site_name' => $this->changeRequest->site->name ?? 'Unknown site',
            'page_title' => $pageTitle,
            'approver_name' => $this->approver->displayName(),
            'requester_name' => $this->changeRequest->requester_name,
            'item_count' => (string) $this->changeRequest->items->count(),
            'deadline_date' => $this->changeRequest->deadline_date?->format('j M Y') ?? '',
        ];
    }
}
