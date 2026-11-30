<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\DashboardController;
use App\Mail\ApprovalDeclined;
use App\Mail\ApprovalOverridden;
use App\Mail\ApprovalRequested;
use App\Mail\ContentChangesAsked;
use App\Models\ChangeRequest;
use App\Models\ChangeRequestApprover;
use App\Models\ChangeRequestNote;
use App\Models\ChangeRequestStatusLog;
use App\Models\EmailLog;
use App\Models\Site;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Where the content approval flow meets the rest of the app: who counts as
 * having the copy, what other clinicians are told when one asks for changes,
 * what editing out-for-approval or live copy does, and what the dashboard and
 * history make of it all.
 */
class ContentApprovalSeamsTest extends TestCase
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
            'page_title' => 'Your first podiatry appointment',
            'cpt_slug' => 'content',
            'status' => 'awaiting_approval',
            'requester_name' => 'Jane Doe',
            'requester_email' => 'jane@example.com',
            'content_type' => 'referral_self',
            'draft_content' => 'Version one.',
        ], $overrides));
    }

    private function change(array $overrides = []): ChangeRequest
    {
        $site = Site::firstOrCreate(['domain' => 'hcrg.test'], ['name' => 'HCRG', 'is_active' => true]);

        return ChangeRequest::create(array_merge([
            'reference' => 'CR-'.strtoupper(bin2hex(random_bytes(3))),
            'site_id' => $site->id,
            'page_url' => 'https://hcrg.test/clinic-times',
            'page_title' => 'Clinic times',
            'cpt_slug' => 'page',
            'status' => 'referred',
            'requester_name' => 'Jane Doe',
            'requester_email' => 'jane@example.com',
        ], $overrides));
    }

    /** Emailed and holding a live link. */
    private function out(ChangeRequest $request, string $name, string $email, string $askedAt = '2026-11-20 09:00'): ChangeRequestApprover
    {
        return $request->approvers()->create([
            'name' => $name,
            'email' => $email,
            'token' => ChangeRequestApprover::generateToken(),
            'requested_at' => $askedAt,
        ]);
    }

    /** Chosen, but the copy has not been emailed to them. */
    private function chosen(ChangeRequest $request, string $name, string $email): ChangeRequestApprover
    {
        return $request->approvers()->create([
            'name' => $name,
            'email' => $email,
            'token' => ChangeRequestApprover::generateToken(),
        ]);
    }

    private function signOff(ChangeRequest $request, string $name, string $email): ChangeRequestApprover
    {
        return $request->approvers()->create([
            'name' => $name,
            'email' => $email,
            'status' => 'approved',
            'responded_at' => '2026-11-21 10:00',
            'requested_at' => '2026-11-20 09:00',
            'approved_content_hash' => $request->draftContentHash(),
            'approved_content_snapshot' => $request->draft_content,
        ]);
    }

    private function page(ChangeRequest $request, string $query = '')
    {
        return $this->get(route('admin.requests.show', $request).$query)->assertSuccessful();
    }

    // --- One rule for "out for decision" ---------------------------------------

    public function test_out_for_decision_needs_an_email_sent_and_a_live_link(): void
    {
        $request = $this->content();

        $this->assertTrue($this->out($request, 'Out', 'out@example.nhs.uk')->isOutForDecision());
        $this->assertFalse($this->chosen($request, 'Chosen', 'chosen@example.nhs.uk')->isOutForDecision());

        $withdrawn = $this->out($request, 'Withdrawn', 'w@example.nhs.uk');
        $withdrawn->update(['token' => null]);
        $this->assertFalse($withdrawn->isOutForDecision());

        $answered = $this->out($request, 'Answered', 'a@example.nhs.uk');
        $answered->update(['status' => 'approved']);
        $this->assertFalse($answered->isOutForDecision());

        $this->assertSame(['Out'], ChangeRequestApprover::outForDecision()->pluck('name')->all());
    }

    public function test_a_clinical_approver_is_addressed_without_their_job_title(): void
    {
        $approver = new ChangeRequestApprover(['name' => 'Dr Helen Johal — Consultant Podiatrist']);
        $this->assertSame('Dr Helen Johal', $approver->displayName());

        $plain = new ChangeRequestApprover(['name' => 'Pauline Bigwood']);
        $this->assertSame('Pauline Bigwood', $plain->displayName());
    }

    // --- 1. Other clinicians are told about changes, not a decline -------------

    public function test_other_clinicians_are_told_a_colleague_asked_for_changes(): void
    {
        $request = $this->content();
        $helen = $this->out($request, 'Dr Helen Johal — Consultant Podiatrist', 'helen@example.nhs.uk');
        $cara = $this->out($request, 'Dr Cara Byrne — Lead Nurse', 'cara@example.nhs.uk');
        $never = $this->chosen($request, 'Dr Sam Patel — GP', 'sam@example.nhs.uk');

        $this->post(route('approval.respond', $helen->token), [
            'status' => 'rejected',
            'notes' => 'The dosage line needs a caveat.',
        ])->assertSuccessful();

        Mail::assertSent(ContentChangesAsked::class, function (ContentChangesAsked $mail) {
            $html = $mail->render();

            return $mail->hasTo('cara@example.nhs.uk')
                && str_contains($html, 'Hi Dr Cara Byrne,')
                && str_contains($html, 'Dr Helen Johal has asked for changes to Your first podiatry appointment.')
                && str_contains($html, 'we&#039;ll send you the revised copy')
                && ! str_contains($html, 'declined');
        });
        // Never sent the copy, so nothing to be told about.
        Mail::assertNotSent(ContentChangesAsked::class, fn ($mail) => $mail->hasTo('sam@example.nhs.uk'));
        Mail::assertNotSent(ApprovalDeclined::class);

        // Every remaining link is withdrawn until the revision goes out.
        $this->assertNull($cara->fresh()->token);
        $this->assertNull($never->fresh()->token);

        $this->assertDatabaseHas('email_logs', ['mailable_class' => 'ContentChangesAsked', 'recipient_email' => 'cara@example.nhs.uk']);

        // Her row no longer reads as if she is still being asked.
        $this->loginAsAdmin();
        $this->page($request)->assertSee('Link withdrawn — they get the revised copy when you send it');
    }

    public function test_change_requests_still_tell_other_approvers_it_was_declined(): void
    {
        $request = $this->change();
        $ann = $this->out($request, 'Ann', 'ann@example.com');
        $this->out($request, 'Bob', 'bob@example.com');

        $this->post(route('approval.respond', $ann->token), ['status' => 'rejected', 'notes' => 'No.'])->assertSuccessful();

        Mail::assertSent(ApprovalDeclined::class, fn ($mail) => $mail->hasTo('bob@example.com'));
        Mail::assertNotSent(ContentChangesAsked::class);
    }

    public function test_the_new_email_has_a_template_and_a_preview(): void
    {
        $this->assertArrayHasKey('content_changes_asked', config('email-templates'));

        $this->content();
        $this->loginAsAdmin();

        $this->get(route('admin.settings.mail.preview', 'content-changes-asked'))
            ->assertSuccessful()
            ->assertSee('Hi Dr Helen Johal,', false)
            ->assertSee('Dr Cara Byrne has asked for changes to');
    }

    // --- 2. Chosen but not emailed is not "with the clinician" -----------------

    public function test_the_strip_lists_only_who_has_the_copy(): void
    {
        $request = $this->content();
        $this->out($request, 'Dr Helen Johal — Consultant Podiatrist', 'helen@example.nhs.uk', '2026-11-20 09:00');
        $this->chosen($request, 'Dr Cara Byrne — Lead Nurse', 'cara@example.nhs.uk');
        $this->loginAsAdmin();

        $this->page($request)
            ->assertSee('Out for clinical sign-off')
            ->assertSee('With Dr Helen Johal since 20 Nov 2026')
            ->assertSee('Dr Cara Byrne: not sent yet')
            ->assertDontSee('With Dr Cara Byrne');
    }

    public function test_no_strip_when_the_approver_has_not_been_emailed(): void
    {
        $request = $this->content(['status' => 'in_progress']);
        $this->chosen($request, 'Dr Cara Byrne — Lead Nurse', 'cara@example.nhs.uk');
        $this->loginAsAdmin();

        $this->page($request)->assertDontSee('Out for clinical sign-off');
    }

    public function test_next_asks_for_the_email_when_an_approver_is_chosen_but_not_sent(): void
    {
        $request = $this->content(['status' => 'in_progress']);
        $this->chosen($request, 'Dr Cara Byrne — Lead Nurse', 'cara@example.nhs.uk');
        $this->loginAsAdmin();

        $this->page($request)
            ->assertSee('Email the copy to Dr Cara Byrne with <strong class="font-semibold">Email the copy for approval</strong>', false)
            ->assertDontSee('Waiting on Dr Cara Byrne')
            ->assertDontSee('Choose a clinical approver in the sidebar');
    }

    public function test_next_waits_on_who_has_it_and_asks_to_email_the_rest(): void
    {
        $request = $this->content();
        $this->out($request, 'Dr Helen Johal — Consultant Podiatrist', 'helen@example.nhs.uk');
        $this->chosen($request, 'Dr Cara Byrne — Lead Nurse', 'cara@example.nhs.uk');
        $this->loginAsAdmin();

        $this->page($request)
            ->assertSee('Waiting on Dr Helen Johal.', false)
            ->assertSee('Email the copy to Dr Cara Byrne', false);
    }

    public function test_with_approvers_and_with_clinicians_count_only_who_was_emailed(): void
    {
        $out = $this->content();
        $this->out($out, 'Dr Helen Johal', 'helen@example.nhs.uk');
        $notSent = $this->content();
        $this->chosen($notSent, 'Dr Cara Byrne', 'cara@example.nhs.uk');

        $this->assertSame([$out->id], ChangeRequest::waitingOnApprover()->pluck('id')->all());

        $this->loginAsAdmin();
        $this->get(route('admin.requests.index', ['approvers' => 'waiting', 'scope' => 'all']))
            ->assertSee($out->reference)
            ->assertDontSee($notSent->reference);

        $this->get(route('admin.dashboard'))
            ->assertViewHas('pipeline', fn ($pipeline) => $pipeline['with_clinicians'] === 1);
    }

    public function test_an_overridden_request_is_not_waiting_on_anyone(): void
    {
        $request = $this->content(['status' => 'approved', 'approval_overridden' => true, 'approval_overridden_at' => now()]);
        $this->out($request, 'Dr Helen Johal', 'helen@example.nhs.uk');

        $this->assertSame(0, ChangeRequest::waitingOnApprover()->count());
    }

    public function test_the_approver_queue_lists_only_what_they_were_sent(): void
    {
        $sent = $this->content(['page_title' => 'Foot care after surgery']);
        $here = $this->out($sent, 'Dr Helen Johal', 'helen@example.nhs.uk');
        $alsoSent = $this->content(['page_title' => 'Diabetic foot checks']);
        $this->out($alsoSent, 'Dr Helen Johal', 'helen@example.nhs.uk');
        $notSent = $this->content(['page_title' => 'Choosing shoes']);
        $this->chosen($notSent, 'Dr Helen Johal', 'helen@example.nhs.uk');

        $this->get(route('approval.show', $here->token))
            ->assertSuccessful()
            ->assertSee('Diabetic foot checks')
            ->assertDontSee('Choosing shoes');
    }

    // --- 3. Editing copy that is out -------------------------------------------

    public function test_saving_names_only_who_has_a_link_and_says_they_see_the_new_version(): void
    {
        $request = $this->content();
        $this->out($request, 'Dr Helen Johal — Consultant Podiatrist', 'helen@example.nhs.uk');
        $this->out($request, 'Dr Cara Byrne — Lead Nurse', 'cara@example.nhs.uk');
        $this->chosen($request, 'Dr Sam Patel — GP', 'sam@example.nhs.uk');
        $this->loginAsAdmin();

        $this->patch(route('admin.requests.draft', $request), ['draft_content' => 'Version two.'])
            ->assertSessionHas('success', 'Draft saved. Dr Helen Johal and Dr Cara Byrne will see the new version when they open their link.');

        $this->page($request->fresh())
            ->assertSee('data-confirm="Dr Helen Johal and Dr Cara Byrne will see the new version when they open their link. Save anyway?"', false)
            ->assertDontSee('need to be asked again');
    }

    public function test_saving_with_nobody_emailed_names_nobody(): void
    {
        $request = $this->content(['status' => 'in_progress']);
        $this->chosen($request, 'Dr Sam Patel — GP', 'sam@example.nhs.uk');
        $this->loginAsAdmin();

        $this->patch(route('admin.requests.draft', $request), ['draft_content' => 'Version two.'])
            ->assertSessionHas('success', 'Draft saved.');
    }

    // --- 4. A voiding edit is logged, and live content says what happens -------

    public function test_editing_approved_copy_logs_the_move_back_to_being_written(): void
    {
        $request = $this->content(['status' => 'approved']);
        $this->signOff($request, 'Dr Helen Johal — Consultant Podiatrist', 'helen@example.nhs.uk');
        $user = $this->loginAsAdmin(['name' => 'Priya Designer']);

        $this->patch(route('admin.requests.draft', $request), ['draft_content' => 'Version two.', 'void_approval' => '1'])
            ->assertSessionHas('success', fn ($message) => str_contains($message, 'It is back to Being Written and needs clinical sign-off again.'));

        $request->refresh();
        $this->assertSame('in_progress', $request->status);
        $this->assertDatabaseHas('change_request_status_log', [
            'change_request_id' => $request->id,
            'user_id' => $user->id,
            'old_status' => 'approved',
            'new_status' => 'in_progress',
        ]);

        $note = $request->notes()->latest('id')->first();
        $this->assertStringStartsWith(ChangeRequest::COPY_CHANGED_NOTE, $note->note);
        $this->assertStringContainsString('moved from Approved back to Being Written', $note->note);
        $this->assertSame($user->id, $note->user_id);
        // Something the app did, not a note someone wrote.
        $this->assertFalse($note->isConversation());

        $this->page($request)->assertSee('changed status', false);
    }

    public function test_live_content_says_editing_takes_it_back_before_it_happens(): void
    {
        $request = $this->content(['status' => 'done']);
        $this->signOff($request, 'Dr Helen Johal — Consultant Podiatrist', 'helen@example.nhs.uk');
        $this->loginAsAdmin();

        $message = 'This content is live. Changing the copy takes it back to Being Written, and it needs clinical sign-off again before you mark it Live.';

        $this->page($request)->assertSee($message);
        $this->page($request, '?unlock_draft=1')
            ->assertSee($message)
            ->assertSee('data-confirm="'.$message.' Continue?"', false);

        $this->patch(route('admin.requests.draft', $request), ['draft_content' => 'Version two.', 'void_approval' => '1']);

        $this->assertSame('in_progress', $request->fresh()->status);
        $this->assertDatabaseHas('change_request_status_log', [
            'change_request_id' => $request->id, 'old_status' => 'done', 'new_status' => 'in_progress',
        ]);
    }

    // --- 5. After an override --------------------------------------------------

    public function test_an_override_is_named_on_the_stage_and_in_the_sidebar(): void
    {
        $admin = $this->loginAsAdmin(['name' => 'Nic Parkes']);
        $request = $this->content(['status' => 'awaiting_approval']);

        $this->post(route('admin.requests.override-approvals', $request));

        $request->refresh();
        $this->assertSame('approved', $request->status);
        $this->assertSame($admin->id, $request->approval_overridden_by);

        $this->page($request)
            ->assertSee('Approved without a clinician by Nic Parkes on '.now()->format('j M Y').'. Publish, record', false)
            ->assertSee('data-override-note', false)
            ->assertDontSee('a clinician has to sign off the copy')
            ->assertDontSee("This can't be approved or go live until a clinician signs off the copy", false);
    }

    public function test_an_override_only_notifies_approvers_who_had_the_copy(): void
    {
        $this->loginAsAdmin();
        $request = $this->content();
        $this->out($request, 'Dr Helen Johal', 'helen@example.nhs.uk');
        $this->chosen($request, 'Dr Cara Byrne', 'cara@example.nhs.uk');

        $this->post(route('admin.requests.override-approvals', $request))
            ->assertSessionHas('success', 'Approval gate overridden. 1 pending approver notified.');

        Mail::assertSent(ApprovalOverridden::class, fn ($mail) => $mail->hasTo('helen@example.nhs.uk'));
        Mail::assertNotSent(ApprovalOverridden::class, fn ($mail) => $mail->hasTo('cara@example.nhs.uk'));
    }

    // --- 6. Last round's feedback survives the revision -------------------------

    public function test_last_rounds_feedback_stays_until_the_copy_is_sent_again(): void
    {
        $request = $this->content();
        $helen = $this->out($request, 'Dr Helen Johal — Consultant Podiatrist', 'helen@example.nhs.uk');
        $this->out($request, 'Dr Cara Byrne — Lead Nurse', 'cara@example.nhs.uk');

        $this->travelTo(now()->setDate(2026, 11, 24)->setTime(10, 0));
        $this->post(route('approval.respond', $helen->token), [
            'status' => 'rejected',
            'notes' => 'The dosage line needs a caveat.',
        ])->assertSuccessful();
        $this->travelBack();

        $this->loginAsAdmin();
        $this->patch(route('admin.requests.draft', $request), ['draft_content' => 'Version two, with the caveat.']);

        // The revision reset her row for the next round...
        $this->assertSame('pending', $helen->fresh()->status);

        // ...but what she asked for is still in front of the designer.
        $this->page($request->fresh())
            ->assertSee('Feedback from the last round')
            ->assertSee('The dosage line needs a caveat.')
            ->assertSee('24 Nov 2026')
            ->assertSee('Last round:');

        $this->post(route('admin.requests.send-approval', $request))->assertSessionHas('success');
        Mail::assertSent(ApprovalRequested::class, fn ($mail) => $mail->hasTo('helen@example.nhs.uk'));

        $this->page($request->fresh())->assertDontSee('Feedback from the last round');
    }

    public function test_the_dashboard_keeps_counting_changes_asked_for_after_the_revision(): void
    {
        $request = $this->content();
        $helen = $this->out($request, 'Dr Helen Johal', 'helen@example.nhs.uk');

        $this->post(route('approval.respond', $helen->token), ['status' => 'rejected', 'notes' => 'Caveat please.']);

        $declined = $this->change();
        $ann = $this->out($declined, 'Ann', 'ann@example.com');
        $this->post(route('approval.respond', $ann->token), ['status' => 'rejected', 'notes' => 'No.']);

        $this->loginAsAdmin();
        $this->patch(route('admin.requests.draft', $request), ['draft_content' => 'Version two.']);
        $this->assertSame(0, ChangeRequestApprover::where('status', 'rejected')->where('change_request_id', $request->id)->count());

        $this->get(route('admin.dashboard'))
            ->assertViewHas('approvals', fn ($approvals) => $approvals['rejected'] === 2)
            ->assertSee('Rejected or changes asked');
    }

    // --- 7. Wording -------------------------------------------------------------

    public function test_the_history_records_who_asked_for_changes_and_what(): void
    {
        $request = $this->content();
        $helen = $this->out($request, 'Dr Helen Johal — Consultant Podiatrist', 'helen@example.nhs.uk');

        $this->post(route('approval.respond', $helen->token), ['status' => 'rejected', 'notes' => 'Caveat please.']);

        // One durable record of the decision, read by History; no second note.
        $decision = $request->fresh()->approvalDecisions()->sole();
        $this->assertSame('rejected', $decision->status);
        $this->assertSame('Caveat please.', $decision->notes);
        $this->assertSame(0, $request->notes()->where('note', 'like', 'Asked for changes:%')->count());

        // Notes written in the older wordings are still recognised.
        $note = new ChangeRequestNote(['note' => 'Asked for changes: Dr Helen Johal — Caveat please.']);
        $note->user_id = 1;
        $this->assertFalse($note->isConversation());

        // Written before the wording changed, and still recognised.
        $old = new ChangeRequestNote(['note' => 'Clinical approval not given by Dr Helen Johal: no.']);
        $old->user_id = 1;
        $this->assertFalse($old->isConversation());
    }

    public function test_approval_emails_greet_the_clinician_by_name_only(): void
    {
        $request = $this->content(['status' => 'in_progress']);
        $this->chosen($request, 'Dr Helen Johal — Consultant Podiatrist', 'helen@example.nhs.uk');
        $this->loginAsAdmin();

        $this->post(route('admin.requests.send-approval', $request));

        Mail::assertSent(ApprovalRequested::class, fn ($mail) => str_contains($mail->render(), 'Hi Dr Helen Johal,'));
    }

    // --- 8. History shows the version, and links to the email ------------------

    public function test_history_says_which_version_was_approved(): void
    {
        $request = $this->content();
        $this->signOff($request, 'Dr Helen Johal', 'helen@example.nhs.uk');
        $earlier = $request->approvers()->create([
            'name' => 'Dr Cara Byrne', 'email' => 'cara@example.nhs.uk', 'status' => 'approved',
            'responded_at' => '2026-11-19 10:00', 'approved_content_hash' => hash('sha256', 'Version zero.'),
        ]);
        $this->loginAsAdmin();

        $this->page($request)
            ->assertSeeInOrder(['Dr Cara Byrne', 'approved an earlier version'])
            ->assertSeeInOrder(['Dr Helen Johal', 'approved this version'])
            ->assertDontSee('approved this request');
    }

    public function test_email_rows_link_to_the_log_for_super_admins_only(): void
    {
        $request = $this->content(['status' => 'in_progress']);
        $this->chosen($request, 'Dr Helen Johal', 'helen@example.nhs.uk');
        $this->loginAsAdmin();
        $this->post(route('admin.requests.send-approval', $request));

        $log = EmailLog::where('change_request_id', $request->id)->firstOrFail();
        $link = route('admin.settings.email-log.show', $log);

        $this->page($request)->assertSee($link, false);

        $this->loginAsAdmin(['role' => User::ROLE_EDITOR]);
        $this->page($request)->assertDontSee($link, false);
    }

    // --- 9. Dashboard -----------------------------------------------------------

    public function test_unassigned_counts_every_open_unowned_request(): void
    {
        $this->content(['status' => 'on_hold']);
        $this->change(['status' => 'requested']);
        $this->loginAsAdmin();

        $this->get(route('admin.dashboard'))
            ->assertViewHas('attention', fn ($groups) => collect($groups)->firstWhere('label', 'Unassigned')['count'] === 2)
            ->assertDontSee('New and unassigned');
    }
}
