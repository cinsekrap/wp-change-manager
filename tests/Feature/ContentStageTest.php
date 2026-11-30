<?php

namespace Tests\Feature;

use App\Models\ChangeRequest;
use App\Models\Site;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * A content request looked the same from Suggested to Live. The stage line under
 * the header says where it is and the one thing that moves it on, worked out from
 * what is actually there rather than from the status alone.
 */
class ContentStageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function content(array $overrides = []): ChangeRequest
    {
        $site = Site::firstOrCreate(['domain' => 'hcrg.test'], ['name' => 'HCRG', 'is_active' => true]);

        return ChangeRequest::create(array_merge([
            'reference' => 'CR-'.strtoupper(bin2hex(random_bytes(3))),
            'request_type' => 'content',
            'site_id' => $site->id,
            'page_url' => 'new-content',
            'page_title' => 'A working title',
            'cpt_slug' => 'content',
            'status' => 'suggested',
            'requester_name' => 'Jane Doe',
            'requester_email' => 'jane@example.com',
            'content_type' => 'referral_self',
        ], $overrides));
    }

    private function stage(ChangeRequest $request): string
    {
        $this->loginAsAdmin();
        $html = $this->get(route('admin.requests.show', $request))->assertSuccessful()->getContent();

        $start = strpos($html, 'aria-label="Content stage"');
        $this->assertNotFalse($start, 'No stage line on the page');

        return substr($html, $start, strpos($html, '</nav>', $start) - $start);
    }

    public function test_every_stage_is_shown_with_the_current_one_marked(): void
    {
        $stage = $this->stage($this->content(['status' => 'in_progress']));

        foreach (['Suggested', 'Sized Up', 'Being Written', 'Awaiting Clinical Approval', 'Approved', 'Live'] as $label) {
            $this->assertStringContainsString($label, $stage);
        }
        $this->assertStringContainsString('Being Written', substr($stage, strpos($stage, 'aria-current="step"'), 400));
    }

    public function test_a_suggestion_without_a_public_title_is_told_to_add_one(): void
    {
        $stage = $this->stage($this->content());

        $this->assertStringContainsString('so it shows on the suggestions list', $stage);
        $this->assertStringContainsString('href="#publicTitle"', $stage);
    }

    public function test_with_a_public_title_the_next_step_is_sizing_it_up(): void
    {
        $stage = $this->stage($this->content(['public_title' => 'Your first appointment']));

        $this->assertStringNotContainsString('href="#publicTitle"', $stage);
        $this->assertStringContainsString('Sized Up', $stage);
        $this->assertStringContainsString('Size it up', $stage);
    }

    public function test_being_written_with_copy_and_no_approver_asks_for_a_clinician(): void
    {
        $stage = $this->stage($this->content(['status' => 'in_progress', 'draft_content' => 'Some copy.']));

        $this->assertStringContainsString('Choose a clinical approver', $stage);
    }

    public function test_awaiting_approval_names_who_it_is_waiting_on(): void
    {
        $request = $this->content(['status' => 'awaiting_approval', 'draft_content' => 'Some copy.']);
        $request->approvers()->create(['name' => 'Dr Cara Byrne', 'email' => 'c@example.nhs.uk', 'token' => 'x', 'requested_at' => now()]);

        $this->assertStringContainsString('Waiting on Dr Cara Byrne', $this->stage($request));
    }

    public function test_approved_without_addresses_asks_for_them_then_live(): void
    {
        $stage = $this->stage($this->content(['status' => 'approved']));

        $this->assertStringContainsString('Publish, record', $stage);
        $this->assertStringContainsString('then mark it Live', $stage);
    }

    public function test_approved_with_every_address_recorded_just_needs_marking_live(): void
    {
        $stage = $this->stage($this->content(['status' => 'approved', 'published_url' => 'https://hcrg.test/page']));

        $this->assertStringContainsString('Mark it Live', $stage);
        $this->assertStringNotContainsString('Publish, record', $stage);
    }

    public function test_a_paused_request_shows_where_it_will_pick_up(): void
    {
        $request = $this->content(['status' => 'in_progress']);
        $request->update(['status' => 'on_hold', 'hold_reason' => 'Waiting for the service to confirm.']);

        $stage = $this->stage($request->fresh());

        $this->assertStringContainsString('On hold', $stage);
        $this->assertStringContainsString('picks up from Being Written', $stage);
    }

    public function test_change_requests_have_no_stage_line(): void
    {
        $request = $this->content(['request_type' => 'change', 'page_url' => '/a-page', 'cpt_slug' => 'pages', 'status' => 'requested']);
        $this->loginAsAdmin();

        $this->get(route('admin.requests.show', $request))
            ->assertSuccessful()
            ->assertDontSee('aria-label="Content stage"', false);
    }
}
