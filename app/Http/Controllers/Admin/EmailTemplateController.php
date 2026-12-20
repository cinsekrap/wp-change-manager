<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\AccessGranted;
use App\Mail\ApprovalDeclined;
use App\Mail\ApprovalOverridden;
use App\Mail\ApprovalRequested;
use App\Mail\ClarificationRequested;
use App\Mail\ClarificationResponded;
use App\Mail\NewRequestAlert;
use App\Mail\RequestChase;
use App\Mail\RequestOnHold;
use App\Mail\RequestStatusChanged;
use App\Mail\RequestSubmitted;
use App\Mail\ScheduledForActionToday;
use App\Mail\TrainingConfirmed;
use App\Mail\TrainingRequested;
use App\Models\ChangeRequest;
use App\Models\ChangeRequestApprover;
use App\Models\CptType;
use App\Models\Setting;
use App\Services\AuditService;
use Illuminate\Http\Request;

class EmailTemplateController extends Controller
{
    /**
     * Show the email template editor.
     */
    public function index()
    {
        $defaults = config('email-templates');
        $templates = [];

        foreach ($defaults as $key => $tpl) {
            $templates[$key] = [
                'name' => $tpl['name'],
                'description' => $tpl['description'],
                'placeholders' => $tpl['placeholders'],
                'default_subject' => $tpl['subject'],
                'default_body' => $tpl['body'],
                'subject' => Setting::get("email_{$key}_subject") ?? '',
                'body' => Setting::get("email_{$key}_body") ?? '',
            ];
        }

        return view('admin.settings.email-templates', compact('templates'));
    }

    /**
     * Save custom email template content.
     */
    public function update(Request $request)
    {
        $defaults = config('email-templates');

        foreach (array_keys($defaults) as $key) {
            $subject = $request->input("templates.{$key}.subject");
            $body = $request->input("templates.{$key}.body");

            // Only store if different from default (or if explicitly provided)
            if ($subject !== null && $subject !== '') {
                Setting::set("email_{$key}_subject", $subject);
            } else {
                Setting::where('key', "email_{$key}_subject")->delete();
            }

            if ($body !== null && $body !== '') {
                Setting::set("email_{$key}_body", $body);
            } else {
                Setting::where('key', "email_{$key}_body")->delete();
            }
        }

        AuditService::log(
            action: 'updated',
            description: 'Updated email templates',
        );

        return redirect()->route('admin.settings.email-templates')->with('success', 'Email templates saved.');
    }

    /**
     * Reset a single email template to its defaults.
     */
    public function reset(Request $request)
    {
        $request->validate([
            'template' => 'required|string|in:' . implode(',', array_keys(config('email-templates'))),
        ]);

        $key = $request->input('template');
        Setting::where('key', "email_{$key}_subject")->delete();
        Setting::where('key', "email_{$key}_body")->delete();

        return redirect()->route('admin.settings.email-templates')->with('success', 'Template "' . config("email-templates.{$key}.name") . '" reset to default.');
    }

