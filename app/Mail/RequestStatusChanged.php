<?php

namespace App\Mail;

use App\Models\ChangeRequest;
use App\Models\Setting;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class RequestStatusChanged extends Mailable
{
    use Concerns\NamesTheRequest;

    public function __construct(
        public ChangeRequest $changeRequest,
        public string $oldStatus,
        public string $newStatus,
    ) {
        $this->changeRequest->loadMissing(['site', 'items', 'cptType']);
    }

    public function envelope(): Envelope
    {
        $emailContent = Setting::getEmailContent('status_changed', $this->placeholderValues());

        return new Envelope(
            subject: $emailContent['subject'],
        );
    }

    public function content(): Content
    {
        $emailContent = Setting::getEmailContent('status_changed', $this->placeholderValues());
        $defaults = config('email-templates.status_changed');

        return new Content(
            view: 'emails.request-status-changed',
            with: [
                'reference' => $this->changeRequest->reference,
                'siteName' => $this->changeRequest->site->name ?? 'Unknown site',
                'pageTitle' => $this->changeRequest->subjectDescription(),
                'pageUrl' => match (true) {
                    $this->changeRequest->isIssue() => \App\Support\SafeUrl::for($this->changeRequest->issuePageUrl()),
                    $this->changeRequest->is_new_page || $this->changeRequest->isAccessRequest() => null,
                    default => \App\Support\SafeUrl::for($this->changeRequest->page_url),
                },
                'isIssue' => $this->changeRequest->isIssue(),
                'isBug' => $this->changeRequest->isBug(),
                'duplicateOfReference' => $this->newStatus === 'duplicate' ? $this->changeRequest->duplicateOf?->reference : null,
                'isNewPage' => $this->changeRequest->is_new_page,
                'isAccessRequest' => $this->changeRequest->isAccessRequest(),
                'isContentRequest' => $this->changeRequest->isContentRequest(),
                'cptName' => $this->changeRequest->cptType->name ?? $this->changeRequest->cpt_slug,
                'recipientName' => $this->changeRequest->access_recipient_name,
                'itemCount' => $this->changeRequest->items->count(),
                'items' => $this->changeRequest->items->take(5),
                'oldStatusLabel' => $this->statusLabelFor($this->oldStatus),
                'newStatusLabel' => $this->statusLabelFor($this->newStatus),
                'rawStatus' => $this->newStatus,
                // Content let through by a super admin has no clinician's
                // sign-off, so the email must not say it has one.
                'approvedBy' => $this->newStatus === 'approved' && $this->changeRequest->isContentRequest() && $this->changeRequest->approval_overridden
                    ? ($this->changeRequest->approvalOverriddenByUser->name ?? 'The content team')
                    : null,
                'rejectionReason' => $this->changeRequest->rejection_reason,
                'trackingUrl' => \App\Http\Controllers\PublicSite\TrackingController::signedUrl($this->changeRequest),
                'respondUrl' => $this->newStatus === 'awaiting_user' ? \App\Http\Controllers\PublicSite\ClarificationController::respondUrl($this->changeRequest) : null,
                'customBody' => Setting::get('email_status_changed_body') ? $emailContent['body'] : null,
                'defaultBody' => $emailContent['body'],
            ],
        );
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
            'old_status' => $this->statusLabelFor($this->oldStatus),
            'new_status' => $this->statusLabelFor($this->newStatus),
            'rejection_reason' => $this->changeRequest->rejection_reason ?? '',
        ];
    }
}
