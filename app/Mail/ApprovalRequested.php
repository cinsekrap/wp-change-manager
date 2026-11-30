<?php

namespace App\Mail;

use App\Models\ChangeRequest;
use App\Models\ChangeRequestApprover;
use App\Models\Setting;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class ApprovalRequested extends Mailable
{
    use Concerns\NamesTheRequest;

    public function __construct(
        public ChangeRequest $changeRequest,
        public ChangeRequestApprover $approver,
    ) {
        $this->changeRequest->loadMissing(['site', 'items', 'cptType']);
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
     */
    protected function templateKey(): string
    {
        return $this->changeRequest->isContentRequest() ? 'content_approval_requested' : 'approval_requested';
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