    /**
     * Render a live preview of a mailable template.
     */
    public function preview(string $template)
    {
        // Build a sample change request for preview
        $sample = ChangeRequest::with(['site', 'items'])->latest()->first();

        if (!$sample) {
            // Create a fake one in memory (not persisted)
            $sample = new ChangeRequest([
                'reference' => 'WCR-20260327-001',
                'page_url' => 'https://example.com/services/health-visiting',
                'page_title' => 'Health Visiting',
                'cpt_slug' => 'services',
                'status' => 'approved',
                'requester_name' => 'Jane Smith',
                'requester_email' => 'jane@example.com',
                'deadline_date' => now()->addDays(7),
                'scheduled_date' => now(),
                'created_at' => now()->subHours(72),
                'updated_at' => now()->subHours(48),
            ]);
            $sample->id = 0;
            $sample->setRelation('site', new \App\Models\Site(['name' => 'Example Site', 'domain' => 'example.com']));
            $sample->setRelation('items', collect());
        }

        // Sample assignee for the request-assigned preview
        $sampleAssignee = \App\Models\User::first() ?: new \App\Models\User([
            'name' => 'Sam Taylor',
            'email' => 'sam.taylor@example.com',
        ]);

        // Sample watcher for the watch-confirmation preview
        $sampleWatcher = new \App\Models\ChangeRequestWatcher([
            'email' => 'someone@example.com',
            'token' => 'sample-preview-token',
        ]);

        // Build a sample approver for the approval email preview
        $sampleApprover = new ChangeRequestApprover([
            'name' => 'Dr Helen Johal',
            'email' => 'h.johal@nhs.net',
            'token' => 'sample-preview-token',
        ]);
        $sampleApprover->setRelation('changeRequest', $sample);

        // Force access-request attributes in memory (not persisted) so the
        // training previews render even when the latest real request isn't one
        if (in_array($template, ['training-requested', 'training-confirmed', 'access-granted'])) {
            $sample->request_type = 'access';
            $sample->access_recipient_name = $sample->access_recipient_name ?: 'Jane Smith';
            $sample->access_recipient_email = $sample->access_recipient_email ?: 'jane@example.com';
            $sample->training_token = 'sample-preview-token';
            $sample->training_confirmed_at = now();
            $sample->setRelation('cptType', new CptType([
                'slug' => $sample->cpt_slug ?: 'events',
                'name' => 'Events',
                'training_url' => 'https://example.com/training-video',
            ]));
        }

        // Force content attributes in memory so the content previews render even
        // when the latest real request is a change request.
        if (str_starts_with($template, 'content-') || in_array($template, ['watch-confirmation', 'blog-post-received'], true)) {
            $sample->request_type = 'content';
            $sample->content_type = $sample->content_type ?: 'service_explainer';
            $sample->public_title = $sample->public_title ?: 'What happens at your first appointment';
            if (!$sample->relationLoaded('additionalSites')) {
                $sample->setRelation('additionalSites', collect());
            }
        }
        if ($template === 'blog-post-received') {
            $sample->content_type = 'blog_post';
            $sample->public_title = null;
            $sample->page_title = 'Our new podiatry clinic opens in March';
        }

        // Bug and idea previews render even when the latest request is neither.
        if (in_array($template, ['bug-received', 'idea-received'], true)) {
            $sample->request_type = $template === 'bug-received' ? 'bug' : 'idea';
            $sample->page_url = \App\Models\ChangeRequest::WHOLE_SITE;
            $sample->issue_details = $template === 'bug-received'
                ? ['summary' => 'The referral form goes blank when I press Submit']
                : ['summary' => 'Show clinic opening times on the service pages'];
        }

        // The change-lane approval email, even when the latest request is content:
        // content has its own template and preview.
        if (in_array($template, ['approval-requested', 'approval-overridden']) && $sample->request_type === 'content') {
            $sample->request_type = 'change';
        }

        // Force on-hold attributes in memory so the preview always has a reason
        if ($template === 'request-on-hold') {
            $sample->status = 'on_hold';
            $sample->hold_reason = $sample->hold_reason ?: 'We are waiting for content sign-off from the service lead before we can make these changes.';
        }

        // Force clarification attributes in memory so the previews always have content
        if (in_array($template, ['clarification-requested', 'clarification-response'])) {
            $sample->status = $template === 'clarification-requested' ? 'awaiting_user' : 'approved';
            $sample->clarification_message = $sample->clarification_message
                ?: 'Could you confirm which of the two phone numbers on this page is correct?';
        }

        $mailable = match ($template) {
            'request-submitted' => new RequestSubmitted($sample),
            'status-changed' => new RequestStatusChanged($sample, 'requested', 'approved'),
            'request-on-hold' => new RequestOnHold($sample),
            'clarification-requested' => new ClarificationRequested($sample),
            'clarification-response' => new ClarificationResponded($sample, 'The second number is the right one — I have updated the wording too.', 1),
            'new-request-alert' => new NewRequestAlert($sample),
            'connector-alert' => new \App\Mail\ConnectorAlert(
                $sample->site ?? new \App\Models\Site(['name' => 'Example Site', 'domain' => 'example.com']),
                'used from a new address',
                'Its WordPress plugin called ACME Change from 203.0.113.7, not 198.51.100.20 as before. That\'s expected if the website moved hosting. If it didn\'t, its connection code may have been copied: make a new one.',
            ),
            'approval-requested' => new ApprovalRequested($sample, $sampleApprover),
            'content-approval-requested' => new ApprovalRequested($sample, $sampleApprover),
            'content-approval-requested-again' => new ApprovalRequested(
                $sample,
                $sampleApprover->fill(['notes' => 'The dosage line needs a caveat for people with kidney problems.']),
                ApprovalRequested::ASKED_FOR_CHANGES,
            ),
            'approval-overridden' => new ApprovalOverridden($sample, $sampleApprover),
            'content-approval-overridden' => new ApprovalOverridden($sample, $sampleApprover),
            'approval-declined' => new ApprovalDeclined($sample, $sampleApprover),
            'request-chase' => new RequestChase($sample),
            'sla-breach-awaiting-approval' => new \App\Mail\RequestSlaBreachAwaitingApproval($sample),
            'scheduled-today' => new ScheduledForActionToday($sample),
            'training-requested' => new TrainingRequested($sample),
            'training-confirmed' => new TrainingConfirmed($sample),
            'access-granted' => new AccessGranted($sample),
            'content-suggestion-received', 'blog-post-received' => new \App\Mail\ContentSuggestionReceived($sample),
            'bug-received', 'idea-received' => new \App\Mail\IssueReceived($sample),
            'content-revision-needed' => new \App\Mail\ContentRevisionNeeded($sample, $sampleApprover),
            'content-changes-asked' => new \App\Mail\ContentChangesAsked($sample, $sampleApprover, new ChangeRequestApprover([
                'name' => 'Dr Cara Byrne — Lead Nurse',
                'email' => 'c.byrne@nhs.net',
            ])),
            'content-approved-by-colleague' => new \App\Mail\ContentApprovedByColleague($sample, $sampleApprover, new ChangeRequestApprover([
                'name' => 'Dr Cara Byrne — Lead Nurse',
                'email' => 'c.byrne@nhs.net',
            ])),
            'content-published' => new \App\Mail\ContentPublished($sample),
            'watch-confirmation' => new \App\Mail\WatchConfirmation($sample, $sampleWatcher),
            // These two are in config but had no preview; generating the list surfaced them.
            'request-assigned' => new \App\Mail\RequestAssigned($sample, $sampleAssignee),
            'group-approval-satisfied' => new \App\Mail\GroupApprovalSatisfied($sample, $sampleApprover, 'Dr Helen Johal'),
            default => abort(404),
        };

        return $mailable->render();
    }
}
