<?php

namespace Tests\Feature;

use App\Mail\ApprovalRequested;
use App\Mail\RequestChase;
use App\Mail\RequestStatusChanged;
use App\Models\ChangeRequest;
use App\Models\ChangeRequestApprover;
use App\Models\Setting;
use App\Models\Site;
use Tests\TestCase;

/**
 * Emails name the request by what it is for, use the app's own status labels,
 * and speak the lane's language — a clinician checking copy is not being asked
 * whether the marketing team may make some changes.
 */
class EmailWordingTest extends TestCase
{
    private function site(): Site
    {
        return Site::create(['name' => 'Surrey Child and Family', 'domain' => 'scf.example', 'is_active' => true]);
    }

    private function changeRequest(array $overrides = []): ChangeRequest
    {
        return ChangeRequest::create(array_merge([
            'reference' => 'WCR-20261130-001',
            'site_id' => $this->site()->id,
            'page_url' => 'https://scf.example/contact',
            'page_title' => 'Contact us',
            'cpt_slug' => 'page',
            'status' => 'requested',
            'requester_name' => 'Req Uester',
            'requester_email' => 'req@example.com',
        ], $overrides));
    }

    private function contentRequest(array $overrides = []): ChangeRequest
    {
        return $this->changeRequest(array_merge([
            'reference' => 'CR-20261130-002',
            'request_type' => 'content',
            'page_url' => 'new-content',
            'page_title' => null,
            'cpt_slug' => 'content',
            'status' => 'awaiting_approval',
            'content_type' => 'service_explainer',
            'public_title' => 'Getting tested for STIs',
            'draft_content' => 'Testing is free and confidential.',
        ], $overrides));
    }

    private function approver(ChangeRequest $request): ChangeRequestApprover
    {
        return ChangeRequestApprover::create([
            'change_request_id' => $request->id,
            'name' => 'Dr Helen Johal',
            'email' => 'helen@example.com',
            'status' => 'pending',
            'token' => 'tok-'.bin2hex(random_bytes(4)),
        ]);
    }

    public function test_status_change_subject_leads_with_the_subject_and_uses_the_app_label(): void
    {
        $mail = new RequestStatusChanged($this->changeRequest(['status' => 'requires_referral']), 'requested', 'requires_referral');

        $this->assertSame('Contact us: now Requires Referral', $mail->envelope()->subject);
        $this->assertStringNotContainsString('Requires referral', $mail->render());
    }

    public function test_content_status_change_uses_content_stage_names(): void
    {
        $mail = new RequestStatusChanged($this->contentRequest(['status' => 'in_progress']), 'scoped', 'in_progress');
        $html = $mail->render();

        $this->assertSame('Getting tested for STIs: now Being Written', $mail->envelope()->subject);
        $this->assertStringContainsString('Sized Up', $html);
        $this->assertStringNotContainsString('In progress', $html);
        $this->assertStringNotContainsString('in_progress', $html);
        $this->assertStringNotContainsString('change request', $html);
    }

    public function test_content_approved_email_does_not_promise_the_change_queue(): void
    {
        $html = (new RequestStatusChanged($this->contentRequest(['status' => 'approved']), 'awaiting_approval', 'approved'))->render();

        $this->assertStringContainsString('clinically approved', $html);
        $this->assertStringNotContainsString('actioned by the marketing team', $html);
    }

    public function test_chase_uses_the_app_label_not_the_raw_status(): void
    {
        $request = $this->changeRequest(['status' => 'awaiting_user']);
        $mail = new RequestChase($request);

        $this->assertSame('Needs attention: Contact us', $mail->envelope()->subject);
        $this->assertStringContainsString('Awaiting User', $mail->render());
    }

    public function test_change_approval_subject_is_action_first_and_names_the_site(): void
    {
        $request = $this->changeRequest(['status' => 'referred']);
        $mail = new ApprovalRequested($request, $this->approver($request));

        $this->assertSame('Please review: Contact us (Surrey Child and Family)', $mail->envelope()->subject);
        $this->assertStringContainsString('happy for the marketing team', $mail->render());
    }

    public function test_clinical_approval_email_asks_about_clinical_safety(): void
    {
        $request = $this->contentRequest();
        $mail = new ApprovalRequested($request, $this->approver($request));
        $html = $mail->render();

        $this->assertSame('Please review: Getting tested for STIs', $mail->envelope()->subject);
        $this->assertStringContainsString('clinically safe', $html);
        $this->assertStringContainsString('Ask for changes', $html);
        $this->assertStringNotContainsString('happy for the marketing team', $html);
        // The <title> follows the subject actually sent.
        $this->assertStringContainsString('<title>Please review: Getting tested for STIs</title>', $html);
    }

    public function test_a_customised_change_template_does_not_leak_into_clinical_approval(): void
    {
        Setting::set('email_approval_requested_body', 'Custom change-lane wording about the marketing team.');

        $request = $this->contentRequest();
        $html = (new ApprovalRequested($request, $this->approver($request)))->render();

        $this->assertStringNotContainsString('Custom change-lane wording', $html);
    }

    public function test_customised_subjects_written_against_the_old_placeholders_still_work(): void
    {
        Setting::set('email_status_changed_subject', 'Change Request {reference} — {new_status}');

        $mail = new RequestStatusChanged($this->contentRequest(['status' => 'scoped']), 'suggested', 'scoped');

        $this->assertSame('Change Request CR-20261130-002 — Sized Up', $mail->envelope()->subject);
    }

    public function test_access_requests_are_named_by_what_they_give_access_to(): void
    {
        $request = $this->changeRequest([
            'request_type' => 'access',
            'cpt_slug' => 'events',
            'page_url' => 'access-request',
            'access_recipient_name' => 'Alex Recipient',
            'access_recipient_email' => 'alex@example.com',
            'status' => 'referred',
        ]);

        $mail = new ApprovalRequested($request, $this->approver($request));

        $this->assertSame('Please review: Access: events (Surrey Child and Family)', $mail->envelope()->subject);
    }

    public function test_the_clinical_approval_preview_renders(): void
    {
        $this->contentRequest();
        $this->loginAsAdmin();

        $this->get(route('admin.settings.mail.preview', 'content-approval-requested'))
            ->assertSuccessful()
            ->assertSee('clinically safe');

        // The change-lane preview stays change-lane even when the latest request is content.
        $this->get(route('admin.settings.mail.preview', 'approval-requested'))
            ->assertSuccessful()
            ->assertSee('happy for the marketing team');
    }
}
