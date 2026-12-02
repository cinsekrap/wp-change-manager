<?php

namespace Tests\Feature;

use App\Mail\ApprovalRequested;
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

    private function twoYesOneNo(): ChangeRequest
    {
        $request = $this->sentForApproval();
        $this->respond($request, 'Dr Ama Owusu', 'approved');
        $this->respond($request, 'Dr Ben Hale', 'approved');
        $this->respond($request, 'Dr Cara Byrne', 'rejected', 'The dosage line needs a caveat.');

        return $request->fresh();
    }

    public function test_one_rejection_among_approvals_returns_the_copy_to_the_designer(): void
    {
        $request = $this->twoYesOneNo();

        $this->assertSame('in_progress', $request->status);
        // Two clinicians signed this text, but it is not approved.
        $this->assertTrue($request->hasBoundApproval());
        $this->assertFalse($request->isCopySignedOff());
    }

    public function test_partially_approved_copy_is_not_shown_as_locked(): void
    {
        $request = $this->twoYesOneNo();

        $this->loginAsAdmin();
        $this->get(route('admin.requests.show', $request))
            ->assertOk()
            ->assertDontSee('Approved and locked')
            ->assertDontSee('Unlock for editing')
            ->assertSee('Changes asked for')
            ->assertSee('Dr Cara Byrne asked for changes to this version.')
            ->assertSee('Dr Ama Owusu and Dr Ben Hale have approved it')
            ->assertSee('name="draft_content"', false);
    }

    public function test_fully_approved_copy_is_still_locked(): void
    {
        $request = $this->sentForApproval();
        foreach (array_keys(self::APPROVERS) as $name) {
            $this->respond($request, $name, 'approved');
        }
        $request->refresh();

        $this->assertSame('approved', $request->status);
        $this->assertTrue($request->isCopySignedOff());

        $this->loginAsAdmin();
        $this->get(route('admin.requests.show', $request))
            ->assertSee('Approved and locked')
            ->assertDontSee('Changes asked for');

        // And the server still refuses an edit that does not acknowledge it.
        $this->patch(route('admin.requests.draft', $request), ['draft_content' => 'Sneaky change.'])
            ->assertSessionHasErrors('draft_content');
        $this->assertSame('Version one.', $request->fresh()->draft_content);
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

        foreach (array_keys(self::APPROVERS) as $name) {
            $this->respond($request, $name, 'approved');
        }

        $request->refresh();
        $this->assertSame('approved', $request->status);
        $this->assertTrue($request->isCopySignedOff());
        $this->assertSame(
            ['Version two, with the caveat.'],
            $request->approvers->pluck('approved_content_snapshot')->unique()->values()->all(),
        );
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

        foreach (array_keys(self::APPROVERS) as $name) {
            $this->respond($request, $name, 'approved');
        }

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
}
