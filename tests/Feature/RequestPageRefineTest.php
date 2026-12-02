<?php

namespace Tests\Feature;

use App\Models\ChangeRequest;
use App\Models\ChangeRequestApprover;
use App\Models\Site;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * The request page after Nic's review: status in one place, approvals in
 * another, actions as buttons, and the tabs reading as what you are on.
 */
class RequestPageRefineTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function content(array $overrides = []): ChangeRequest
    {
        $site = Site::firstOrCreate(['domain' => 'north.example'], ['name' => 'North', 'is_active' => true]);

        return ChangeRequest::create(array_merge([
            'reference' => 'WCR-'.strtoupper(bin2hex(random_bytes(3))), 'request_type' => 'content', 'site_id' => $site->id,
            'page_url' => 'new-content', 'cpt_slug' => 'content', 'status' => 'in_progress', 'content_type' => 'appointment_prep',
            'requester_name' => 'Lucy Marsh', 'requester_email' => 'lucy@example.com', 'draft_content' => 'The copy.',
        ], $overrides));
    }

    /** A slice of the page between two markers. */
    private function between(string $html, string $from, string $to): string
    {
        $start = strpos($html, $from);
        $this->assertNotFalse($start, "No '{$from}' on the page");
        $end = strpos($html, $to, $start);

        return substr($html, $start, ($end ?: strlen($html)) - $start);
    }

    public function test_emailing_the_approvers_is_in_the_approvals_card_not_the_status_card(): void
    {
        $request = $this->content();
        $request->approvers()->create(['name' => 'Dr Hannah Okafor — Paediatrician', 'email' => 'h@example.nhs.uk', 'token' => ChangeRequestApprover::generateToken()]);

        $this->loginAsAdmin();
        $html = $this->get(route('admin.requests.show', $request))->getContent();

        $status = $this->between($html, 'id="statusForm"', '</form>');
        $approvals = $this->between($html, 'id="approvalsCard"', 'Ask a clinical approver');

        $this->assertStringNotContainsString('Email the copy for approval', $status);
        $this->assertStringContainsString('Email the copy for approval (1)', $approvals);
        $this->assertStringContainsString('Email Dr Hannah Okafor asking them to sign off the copy', $approvals);
    }

    public function test_the_status_card_links_to_asking_the_requester_instead_of_explaining(): void
    {
        $this->loginAsAdmin();

        $this->get(route('admin.requests.show', $this->content()))
            ->assertSee('href="#noteBody"', false)
            ->assertSee('Ask Lucy Marsh a question')
            ->assertDontSee('Waiting on them for an answer?');
    }

    public function test_approver_actions_are_buttons_and_recording_an_answer_is_tucked_away(): void
    {
        $request = $this->content(['status' => 'awaiting_approval']);
        $request->approvers()->create(['name' => 'Sam Whitlock', 'email' => 's@example.nhs.uk', 'token' => ChangeRequestApprover::generateToken(), 'requested_at' => now()]);

        $this->loginAsAdmin();
        $approvals = $this->between($this->get(route('admin.requests.show', $request))->getContent(), 'id="approvalsCard"', 'Ask a clinical approver');

        $this->assertMatchesRegularExpression('/class="btn btn-secondary btn-sm">Resend email</', $approvals);
        $this->assertMatchesRegularExpression('/class="btn btn-danger btn-sm">Remove</', $approvals);
        $this->assertMatchesRegularExpression('/<details[^>]*>\s*<summary[^>]*>Record their answer<\/summary>/', $approvals);
    }

    public function test_the_header_shows_content_stage_and_no_duplicate_facts(): void
    {
        $this->loginAsAdmin();
        $html = $this->get(route('admin.requests.show', $this->content(['deadline_date' => now()->addMonth()])))->getContent();
        $header = $this->between($html, 'Back to requests', 'data-facts');

        $this->assertStringContainsString('aria-label="Content stage"', $header);
        // Facts, not instructions: the team know their jobs.
        $this->assertStringNotContainsString('Next:', $html);
        $this->assertStringNotContainsString('Needed by', $header);
        $this->assertStringNotContainsString('North', $header);
        // Said once, in the facts strip.
        $this->assertSame(1, substr_count($html, '<span class="fact-label">Needed by</span>'));
    }

    public function test_the_tabs_are_a_segmented_control(): void
    {
        $this->loginAsAdmin();

        $this->get(route('admin.requests.show', $this->content()))
            ->assertSee('id="tab-work"', false)
            ->assertSee('class="seg" role="tablist"', false)
            ->assertSee('class="seg-item is-on"', false);
    }

    public function test_the_override_is_a_quiet_link_at_the_bottom_of_the_approvals_card(): void
    {
        $request = $this->content(['status' => 'awaiting_approval']);
        $request->approvers()->create(['name' => 'Sam Whitlock', 'email' => 's@example.nhs.uk', 'token' => ChangeRequestApprover::generateToken(), 'requested_at' => now()]);

        $this->loginAsAdmin();
        $html = $this->get(route('admin.requests.show', $request))->getContent();

        $this->assertStringNotContainsString('Override Approvals', $html);
        $this->assertStringNotContainsString('override-btn', $html);
        // Below the way forward: after the clinician picker.
        $this->assertSame(1, substr_count($html, 'Override: approve without a clinician'));
        $this->assertGreaterThan(strpos($html, 'Ask a clinical approver'), strpos($html, 'Override: approve without a clinician'));
    }

    public function test_draft_boxes_grow_to_fit_and_group_remove_is_a_button(): void
    {
        \App\Models\CptType::updateOrCreate(['slug' => 'services'], [
            'name' => 'Services', 'request_mode' => 'normal', 'content_kinds' => ['appointment_prep'],
            'form_config' => ['content_areas' => [
                ['name' => 'Summary', 'type' => 'textarea'],
                ['name' => 'Questions', 'type' => 'group', 'repeatable' => true, 'sub_fields' => [
                    ['name' => 'Question', 'type' => 'text'], ['name' => 'Answer', 'type' => 'textarea'],
                ]],
            ]],
        ]);

        $this->loginAsAdmin();
        $html = $this->get(route('admin.requests.show', $this->content()))->getContent();

        $this->assertMatchesRegularExpression('/name="fields\[Summary\]" rows="5" data-autogrow/', $html);
        $this->assertMatchesRegularExpression('/data-sub="Answer" data-autogrow/', $html);
        $this->assertMatchesRegularExpression('/data-repeat-remove class="btn btn-danger btn-sm">Remove</', $html);
        $this->assertStringContainsString("matches('textarea[data-autogrow]')", $html);
    }
}
