<?php

namespace App\Mail;

use App\Models\ChangeRequest;
use App\Models\Setting;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * To whoever reported a bug or suggested an idea, when they send it. Neither
 * is approved or timed like a change request, so the change lane's "submitted"
 * email would promise the wrong things.
 */
class IssueReceived extends Mailable
{
    use Concerns\NamesTheRequest;

    public function __construct(
        public ChangeRequest $changeRequest,
    ) {
        $this->changeRequest->loadMissing('site');
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->emailContent()['subject']);
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.issue-received',
            with: [
                'isBug' => $this->changeRequest->isBug(),
                'reference' => $this->changeRequest->reference,
                'summary' => $this->changeRequest->subjectDescription(),
                'siteName' => $this->changeRequest->site->name ?? 'Unknown site',
                'pageUrl' => $this->changeRequest->issuePageUrl(),
                'trackingUrl' => \App\Http\Controllers\PublicSite\TrackingController::signedUrl($this->changeRequest),
                'bodyText' => $this->emailContent()['body'],
            ],
        );
    }

    private function templateKey(): string
    {
        return $this->changeRequest->isBug() ? 'bug_received' : 'idea_received';
    }

    private function emailContent(): array
    {
        return Setting::getEmailContent($this->templateKey(), [
            'reference' => $this->changeRequest->reference,
            'subject' => $this->requestSubject(),
            'site_name' => $this->changeRequest->site->name ?? 'Unknown site',
        ]);
    }
}
