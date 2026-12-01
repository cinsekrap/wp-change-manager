<?php

namespace App\Mail;

use App\Http\Controllers\PublicSite\TrackingController;
use App\Models\ChangeRequest;
use App\Models\Setting;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Str;

/**
 * To the requester, once their request has passed its SLA while it waits for
 * approval. Approvers aren't named: who signs off for a site is the team's
 * arrangement, and the requester may not know them.
 */
class RequestSlaBreachAwaitingApproval extends Mailable
{
    use Concerns\NamesTheRequest;

    public function __construct(
        public ChangeRequest $changeRequest,
    ) {
        $this->changeRequest->loadMissing(['site', 'cptType', 'approvers']);
    }

    public function envelope(): Envelope
    {
        $emailContent = Setting::getEmailContent('sla_breach_awaiting_approval', $this->placeholderValues());

        return new Envelope(subject: $emailContent['subject']);
    }

    public function content(): Content
    {
        $emailContent = Setting::getEmailContent('sla_breach_awaiting_approval', $this->placeholderValues());

        return new Content(
            view: 'emails.sla-breach-awaiting-approval',
            with: [
                'reference' => $this->changeRequest->reference,
                'siteName' => $this->changeRequest->site->name ?? 'Unknown site',
                'pageTitle' => $this->changeRequest->subjectDescription(),
                'isAccessRequest' => $this->changeRequest->isAccessRequest(),
                'cptName' => $this->changeRequest->cptType->name ?? $this->changeRequest->cpt_slug,
                'recipientName' => $this->changeRequest->access_recipient_name,
                'waitingOn' => $this->waitingOn(),
                'askedOn' => $this->askedOn(),
                'trackingUrl' => TrackingController::signedUrl($this->changeRequest),
                'customBody' => Setting::get('email_sla_breach_awaiting_approval_body') ? $emailContent['body'] : null,
                'defaultBody' => $emailContent['body'],
            ],
        );
    }

    /** "1 approver" / "2 approvers" — those who have been asked and haven't answered. */
    private function waitingOn(): string
    {
        $count = max(1, $this->changeRequest->approvers->filter->isOutForDecision()->count());

        return $count.' '.Str::plural('approver', $count);
    }

    /** When the earliest of them was asked, for "waiting since". */
    private function askedOn(): ?string
    {
        return $this->changeRequest->approvers
            ->filter->isOutForDecision()
            ->min('requested_at')
            ?->format('j F Y');
    }

    protected function placeholderValues(): array
    {
        return [
            'subject' => $this->requestSubject(),
            'reference' => $this->changeRequest->reference,
            'site_name' => $this->changeRequest->site->name ?? 'Unknown site',
            'page_title' => $this->changeRequest->subjectDescription(),
            'waiting_on' => $this->waitingOn(),
            'asked_on' => $this->askedOn() ?? '',
        ];
    }
}
