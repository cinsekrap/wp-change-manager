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

    public function test_the_stage_bar_carries_no_instructions(): void
    {
        // The team know their jobs: the bar says where it is, not what to do.
        $stage = $this->stage($this->content());

        $this->assertStringNotContainsString('Next:', $stage);
        $this->assertStringNotContainsString('href="#publicTitle"', $stage);
    }

    public function test_awaiting_approval_names_who_it_is_with_in_the_facts(): void
    {
        $request = $this->content(['status' => 'awaiting_approval', 'draft_content' => 'Some copy.']);
        $request->approvers()->create(['name' => 'Dr Cara Byrne', 'email' => 'c@example.nhs.uk', 'token' => 'x', 'requested_at' => now()]);
        $this->loginAsAdmin();

        $this->get(route('admin.requests.show', $request))
            ->assertSeeInOrder(['data-facts', 'Clinical sign-off', 'With Dr Cara Byrne'], false);
    }

    public function test_signed_off_copy_names_who_signed_it(): void
    {
        $request = $this->content(['status' => 'awaiting_approval', 'draft_content' => 'Some copy.']);
        $request->approvers()->create([
            'name' => 'Dr Cara Byrne', 'email' => 'c@example.nhs.uk', 'status' => 'approved', 'responded_at' => now(),
            'approved_content_hash' => $request->draftContentHash(), 'approved_content_snapshot' => 'Some copy.',
        ]);
        $this->loginAsAdmin();

        $this->get(route('admin.requests.show', $request))
            ->assertSeeInOrder(['Clinical sign-off', 'Signed off', 'by Dr Cara Byrne'], false);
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
