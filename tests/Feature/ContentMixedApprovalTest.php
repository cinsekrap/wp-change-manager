<?php

namespace Tests\Feature;

use App\Mail\ApprovalRequested;
use App\Mail\ContentApprovedByColleague;
use App\Models\ChangeRequest;
use App\Models\ChangeRequestApprover;
use App\Models\Site;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Several clinical approvers, and they do not all agree. One "no" sends the copy
 * back to the designer; the revision then has to reach everyone again —
 * including the clinician who asked for it — and be approvable.
 */
class ContentMixedApprovalTest extends TestCase
{
    private const APPROVERS = [
        'Dr Ama Owusu' => 'a.owusu@example.nhs.uk',
        'Dr Ben Hale' => 'b.hale@example.nhs.uk',
        'Dr Cara Byrne' => 'c.byrne@example.nhs.uk',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function sentForApproval(): ChangeRequest
    {
        $site = Site::create(['name' => 'HCRG Care Group', 'domain' => 'hcrgcaregroup.com', 'is_active' => true]);

        $request = ChangeRequest::create([
            'reference' => 'CR-'.strtoupper(bin2hex(random_bytes(3))),
            'request_type' => 'content',
            'site_id' => $site->id,
            'page_url' => 'new-content',
            'cpt_slug' => 'content',
            'status' => 'awaiting_approval',
            'requester_name' => 'Jane Doe',
            'requester_email' => 'jane@example.com',
            'content_type' => 'service_explainer',
            'draft_content' => 'Version one.',
        ]);

        foreach (self::APPROVERS as $name => $email) {
            $request->approvers()->create([
                'name' => $name,
                'email' => $email,
                'token' => ChangeRequestApprover::generateToken(),
            ]);
        }

        return $request->fresh();
    }

    private function respond(ChangeRequest $request, string $name, string $status, ?string $notes = null): void
    {
        $approver = $request->approvers()->where('name', $name)->first();
        $this->assertNotNull($approver->token, "{$name} has no approval link");

        $this->post(route('approval.respond', $approver->token), array_filter([
            'status' => $status,
            'notes' => $notes,
        ]))->assertOk();
    }

    /**
     * A mixed verdict left by older versions, when every clinician had to
     * approve: two said yes, one asked for changes. The first answer decides
     * now, so this can no longer happen — but requests in this state exist.
     */
    private function twoYesOneNo(): ChangeRequest
    {
        $request = $this->sentForApproval();
        $hash = $request->draftContentHash();

        foreach (['Dr Ama Owusu', 'Dr Ben Hale'] as $name) {
            $request->approvers()->where('name', $name)->update([
                'status' => 'approved', 'responded_at' => now(), 'token' => null,
                'approved_content_hash' => $hash, 'approved_content_snapshot' => 'Version one.',
            ]);
        }
        $request->approvers()->where('name', 'Dr Cara Byrne')->update([
            'status' => 'rejected', 'responded_at' => now(), 'token' => null, 'notes' => 'The dosage line needs a caveat.',
        ]);
        $request->update(['status' => 'in_progress']);

        // Older answers were backfilled into the decision record on upgrade.
        foreach ($request->approvers()->get() as $approver) {
            \App\Services\ApprovalWorkflowService::recordDecision($request, $approver, 'pending');
        }

        return $request->fresh();
    }

    /** Emailed to every approver, as Send for approval does. */
    private function emailedToAll(): ChangeRequest
    {
        $request = $this->sentForApproval();
        $this->loginAsAdmin();
        $this->post(route('admin.requests.send-approval', $request));

        return $request->fresh();
    }

    // --- The first answer decides ---------------------------------------------

    public function test_the_first_approval_decides_and_lets_the_others_go(): void
    {
        $request = $this->emailedToAll();
        $ben = $request->approvers()->where('name', 'Dr Ben Hale')->first();
        $benToken = $ben->token;

        $this->respond($request, 'Dr Ama Owusu', 'approved');
        $request->refresh();

        $this->assertSame('approved', $request->status);
        $this->assertTrue($request->isCopySignedOff());
        $this->assertSame('Dr Ama Owusu', $request->clinicalDecider()->name);

        // The others are told, and their links stop working.
        foreach (['b.hale@example.nhs.uk', 'c.byrne@example.nhs.uk'] as $email) {
            Mail::assertSent(ContentApprovedByColleague::class, fn ($mail) => $mail->hasTo($email)
                && str_contains($mail->render(), 'Dr Ama Owusu has checked and signed off'));
        }
        $this->assertNull($ben->fresh()->token);
        $this->assertSame('pending', $ben->fresh()->status);
    }

    public function test_a_link_answered_by_a_colleague_says_so(): void
    {
        // A page loaded before the colleague answered, then submitted.
        $request = $this->sentForApproval();
        $ben = $request->approvers()->where('name', 'Dr Ben Hale')->first();
        $request->approvers()->where('name', 'Dr Ama Owusu')->update([
            'status' => 'approved', 'responded_at' => now(), 'token' => null,
            'approved_content_hash' => $request->draftContentHash(),
        ]);

        $this->get(route('approval.show', $ben->token))
            ->assertOk()
            ->assertSee('Dr Ama Owusu has already signed off');
        $this->post(route('approval.respond', $ben->token), ['status' => 'rejected', 'notes' => 'Late.'])
            ->assertOk()
            ->assertSee('Only one clinician needs to check it');

        $this->assertSame('pending', $ben->fresh()->status, 'A late answer changes nothing');
    }

    public function test_the_first_request_for_changes_decides(): void
    {
        $request = $this->sentForApproval();
        $this->respond($request, 'Dr Cara Byrne', 'rejected', 'Needs a caveat.');
        $request->refresh();

        $this->assertSame('in_progress', $request->status);
        $this->assertFalse($request->isCopySignedOff());
        $this->assertNull($request->approvers()->where('name', 'Dr Ama Owusu')->value('token'));
    }

    public function test_an_approval_recorded_by_an_admin_decides_too(): void
    {
        $request = $this->sentForApproval();
        $ama = $request->approvers()->where('name', 'Dr Ama Owusu')->first();

        $this->loginAsAdmin();
        $this->patch(route('admin.requests.approvers.update', [$request, $ama]), [
            'status' => 'approved',
            'responded_at' => now()->format('Y-m-d H:i'),
        ])->assertSessionHas('success');

        $this->assertSame('approved', $request->fresh()->status);
        $this->assertNull($request->approvers()->where('name', 'Dr Ben Hale')->value('token'));
    }

    public function test_the_approval_page_says_the_first_answer_decides(): void
    {
        $request = $this->sentForApproval();
        $ama = $request->approvers()->where('name', 'Dr Ama Owusu')->first();

        $this->get(route('approval.show', $ama->token))
            ->assertSee('the first to answer decides')
            ->assertDontSee('All approvers must approve');

        $this->loginAsAdmin();
        $this->post(route('admin.requests.send-approval', $request->fresh()));
        Mail::assertSent(ApprovalRequested::class, fn ($mail) => $mail->hasTo('a.owusu@example.nhs.uk')
            && str_contains($mail->render(), "We've also asked 2 colleagues; only one of you needs to check it"));
    }

    public function test_approved_copy_is_locked(): void
    {
        $request = $this->emailedToAll();
        $this->respond($request, 'Dr Ama Owusu', 'approved');

        $this->loginAsAdmin();
        $this->get(route('admin.requests.show', $request))
            ->assertSee('Approved and locked')
            ->assertSee('Not needed — Dr Ama Owusu approved it');

        // And the server still refuses an edit that does not acknowledge it.
        $this->patch(route('admin.requests.draft', $request), ['draft_content' => 'Sneaky change.'])
            ->assertSessionHasErrors('draft_content');
        $this->assertSame('Version one.', $request->fresh()->draft_content);
    }

    // --- Requests left mixed by older versions ----------------------------------

    public function test_an_old_mixed_verdict_is_not_shown_as_locked(): void
    {
        $request = $this->twoYesOneNo();

        // Two clinicians signed this text, but one asked for changes.
        $this->assertTrue($request->hasBoundApproval());
        $this->assertFalse($request->isCopySignedOff());

        $this->loginAsAdmin();
        $this->get(route('admin.requests.show', $request))
            ->assertOk()
            ->assertDontSee('Approved and locked')
            ->assertSee('Changes asked for')
            ->assertSee('name="draft_content"', false);
    }

    public function test_revising_the_copy_reopens_every_approver(): void
    {
        $request = $this->twoYesOneNo();

        $this->loginAsAdmin();
        // The form sends void_approval whenever part of the copy is signed off.
        $this->patch(route('admin.requests.draft', $request), [
            'draft_content' => 'Version two, with the caveat.',
            'void_approval' => '1',
        ])->assertSessionHas('success', 'Draft saved. Use Email the copy for approval when it is ready to go back to the approvers.');

        foreach ($request->fresh()->approvers as $approver) {
            $this->assertSame('pending', $approver->status, "{$approver->name} was not reopened");
            $this->assertNull($approver->responded_at);
            $this->assertNotNull($approver->token, "{$approver->name} has no way back in");
        }

        // Revising is not sending: nobody is emailed until the designer says so.
        Mail::assertNotSent(ApprovalRequested::class);
    }

    public function test_the_revision_reaches_the_approver_who_asked_for_it_and_can_be_approved(): void
    {
        $request = $this->twoYesOneNo();

        $this->loginAsAdmin();
        $this->patch(route('admin.requests.draft', $request), [
            'draft_content' => 'Version two, with the caveat.',
            'void_approval' => '1',
        ]);
        $this->post(route('admin.requests.send-approval', $request))->assertRedirect();

        foreach (self::APPROVERS as $email) {
            Mail::assertSent(ApprovalRequested::class, fn ($mail) => $mail->hasTo($email));
        }
        $this->assertSame('awaiting_approval', $request->fresh()->status);

        // Whoever answers first decides — here, the clinician who asked for it.
        $this->respond($request, 'Dr Cara Byrne', 'approved');

        $request->refresh();
        $this->assertSame('approved', $request->status);
        $this->assertTrue($request->isCopySignedOff());
        $this->assertSame('Version two, with the caveat.', $request->clinicalDecider()->approved_content_snapshot);
    }

    public function test_a_rejection_before_the_others_respond_does_not_strand_them(): void
    {
        // The "no" arrives first: the others are told they are not needed and
        // their links are withdrawn. A revision has to bring them back.
        $request = $this->sentForApproval();
        $this->respond($request, 'Dr Cara Byrne', 'rejected', 'Needs a caveat.');
        $this->assertNull($request->approvers()->where('name', 'Dr Ama Owusu')->value('token'));

        $this->loginAsAdmin();
        $this->patch(route('admin.requests.draft', $request), ['draft_content' => 'Version two.']);
        $this->post(route('admin.requests.send-approval', $request));

        foreach (self::APPROVERS as $email) {
            Mail::assertSent(ApprovalRequested::class, fn ($mail) => $mail->hasTo($email));
        }

        $this->respond($request, 'Dr Ama Owusu', 'approved');

        $this->assertSame('approved', $request->fresh()->status);
    }

    public function test_saving_unchanged_copy_after_a_rejection_reopens_nobody(): void
    {
        $request = $this->twoYesOneNo();

        $this->loginAsAdmin();
        $this->patch(route('admin.requests.draft', $request), [
            'draft_content' => 'Version one.',
            'void_approval' => '1',
        ])->assertSessionHas('success', 'No changes to save.');

        $request->refresh();
        $this->assertSame('rejected', $request->approvers->firstWhere('name', 'Dr Cara Byrne')->status);
        $this->assertSame(2, $request->approvers->where('status', 'approved')->count());
    }

    // --- Revised copy says why it has come back ------------------------------

    private function revisedMail(string $email): ApprovalRequested
    {
        $sent = Mail::sent(ApprovalRequested::class, fn ($mail) => $mail->hasTo($email));
        $this->assertNotEmpty($sent, "Nothing was sent to {$email}");

        return $sent->last();
    }

    public function test_the_first_ask_does_not_mention_a_revision(): void
    {
        $request = $this->sentForApproval();

        $this->loginAsAdmin();
        $this->post(route('admin.requests.send-approval', $request));

        $mail = $this->revisedMail('a.owusu@example.nhs.uk');
        $this->assertNull($mail->askedAgain);
        $this->assertStringStartsWith('Please review:', $mail->envelope()->subject);
        $this->assertStringNotContainsString('revised', $mail->render());
    }

    public function test_revised_copy_tells_each_clinician_why_they_have_it_again(): void
    {
        $request = $this->twoYesOneNo();

        $this->loginAsAdmin();
        $this->patch(route('admin.requests.draft', $request), [
            'draft_content' => 'Version two, with the caveat.',
            'void_approval' => '1',
        ]);
        $this->post(route('admin.requests.send-approval', $request));

        $cara = $this->revisedMail('c.byrne@example.nhs.uk');
        $this->assertSame(ApprovalRequested::ASKED_FOR_CHANGES, $cara->askedAgain);
        $this->assertStringStartsWith('Revised copy to check:', $cara->envelope()->subject);
        $html = $cara->render();
        $this->assertStringContainsString('Please check the revised copy', $html);
        $this->assertStringContainsString('you asked for changes to the last version', $html);
        $this->assertStringContainsString('The dosage line needs a caveat.', $html);
        $this->assertStringContainsString('Read the revised copy', $html);

        $ama = $this->revisedMail('a.owusu@example.nhs.uk');
        $this->assertSame(ApprovalRequested::APPROVED_EARLIER, $ama->askedAgain);
        $html = $ama->render();
        $this->assertStringContainsString('you approved an earlier version', $html);
        $this->assertStringNotContainsString('What you said', $html);
    }

    public function test_a_clinician_whose_link_was_withdrawn_is_told_this_is_the_revision(): void
    {
        $request = $this->sentForApproval();

        $this->loginAsAdmin();
        $this->post(route('admin.requests.send-approval', $request));
        $this->respond($request, 'Dr Cara Byrne', 'rejected', 'Needs a caveat.');

        $this->patch(route('admin.requests.draft', $request), ['draft_content' => 'Version two.']);
        $this->post(route('admin.requests.send-approval', $request));

        $ama = $this->revisedMail('a.owusu@example.nhs.uk');
        $this->assertSame(ApprovalRequested::HAD_EARLIER, $ama->askedAgain);
        $this->assertStringContainsString('a colleague asked for changes to the version we sent you before', $ama->render());
    }

    public function test_a_reminder_about_the_same_version_is_not_called_a_revision(): void
    {
        $request = $this->sentForApproval();

        $this->loginAsAdmin();
        $this->post(route('admin.requests.send-approval', $request));
        $ama = $request->approvers()->where('name', 'Dr Ama Owusu')->first();
        $this->post(route('admin.requests.approvers.resend', [$request, $ama]));

        $sent = Mail::sent(ApprovalRequested::class, fn ($mail) => $mail->hasTo('a.owusu@example.nhs.uk'));
        $this->assertCount(2, $sent);
        $this->assertNull($sent->last()->askedAgain);
    }

    public function test_the_revised_copy_email_has_a_template_and_a_preview(): void
    {
        $this->assertArrayHasKey('content_approval_requested_again', config('email-templates'));

        $this->sentForApproval();
        $this->loginAsAdmin();

        $this->get(route('admin.settings.mail.preview', 'content-approval-requested-again'))
            ->assertSuccessful()
            ->assertSee('Please check the revised copy')
            ->assertSee('you asked for changes to the last version');
    }

    // --- Requests left in older states --------------------------------------

    private function reviseAndOpen(ChangeRequest $request): string
    {
        $this->loginAsAdmin();
        $this->patch(route('admin.requests.draft', $request), [
            'draft_content' => 'Version two, with the caveat.',
            'void_approval' => '1',
        ])->assertSessionHas('success');

        return $this->get(route('admin.requests.show', $request))->getContent();
    }

    public function test_revising_overridden_copy_clears_the_override_so_it_can_be_sent(): void
    {
        // A request stuck by the old mixed-verdict bug, let through by a super admin.
        $request = $this->twoYesOneNo();
        $request->update(['approval_overridden' => true, 'approval_overridden_at' => now()]);

        $html = $this->reviseAndOpen($request);

        $request->refresh();
        $this->assertFalse($request->approval_overridden, 'The override was for the old copy');
        $this->assertStringContainsString('Email the copy for approval (3)', $html);
        $this->assertTrue($request->notes()->where('note', 'like', 'Approval override cleared%')->exists());
    }

    public function test_an_approval_given_before_there_was_copy_is_reopened_by_a_revision(): void
    {
        // Older versions let a clinician approve before any copy existed, so the
        // approval names no copy, and the request could sit at Approved.
        $request = $this->twoYesOneNo();
        $request->approvers()->where('status', 'approved')->update(['approved_content_hash' => null, 'approved_content_snapshot' => null]);
        $request->update(['status' => 'approved']);

        $html = $this->reviseAndOpen($request);

        $request->refresh();
        $this->assertSame('in_progress', $request->status);
        $this->assertSame(['pending'], $request->approvers->pluck('status')->unique()->values()->all());
        $this->assertStringContainsString('Email the copy for approval (3)', $html);
    }

    public function test_upgrading_lets_the_others_go_where_one_has_already_approved(): void
    {
        // Out for approval under the old rule: Ama has approved, the others
        // still hold links.
        $signedOff = $this->emailedToAll();
        $signedOff->approvers()->where('name', 'Dr Ama Owusu')->update([
            'status' => 'approved', 'token' => null, 'approved_content_hash' => $signedOff->draftContentHash(),
        ]);
        // Nobody has answered this one yet.
        $waiting = $this->emailedToAll();

        $migration = require database_path('migrations/2026_12_05_000001_let_other_clinicians_go_once_one_has_approved.php');
        $migration->up();

        $this->assertSame(0, $signedOff->approvers()->whereNotNull('token')->count());
        $this->assertSame(3, $waiting->approvers()->whereNotNull('token')->count());
    }

    public function test_the_page_says_what_signing_off_means_and_what_it_is_not(): void
    {
        $request = $this->sentForApproval();
        $ama = $request->approvers()->where('name', 'Dr Ama Owusu')->first();

        $this->get(route('approval.show', $ama->token))
            ->assertSee('Clinical sign-off')
            ->assertSee('Your name will be recorded against this exact wording as the clinician who signed it off')
            ->assertSeeInOrder(["We're not asking about style, tone, structure or wording.", 'The copy you are signing off', 'What you are signing off'])
            ->assertSeeInOrder(['>', 'Sign off', '<'], false)
            ->assertDontSee('>Approve<', false);

        $this->post(route('approval.respond', $ama->token), ['status' => 'approved'])
            ->assertSee('Signed off')
            ->assertSee('Your name is recorded against this copy as the clinician who signed it off');
    }

    public function test_change_requests_still_ask_for_approval(): void
    {
        $site = Site::firstOrCreate(['domain' => 'hcrgcaregroup.com'], ['name' => 'HCRG Care Group', 'is_active' => true]);
        $request = ChangeRequest::create([
            'reference' => 'CR-'.strtoupper(bin2hex(random_bytes(3))), 'request_type' => 'change', 'site_id' => $site->id,
            'page_url' => '/a-page', 'page_title' => 'A page', 'cpt_slug' => 'pages', 'status' => 'referred',
            'requester_name' => 'Jane Doe', 'requester_email' => 'jane@example.com',
        ]);
        $approver = $request->approvers()->create(['name' => 'Ann', 'email' => 'ann@example.com', 'token' => ChangeRequestApprover::generateToken()]);

        $this->get(route('approval.show', $approver->token))
            ->assertSee('Approve')
            ->assertDontSee('What you are signing off');
    }
}
