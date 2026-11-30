<?php

namespace App\Mail;

use App\Models\ChangeRequest;
use App\Models\ChangeRequestApprover;
use App\Models\Setting;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class ApprovalOverridden extends Mailable
{
    use Concerns\NamesTheRequest;

    public function __construct(
        public ChangeRequest $changeRequest,
        public ChangeRequestApprover $approver,
    ) {
        $this->changeRequest->loadMissing(['site', 'items']);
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
            view: 'emails.approval-overridden',
            with: [
                'approverName' => $this->approver->displayName(),
                'reference' => $this->changeRequest->reference,
                'siteName' => $this->changeRequest->site->name ?? 'Unknown site',
                'pageTitle' => $this->changeRequest->subjectDescription(),
                'isContentRequest' => $this->changeRequest->isContentRequest(),
                'customBody' => Setting::get('email_'.$this->templateKey().'_body') ? $emailContent['body'] : null,
                'defaultBody' => $emailContent['body'],
                'overriddenBy' => $this->changeRequest->approvalOverriddenByUser->name ?? 'The marketing team',
            ],
        );
    }

    /**
     * A clinician asked to check content is not progressing a page change,
     * so content has its own template, as the approval request does.
     */
    protected function templateKey(): string
    {
        return $this->changeRequest->isContentRequest() ? 'content_approval_overridden' : 'approval_overridden';
    }

    protected function placeholderValues(): array
    {
        return [
            'reference' => $this->changeRequest->reference,
            'subject' => $this->requestSubject(),
            'site_name' => $this->changeRequest->site->name ?? 'Unknown site',
            'page_title' => $this->changeRequest->subjectDescription(),
            'content_title' => $this->changeRequest->subjectDescription(),
            'approver_name' => $this->approver->displayName(),
            'overridden_by' => $this->changeRequest->approvalOverriddenByUser->name
                ?? ($this->changeRequest->isContentRequest() ? 'The content team' : 'Unknown'),
        ];
    }
}
