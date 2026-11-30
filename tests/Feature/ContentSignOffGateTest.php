<?php

namespace Tests\Feature;

use App\Models\ChangeRequest;
use App\Models\Site;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Content can't be approved, scheduled or go live until a clinician has signed
 * off the copy as it stands, or a super admin has recorded an override. With
 * nobody asked, it used to count as "approvals complete".
 */
class ContentSignOffGateTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function content(string $status = 'in_progress'): ChangeRequest
    {
        $site = Site::firstOrCreate(['domain' => 'hcrg.test'], ['name' => 'HCRG', 'is_active' => true]);

        return ChangeRequest::create([
            'reference' => 'CR-'.strtoupper(bin2hex(random_bytes(3))),
            'request_type' => 'content',
            'site_id' => $site->id,
            'page_url' => 'new-content',
            'cpt_slug' => 'content',
            'status' => $status,
            'requester_name' => 'Jane Doe',
            'requester_email' => 'jane@example.com',
            'content_type' => 'service_explainer',
            'draft_content' => 'The copy.',
        ]);
    }

    private function signOff(ChangeRequest $request): void
    {
        $request->approvers()->create([
            'name' => 'Dr Helen Johal', 'email' => 'h.johal@example.nhs.uk', 'status' => 'approved',
            'responded_at' => now(), 'approved_content_hash' => $request->draftContentHash(),
            'approved_content_snapshot' => $request->draft_content,
        ]);
    }

    public function test_content_with_no_clinician_cannot_be_approved_or_go_live(): void
    {
        $request = $this->content();
        $this->loginAsAdmin();

        foreach (['approved', 'done'] as $status) {
            $this->patch(route('admin.requests.status', $request), ['status' => $status])
                ->assertSessionHas('error');
            $this->assertSame('in_progress', $request->fresh()->status);
        }
    }

    public function test_the_dropdown_says_a_clinical_approver_is_needed(): void
    {
        $request = $this->content();
        $this->loginAsAdmin();

        $this->get(route('admin.requests.show', $request))
            ->assertSee('needs a clinical approver')
            ->assertSee('No clinical approver yet')
            ->assertDontSee('Status can progress freely');
    }

    public function test_signed_off_content_can_be_approved_and_go_live(): void
    {
        $request = $this->content();
        $this->signOff($request);
        $this->loginAsAdmin();

        $this->patch(route('admin.requests.status', $request), ['status' => 'approved'])->assertSessionHas('success');
        $this->patch(route('admin.requests.status', $request), ['status' => 'done'])->assertSessionHas('success');

        $this->assertSame('done', $request->fresh()->status);
    }

    public function test_an_approval_of_an_earlier_version_does_not_count(): void
    {
        $request = $this->content();
        $this->signOff($request);
        $request->updateQuietly(['draft_content' => 'Changed without anyone seeing it.']);

        $this->assertFalse($request->fresh()->canMovePastReferred());
    }

    public function test_an_override_lets_it_through(): void
    {
        $request = $this->content('awaiting_approval');
        $this->loginAsAdmin();

        // Nobody pending, but the copy has no sign-off: the override is offered.
        $this->get(route('admin.requests.show', $request))->assertSee('Override: approve without a clinician');

        $this->post(route('admin.requests.override-approvals', $request))->assertRedirect();

        $request->refresh();
        $this->assertTrue($request->approval_overridden);
        $this->assertSame('approved', $request->status);
    }

    public function test_bulk_status_changes_respect_the_gate(): void
    {
        $blocked = $this->content('scheduled');
        $allowed = $this->content('scheduled');
        $this->signOff($allowed);
        $this->loginAsAdmin();

        $this->post(route('admin.requests.bulk.status'), ['ids' => [$blocked->id, $allowed->id], 'status' => 'done']);

        $this->assertSame('scheduled', $blocked->fresh()->status);
        $this->assertSame('done', $allowed->fresh()->status);
    }

    public function test_an_approval_recorded_by_an_admin_moves_content_to_approved(): void
    {
        $request = $this->content('awaiting_approval');
        $approver = $request->approvers()->create([
            'name' => 'Dr Helen Johal', 'email' => 'h.johal@example.nhs.uk', 'token' => 'tok', 'requested_at' => now(),
        ]);
        $this->loginAsAdmin();

        $this->patch(route('admin.requests.approvers.update', [$request, $approver]), [
            'status' => 'approved',
            'responded_at' => now()->format('Y-m-d\TH:i'),
        ])->assertSessionHas('success');

        $this->assertSame('approved', $request->fresh()->status);
        $this->assertSame($request->draftContentHash(), $approver->fresh()->approved_content_hash);
    }

    public function test_approving_content_with_no_copy_does_not_advance_it(): void
    {
        $request = $this->content('awaiting_approval');
        $request->updateQuietly(['draft_content' => null]);
        $approver = $request->approvers()->create([
            'name' => 'Dr Helen Johal', 'email' => 'h.johal@example.nhs.uk', 'token' => 'tok',
        ]);
        $this->loginAsAdmin();

        $this->patch(route('admin.requests.approvers.update', [$request, $approver]), [
            'status' => 'approved',
            'responded_at' => now()->format('Y-m-d\TH:i'),
        ]);

        $this->assertSame('awaiting_approval', $request->fresh()->status);
    }

    public function test_change_requests_with_no_approvers_still_progress_freely(): void
    {
        $request = $this->content('requested');
        $request->updateQuietly(['request_type' => 'change', 'page_url' => '/a-page']);
        $this->loginAsAdmin();

        $this->patch(route('admin.requests.status', $request), ['status' => 'done'])->assertSessionHas('success');
        $this->assertSame('done', $request->fresh()->status);
    }
}
