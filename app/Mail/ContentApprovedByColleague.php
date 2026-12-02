<?php

namespace App\Mail;

use App\Models\ChangeRequest;
use App\Models\ChangeRequestApprover;
use App\Models\Setting;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * To the other clinicians reading a piece of content, when one of them
 * approves it. The first answer decides, so theirs is no longer needed and
 * their link stops working.
 */
class ContentApprovedByColleague extends Mailable
{
    use Concerns\NamesTheRequest;

    public function __construct(
        public ChangeRequest $changeRequest,
        public ChangeRequestApprover $approver,
        public ChangeRequestApprover $colleague,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->emailContent()['subject']);
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.content-approved-by-colleague',
            with: [
                'approverName' => $this->approver->displayName(),
                'reference' => $this->changeRequest->reference,
                'contentTitle' => $this->changeRequest->subjectDescription(),
                'bodyText' => $this->emailContent()['body'],
            ],
        );
    }

    private function emailContent(): array
    {
        return Setting::getEmailContent('content_approved_by_colleague', [
            'reference' => $this->changeRequest->reference,
            'subject' => $this->requestSubject(),
            'content_title' => $this->changeRequest->subjectDescription(),
            'approver_name' => $this->approver->displayName(),
            'colleague_name' => $this->colleague->displayName(),
        ]);
    }
}
