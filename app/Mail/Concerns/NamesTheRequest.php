<?php

namespace App\Mail\Concerns;

use App\Models\ChangeRequest;

/**
 * How an email refers to the request it is about. People recognise a request by
 * what it is for, not by its reference, so subjects lead with this and keep the
 * reference for the body.
 *
 * Expects the mailable to have a public $changeRequest.
 */
trait NamesTheRequest
{
    protected function requestSubject(): string
    {
        $request = $this->changeRequest;

        if ($request->isAccessRequest()) {
            return 'Access: '.($request->cptType->name ?? $request->cpt_slug);
        }

        return $request->subjectDescription();
    }

    /**
     * The app's own label for a status, in this request's lane — never the raw
     * value ("Requires referral", "In progress").
     */
    protected function statusLabelFor(?string $status): string
    {
        return $status === null || $status === ''
            ? ''
            : ChangeRequest::statusLabel($status, $this->changeRequest->request_type);
    }

    /**
     * Lets the view's <title> match the subject actually sent, including any
     * customised template, instead of keeping its own copy that drifts.
     */
    public function buildViewData()
    {
        return array_merge(parent::buildViewData(), ['emailSubject' => $this->subject]);
    }
}
