<?php

namespace Tests\Feature;

use App\Models\ChangeRequest;
use App\Models\Site;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * What the approvals and status cards say before anything is pressed: who is
 * holding things up, who gets emailed, and what recording a "no" will do.
 */
class ApprovalPanelTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function request(string $type = 'change', string $status = 'referred', array $overrides = []): ChangeRequest
    {
        $site = Site::firstOrCreate(['domain' => 'hcrg.test'], ['name' => 'HCRG', 'is_active' => true]);

        return ChangeRequest::create(array_merge([
            'reference' => 'CR-'.strtoupper(bin2hex(random_bytes(3))),
            'request_type' => $type,
            'site_id' => $site->id,
            'page_url' => $type === 'content' ? 'new-content' : '/a-page',
            'page_title' => 'A page',
            'cpt_slug' => $type === 'content' ? 'content' : 'pages',
            'status' => $status,
            'requester_name' => 'Tom Wright',
            'requester_email' => 'tom@example.com',
            'content_type' => $type === 'content' ? 'service_explainer' : null,
            'draft_content' => $type === 'content' ? 'The copy.' : null,
        ], $overrides));
    }

    public function test_the_card_is_open_and_says_when_a_pending_approver_was_asked(): void
    {
        $request = $this->request();
        $request->approvers()->create([
            'name' => 'Sam Lee', 'email' => 'sam@example.com', 'token' => 'tok', 'requested_at' => now()->subDays(3),
        ]);
        $this->loginAsAdmin();

        $this->get(route('admin.requests.show', $request))
            ->assertSee('id="approvalsBody" class=" border-t', false)
            ->assertSee('Asked 3 days ago')
            ->assertSee('Resend email')
            ->assertSee(route('admin.requests.approvers.resend', [$request, $request->approvers->first()]), false);
    }

    public function test_the_card_stays_closed_when_everyone_has_approved(): void
    {
        $request = $this->request('change', 'approved');
        $request->approvers()->create(['name' => 'Sam Lee', 'status' => 'approved', 'responded_at' => now()]);
        $this->loginAsAdmin();

        $this->get(route('admin.requests.show', $request))
            ->assertSee('id="approvalsBody" class="hidden', false);
    }

    public function test_a_change_offers_asking_for_changes_and_declining_separately(): void
    {
        $request = $this->request();
        $request->approvers()->create(['name' => 'Sam Lee', 'email' => 'sam@example.com', 'token' => 'tok']);
        $this->loginAsAdmin();

        $this->get(route('admin.requests.show', $request))
            ->assertSee('<option value="rejected">Asked for changes</option>', false)
            ->assertSee('<option value="declined">Declined</option>', false)
            ->assertSee('data-reject-label="Record and send back to Tom Wright"', false)
            ->assertSee('data-decline-label="Record and decline request"', false)
            ->assertSee('declines the whole request and emails Tom Wright', false)
            ->assertSee('data-decline-confirm="Decline '.$request->reference, false)
            ->assertSee('Share approver name with the requester');
    }

    public function test_content_asks_for_changes_rather_than_rejecting(): void
    {
        $request = $this->request('content', 'awaiting_approval');
        $request->approvers()->create(['name' => 'Dr Helen Johal', 'email' => 'h@example.nhs.uk', 'token' => 'tok']);
        $this->loginAsAdmin();

        $this->get(route('admin.requests.show', $request))
            ->assertSee('<option value="rejected">Asked for changes</option>', false)
            ->assertSee('Record and return to the content designer')
            ->assertSee('It is not declined.')
            ->assertDontSee('<option value="declined">', false)
            ->assertDontSee('Record and decline request')
            ->assertDontSee('Share approver name with the requester');
    }

    public function test_content_that_was_sent_back_reads_asked_for_changes(): void
    {
        $request = $this->request('content', 'in_progress');
        $request->approvers()->create(['name' => 'Dr Helen Johal', 'email' => 'h@example.nhs.uk', 'status' => 'rejected', 'responded_at' => now()]);
        $this->loginAsAdmin();

        $this->get(route('admin.requests.show', $request))
            ->assertSee('Changes asked for')
            ->assertSee('Asked for changes')
            ->assertDontSee('Has rejections');
    }

    public function test_each_approval_says_which_version_it_was_for(): void
    {
        $request = $this->request('content', 'approved');
        $request->approvers()->create([
            'name' => 'Dr Helen Johal', 'email' => 'h@example.nhs.uk', 'status' => 'approved', 'responded_at' => now(),
            'approved_content_hash' => $request->draftContentHash(), 'approved_content_snapshot' => 'The copy.',
        ]);
        $request->approvers()->create([
            'name' => 'Dr Older', 'email' => 'o@example.nhs.uk', 'status' => 'approved', 'responded_at' => now(),
            'approved_content_hash' => hash('sha256', 'An older draft.'), 'approved_content_snapshot' => 'An older draft.',
        ]);
        $this->loginAsAdmin();

        $this->get(route('admin.requests.show', $request))
            ->assertSee('Approved this version')
            ->assertSee('Approved an earlier version')
            ->assertSee('View the text they approved')
            ->assertSee('An older draft.');
    }

    public function test_the_status_card_says_who_is_emailed(): void
    {
        $this->loginAsAdmin();

        $this->get(route('admin.requests.show', $this->request()))
            ->assertSee('Emails Tom Wright')
            ->assertSee('Reason (required) — sent to the requester');

        $this->get(route('admin.requests.show', $this->request('content', 'in_progress', ['requester_name' => null, 'requester_email' => null])))
            ->assertSee('No email — no requester');
    }

    public function test_awaiting_user_is_reached_by_asking_a_question_not_the_dropdown(): void
    {
        $request = $this->request('change', 'requested');
        $this->loginAsAdmin();

        $this->get(route('admin.requests.show', $request))
            ->assertDontSee('data-status="awaiting_user"', false)
            ->assertSee('Send as a question');

        $this->patch(route('admin.requests.status', $request), ['status' => 'awaiting_user'])
            ->assertSessionHasErrors('status');
        $this->assertSame('requested', $request->fresh()->status);

        // Already waiting: the menu says so, and nothing moves it by accident.
        $waiting = $this->request('change', 'awaiting_user');
        $this->get(route('admin.requests.show', $waiting))
            ->assertSee('id="statusSelect" value="awaiting_user"', false);
    }

    public function test_going_live_without_an_address_warns(): void
    {
        $this->loginAsAdmin();

        $this->get(route('admin.requests.show', $this->request('content', 'approved')))
            ->assertSee('id="noPublishedUrlWarning"', false);

        $this->get(route('admin.requests.show', $this->request('content', 'approved', ['published_url' => 'https://hcrg.test/live'])))
            ->assertDontSee('id="noPublishedUrlWarning"', false);
    }

    public function test_a_response_date_cannot_be_in_the_future(): void
    {
        $request = $this->request();
        $approver = $request->approvers()->create(['name' => 'Sam Lee', 'email' => 'sam@example.com', 'token' => 'tok']);
        $this->loginAsAdmin();

        $this->patch(route('admin.requests.approvers.update', [$request, $approver]), [
            'status' => 'approved',
            'responded_at' => now()->addDay()->format('Y-m-d\TH:i'),
        ])->assertSessionHasErrors('responded_at');

        $this->assertTrue($approver->fresh()->isPending());
    }

    public function test_a_response_date_cannot_be_before_the_approver_was_added(): void
    {
        $request = $this->request();
        $approver = $request->approvers()->create(['name' => 'Sam Lee', 'email' => 'sam@example.com', 'token' => 'tok']);
        $this->loginAsAdmin();

        $this->patch(route('admin.requests.approvers.update', [$request, $approver]), [
            'status' => 'approved',
            'responded_at' => now()->subWeek()->format('Y-m-d\TH:i'),
        ])->assertSessionHasErrors('responded_at');

        $this->patch(route('admin.requests.approvers.update', [$request, $approver]), [
            'status' => 'approved',
            'responded_at' => now()->format('Y-m-d\TH:i'),
        ])->assertSessionHasNoErrors();
    }
}
