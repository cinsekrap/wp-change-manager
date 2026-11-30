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
        $emailContent = Setting::getEmailContent('approval_overridden', $this->placeholderValues());

        return new Envelope(
            subject: $emailContent['subject'],
        );
    }

    public function content(): Content
    {
        $emailContent = Setting::getEmailContent('approval_overridden', $this->placeholderValues());
        $defaults = config('email-templates.approval_overridden');

        return new Content(
            view: 'emails.approval-overridden',
            with: [
                'approverName' => $this->approver->displayName(),
                'reference' => $this->changeRequest->reference,
                'siteName' => $this->changeRequest->site->name ?? 'Unknown site',
                'pageTitle' => $this->changeRequest->subjectDescription(),
                'customBody' => Setting::get('email_approval_overridden_body') ? $emailContent['body'] : null,
                'defaultBody' => $emailContent['body'],
                'overriddenBy' => $this->changeRequest->approvalOverriddenByUser->name ?? 'The marketing team',
            ],
        );
    }

    protected function placeholderValues(): array
    {
        return [
            'reference' => $this->changeRequest->reference,
            'subject' => $this->requestSubject(),
            'site_name' => $this->changeRequest->site->name ?? 'Unknown site',
            'page_title' => $this->changeRequest->subjectDescription(),
            'approver_name' => $this->approver->displayName(),
            'overridden_by' => $this->changeRequest->approvalOverriddenByUser->name ?? 'Unknown',
        ];
    }
}
