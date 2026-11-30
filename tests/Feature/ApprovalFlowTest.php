<?php

namespace Tests\Feature;

use App\Mail\ApprovalRequested;
use App\Models\AuditLog;
use App\Models\ChangeRequest;
use App\Models\ChangeRequestStatusLog;
use App\Models\ClinicalApprover;
use App\Models\Site;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * One way to ask for approval: adding someone with an email asks them there
 * and then and moves the request on; "Send for approval" only reaches people
 * not yet asked about this version. Nobody is emailed twice for the same copy.
 */
class ApprovalFlowTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function site(array $defaultApprovers = []): Site
    {
        return Site::firstOrCreate(['domain' => 'hcrg.test'], [
            'name' => 'HCRG',
            'is_active' => true,
            'default_approvers' => $defaultApprovers,
        ]);
    }

    private function changeRequest(string $status = 'requested', array $defaultApprovers = []): ChangeRequest
    {
        return ChangeRequest::create([
            'reference' => 'CR-'.strtoupper(bin2hex(random_bytes(3))),
            'request_type' => 'change',
            'site_id' => $this->site($defaultApprovers)->id,
            'page_url' => '/a-page',
            'page_title' => 'A page',
            'cpt_slug' => 'pages',
            'status' => $status,
            'requester_name' => 'Tom Wright',
            'requester_email' => 'tom@example.com',
        ]);
    }

    private function content(string $status = 'in_progress', ?string $copy = 'The copy.'): ChangeRequest
    {
        return ChangeRequest::create([
            'reference' => 'CR-'.strtoupper(bin2hex(random_bytes(3))),
            'request_type' => 'content',
            'site_id' => $this->site([['name' => 'Site Approver', 'email' => 'site@example.com']])->id,
            'page_url' => 'new-content',
            'cpt_slug' => 'content',
            'status' => $status,
            'requester_name' => 'Jane Doe',
            'requester_email' => 'jane@example.com',
            'content_type' => 'service_explainer',
            'draft_content' => $copy,
        ]);
    }

    private function clinician(string $name = 'Dr Helen Johal', string $email = 'h.johal@example.nhs.uk'): ClinicalApprover
    {
        return ClinicalApprover::create(['name' => $name, 'email' => $email, 'is_active' => true]);
    }

    public function test_adding_an_approver_with_an_email_asks_them_and_refers_the_request(): void
    {
        $request = $this->changeRequest('requested');
        $this->loginAsAdmin();

        $this->post(route('admin.requests.approvers.add', $request), [
            'name' => 'Sam Lee', 'email' => 'sam@example.com',
        ])->assertRedirect()->assertSessionHas('success');

        $request->refresh();
        $this->assertSame('referred', $request->status);
        $this->assertNotNull($request->approvers->first()->requested_at);
        Mail::assertSent(ApprovalRequested::class, 1);
        $this->assertDatabaseHas('change_request_status_log', [
            'change_request_id' => $request->id, 'old_status' => 'requested', 'new_status' => 'referred',
        ]);
    }

    public function test_adding_an_approver_without_an_email_marks_it_for_manual_referral(): void
    {
        $request = $this->changeRequest('requested');
        $this->loginAsAdmin();

        $this->post(route('admin.requests.approvers.add', $request), ['name' => 'Sam Lee']);

        $this->assertSame('requires_referral', $request->fresh()->status);
        $this->assertNull($request->fresh()->approvers->first()->requested_at);
        Mail::assertNothingSent();
    }

    public function test_send_for_approval_does_not_email_someone_already_asked(): void
    {
        $request = $this->changeRequest('requested');
        $this->loginAsAdmin();

        $this->post(route('admin.requests.approvers.add', $request), ['name' => 'Sam Lee', 'email' => 'sam@example.com']);
        $request->updateQuietly(['status' => 'requested']);
        $this->post(route('admin.requests.send-approval', $request))->assertSessionHas('error');

        Mail::assertSent(ApprovalRequested::class, 1);
    }

    public function test_send_for_approval_adds_and_asks_the_sites_approvers(): void
    {
        $request = $this->changeRequest('requested', [['name' => 'Site Approver', 'email' => 'site@example.com']]);
        $this->loginAsAdmin();

        $this->get(route('admin.requests.show', $request))
            ->assertSee('Add site approvers and email them');

        $this->post(route('admin.requests.send-approval', $request));

        $request->refresh();
        $this->assertSame('referred', $request->status);
        $this->assertNotNull($request->approvers->first()->requested_at);
        Mail::assertSent(ApprovalRequested::class, 1);

        // Everyone has been asked, so there is nothing left to send.
        $this->get(route('admin.requests.show', $request))
            ->assertDontSee(route('admin.requests.send-approval', $request), false);
    }

    public function test_adding_a_clinician_emails_the_copy_and_moves_content_to_awaiting_approval(): void
    {
        $request = $this->content('in_progress');
        $clinician = $this->clinician();
        $this->loginAsAdmin();

        $this->post(route('admin.requests.approvers.add', $request), ['clinical_approver_id' => $clinician->id]);

        $request->refresh();
        $this->assertSame('awaiting_approval', $request->status);
        $this->assertNotNull($request->approvers->first()->requested_at);
        Mail::assertSent(ApprovalRequested::class, 1);

        // The send button has nobody left to email.
        $this->get(route('admin.requests.show', $request))
            ->assertDontSee(route('admin.requests.send-approval', $request), false);
    }

    public function test_a_clinician_is_not_emailed_before_there_is_copy(): void
    {
        $request = $this->content('in_progress', null);
        $clinician = $this->clinician();
        $this->loginAsAdmin();

        $this->post(route('admin.requests.approvers.add', $request), ['clinical_approver_id' => $clinician->id]);

        $this->assertSame('in_progress', $request->fresh()->status);
        $this->assertNull($request->fresh()->approvers->first()->requested_at);
        Mail::assertNothingSent();
    }

    public function test_a_revision_is_sent_only_to_approvers_not_asked_about_it(): void
    {
        $request = $this->content('awaiting_approval', 'Version one.');
        $waiting = $request->approvers()->create([
            'name' => 'Dr Still Reading', 'email' => 'reading@example.nhs.uk',
            'token' => 'tok-reading', 'requested_at' => now()->subDay(),
        ]);
        $request->approvers()->create([
            'name' => 'Dr Said Yes', 'email' => 'yes@example.nhs.uk', 'status' => 'approved',
            'responded_at' => now(), 'requested_at' => now()->subDay(),
            'approved_content_hash' => $request->draftContentHash(),
        ]);

        // The edit voids the earlier sign-off, so that clinician is to be asked again.
        $request->update(['draft_content' => 'Version two.']);
        $this->assertNull($request->approvers()->where('email', 'yes@example.nhs.uk')->first()->requested_at);
        $this->assertNotNull($waiting->fresh()->requested_at);

        $this->loginAsAdmin();
        $this->get(route('admin.requests.show', $request))
            ->assertSee('Email the copy for approval (1)');

        $this->post(route('admin.requests.send-approval', $request));

        Mail::assertSent(ApprovalRequested::class, 1);
        Mail::assertSent(ApprovalRequested::class, fn ($m) => $m->hasTo('yes@example.nhs.uk'));
        Mail::assertNotSent(ApprovalRequested::class, fn ($m) => $m->hasTo('reading@example.nhs.uk'));
    }

    public function test_content_send_controls_ignore_the_sites_change_approvers(): void
    {
        $request = $this->content('in_progress');
        $this->loginAsAdmin();

        $this->get(route('admin.requests.show', $request))
            ->assertSee('Choose a clinical approver')
            ->assertDontSee('default approvers')
            ->assertDontSee(route('admin.requests.send-approval', $request), false);
    }

    public function test_the_note_and_audit_entry_name_the_clinician_asked(): void
    {
        $request = $this->content('in_progress');
        $clinician = $this->clinician();
        $this->loginAsAdmin();

        $this->post(route('admin.requests.approvers.add', $request), ['clinical_approver_id' => $clinician->id]);

        $note = $request->notes()->where('note', 'like', 'Added approver:%')->first();
        $this->assertStringContainsString('Dr Helen Johal', $note->note);
        $this->assertStringContainsString('h.johal@example.nhs.uk', $note->note);

        $audit = AuditLog::where('action', 'approver_added')->first();
        $this->assertStringContainsString('Dr Helen Johal', $audit->description);
        $this->assertSame('h.johal@example.nhs.uk', $audit->new_values['approver_email']);
    }

    public function test_resending_emails_the_approver_again_and_logs_it(): void
    {
        $request = $this->changeRequest('referred');
        $approver = $request->approvers()->create([
            'name' => 'Sam Lee', 'email' => 'sam@example.com', 'token' => 'tok-sam',
            'requested_at' => now()->subDays(3),
        ]);
        $this->loginAsAdmin();

        $this->post(route('admin.requests.approvers.resend', [$request, $approver]))
            ->assertSessionHas('success');

        Mail::assertSent(ApprovalRequested::class, fn ($m) => $m->hasTo('sam@example.com'));
        $this->assertTrue($approver->fresh()->requested_at->isToday());
        $this->assertTrue($request->notes()->where('note', 'like', 'Approval email resent to Sam Lee%')->exists());
        $this->assertTrue(AuditLog::where('action', 'approval_resent')->exists());
    }

    public function test_resending_is_refused_for_someone_who_has_answered(): void
    {
        $request = $this->changeRequest('referred');
        $approver = $request->approvers()->create([
            'name' => 'Sam Lee', 'email' => 'sam@example.com', 'status' => 'approved', 'responded_at' => now(),
        ]);
        $this->loginAsAdmin();

        $this->post(route('admin.requests.approvers.resend', [$request, $approver]))
            ->assertSessionHas('error');

        Mail::assertNothingSent();
    }

    public function test_resending_is_refused_for_another_requests_approver(): void
    {
        $request = $this->changeRequest('referred');
        $other = $this->changeRequest('referred');
        $approver = $other->approvers()->create(['name' => 'Sam Lee', 'email' => 'sam@example.com', 'token' => 'tok-x']);
        $this->loginAsAdmin();

        $this->post(route('admin.requests.approvers.resend', [$request, $approver]))->assertNotFound();
    }

    public function test_status_log_and_email_go_together_for_a_sent_request(): void
    {
        $request = $this->changeRequest('requires_referral', [['name' => 'Site Approver', 'email' => 'site@example.com']]);
        $this->loginAsAdmin();

        $this->post(route('admin.requests.send-approval', $request));

        $this->assertSame(1, ChangeRequestStatusLog::where('change_request_id', $request->id)
            ->where('new_status', 'referred')->count());
    }
}
