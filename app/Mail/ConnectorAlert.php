<?php

namespace App\Mail;

use App\Models\Setting;
use App\Models\Site;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** To super admins: something changed with a website's WordPress connection. */
class ConnectorAlert extends Mailable
{
    public function __construct(
        public Site $site,
        public string $event,
        public string $detail,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: Setting::getEmailContent('connector_alert', $this->placeholderValues())['subject']);
    }

    public function content(): Content
    {
        $emailContent = Setting::getEmailContent('connector_alert', $this->placeholderValues());

        return new Content(
            view: 'emails.connector-alert',
            with: [
                'siteName' => $this->site->name,
                'event' => $this->event,
                'detail' => $this->detail,
                'adminUrl' => $this->site->exists ? route('admin.sites.edit', $this->site).'#connector' : route('admin.sites.index'),
                'auditUrl' => route('admin.audit-log'),
                'body' => $emailContent['body'],
            ],
        );
    }

    protected function placeholderValues(): array
    {
        return ['site_name' => $this->site->name, 'event' => $this->event, 'detail' => $this->detail];
    }
}
