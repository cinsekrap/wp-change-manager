<?php

namespace Tests\Feature;

use App\Mail\ApprovalOverridden;
use App\Mail\RequestStatusChanged;
use App\Models\AuditLog;
use App\Models\ChangeRequest;
use App\Models\ChangeRequestApprover;
use App\Models\ChangeRequestNote;
use App\Models\ChangeRequestStatusLog;
use App\Models\ClinicalApprover;
use App\Models\Site;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * What the independent check after the UX overhaul turned up: a clinical
 * audit trail that survives the copy changing, override emails that make no
 * clinical claim, dashboard approval numbers that only go up, and the
 * smaller wording and layout loose ends.
 */
class FinalCheckFixesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function site(): Site
    {
        return Site::firstOrCreate(['domain' => 'hcrg.test'], ['name' => 'HCRG', 'is_active' => true]);
    }

    private function content(array $overrides = []): ChangeRequest
    {
        return ChangeRequest::create(array_merge([
            'reference' => 'CR-'.strtoupper(bin2hex(random_bytes(3))),
            'request_type' => 'content',
            'site_id' => $this->site()->id,
            'page_url' => 'new-content',
            'page_title' => 'Your first podiatry appointment',
            'public_title' => 'Your first podiatry appointment',
            'cpt_slug' => 'content',
            'status' => 'awaiting_approval',
            'requester_name' => 'Jane Doe',
            'requester_email' => 'jane@example.com',
            'content_type' => 'referral_self',
            'draft_content' => 'Version one.',
        ], $overrides));
    }

    private function out(ChangeRequest $request, string $name, string $email): ChangeRequestApprover
    {
        return $request->approvers()->create([
            'name' => $name,
            'email' => $email,
            'token' => ChangeRequestApprover::generateToken(),
            'requested_at' => now()->subDay(),
        ]);
    }

    /** History as it reads, without the audit trail below it. */
    private function history(ChangeRequest $request): string
    {
        $html = $this->get(route('admin.requests.show', $request))->assertSuccessful()->getContent();
        $start = strpos($html, 'data-tab-panel="history"');
        $end = strpos($html, 'Audit Trail', $start) ?: strlen($html);

        return trim(preg_replace('/\s+/', ' ', strip_tags(substr($html, $start, $end - $start))));
    }

    // --- 1. Every decision is kept, every round -----------------------------

    public function test_a_token_decision_is_written_to_the_audit_log_when_it_is_made(): void
    {
        $request = $this->content();
        $helen = $this->out($request, 'Dr Helen Johal — Consultant Podiatrist', 'helen@example.nhs.uk');

        $this->post(route('approval.respond', $helen->token), ['status' => 'approved', 'notes' => 'Fine.'])->assertSuccessful();

        $log = AuditLog::where('action', 'approval_decision')->sole();
        $this->assertSame($request->id, $log->auditable_id);
        $this->assertNull($log->user_id);
        $this->assertSame('Dr Helen Johal — Consultant Podiatrist', $log->new_values['approver_name']);
        $this->assertSame('helen@example.nhs.uk', $log->new_values['approver_email']);
        $this->assertSame('approved', $log->new_values['decision']);
        $this->assertSame('Fine.', $log->new_values['notes']);
        $this->assertSame(hash('sha256', 'Version one.'), $log->new_values['approved_content_hash']);
    }

    public function test_a_decision_recorded_by_an_admin_is_logged_and_says_who_recorded_it(): void
    {
        $admin = $this->loginAsAdmin(['name' => 'Nic Parkes']);
        $request = $this->content();
        $helen = $this->out($request, 'Dr Helen Johal — Consultant Podiatrist', 'helen@example.nhs.uk');

        $this->patch(route('admin.requests.approvers.update', [$request, $helen]), [
            'status' => 'rejected',
            'notes' => 'Needs a caveat.',
            'responded_at' => now()->format('Y-m-d H:i'),
        ])->assertSessionHas('success');

        $log = AuditLog::where('action', 'approval_decision')->sole();
        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame('rejected', $log->new_values['decision']);
        $this->assertSame('Nic Parkes', $log->new_values['recorded_by']);
        $this->assertSame(['approver_status' => 'pending'], $log->old_values);
        $this->assertStringContainsString('recorded by Nic Parkes', $this->history($request));
    }

    public function test_history_keeps_every_round_after_the_copy_changes(): void
    {
        $request = $this->content();
        $helen = $this->out($request, 'Dr Helen Johal — Consultant Podiatrist', 'helen@example.nhs.uk');
        $cara = $this->out($request, 'Dr Cara Byrne — Lead Nurse', 'cara@example.nhs.uk');

        // Round one: Helen asks for changes.
        $this->post(route('approval.respond', $helen->token), ['status' => 'rejected', 'notes' => 'Add a caveat.']);
        $this->assertSame('in_progress', $request->fresh()->status);

        // The revision goes back to both of them; the first to approve decides.
        $this->loginAsAdmin();
        $this->patch(route('admin.requests.draft', $request), ['draft_content' => 'Version two, with a caveat.']);
        $this->post(route('admin.requests.send-approval', $request))->assertSessionHas('success');
        $this->post(route('approval.respond', $helen->fresh()->token), ['status' => 'approved'])->assertSuccessful();
        $this->assertSame('approved', $request->fresh()->status);
        $this->assertNull($cara->fresh()->token, 'Cara is no longer needed');

        $history = $this->history($request);
        $this->assertSame(1, substr_count($history, 'Dr Helen Johal asked for changes'));
        $this->assertSame(1, substr_count($history, 'Add a caveat.'));
        $this->assertStringContainsString('Dr Helen Johal approved this version', $history);
        $this->assertStringNotContainsString('Dr Cara Byrne approved', $history);
        $this->assertStringNotContainsString('Consultant Podiatrist', $history);
        $this->assertStringNotContainsString('Asked for changes:', $history);

        // Live, then edited: the sign-off on the copy that went live is still there.
        $this->patch(route('admin.requests.status', $request->fresh()), ['status' => 'done']);
        $this->patch(route('admin.requests.draft', $request->fresh()), ['draft_content' => 'Version three.', 'void_approval' => '1']);
        $this->assertSame('pending', $helen->fresh()->status);

        $history = $this->history($request->fresh());
        $this->assertStringContainsString('Dr Helen Johal asked for changes', $history);
        $this->assertStringContainsString('Dr Helen Johal approved an earlier version', $history);
        $this->assertStringContainsString('No longer needed: Your first podiatry appointment', $history);
        $this->assertSame(2, $request->fresh()->approvalDecisions()->count());
    }

    public function test_answers_given_before_logging_began_still_show(): void
    {
        $request = $this->content();
        $request->approvers()->create([
            'name' => 'Dr Helen Johal — Consultant Podiatrist',
            'email' => 'helen@example.nhs.uk',
            'status' => 'approved',
            'requested_at' => now()->subDays(2),
            'responded_at' => now()->subDay(),
            'approved_content_hash' => $request->draftContentHash(),
        ]);

        $this->loginAsAdmin();
        $this->assertStringContainsString('Dr Helen Johal approved this version', $this->history($request));
    }

    // --- 2 and 3. Override emails make no clinical claim --------------------

    public function test_the_requester_is_not_told_a_clinician_approved_an_overridden_request(): void
    {
        $this->loginAsAdmin(['name' => 'Nic Parkes']);
        $request = $this->content();
        $this->out($request, 'Dr Helen Johal — Consultant Podiatrist', 'helen@example.nhs.uk');

        $this->post(route('admin.requests.override-approvals', $request));

        Mail::assertSent(RequestStatusChanged::class, function ($mail) {
            $html = $mail->render();

            return $mail->hasTo('jane@example.com')
                && str_contains($html, 'Nic Parkes approved the copy without clinical sign-off')
                && ! str_contains($html, 'clinically approved')
                && ! str_contains($html, 'A clinician has checked');
        });
    }

    public function test_a_clinically_approved_request_still_says_so(): void
    {
        $request = $this->content(['status' => 'approved']);
        $html = (new RequestStatusChanged($request, 'awaiting_approval', 'approved'))->render();

        $this->assertStringContainsString('The copy has been clinically approved', $html);
        $this->assertStringContainsString('A clinician has checked the copy', $html);
    }

    public function test_the_clinician_is_told_about_an_override_in_content_words(): void
    {
        $this->loginAsAdmin(['name' => 'Nic Parkes']);
        $request = $this->content();
        $this->out($request, 'Dr Helen Johal — Consultant Podiatrist', 'helen@example.nhs.uk');

        $this->post(route('admin.requests.override-approvals', $request));

        Mail::assertSent(ApprovalOverridden::class, function ($mail) {
            $html = $mail->render();

            return $mail->hasTo('helen@example.nhs.uk')
                && $mail->subject === 'No longer needed: your review of Your first podiatry appointment'
                && str_contains($html, 'Hi Dr Helen Johal,')
                && str_contains($html, 'Nic Parkes has approved Your first podiatry appointment without your sign-off, so you don&#039;t need to do anything.')
                && str_contains($html, 'contact the content team')
                && ! str_contains($html, '>Page<')
                && ! str_contains($html, 'change request')
                && ! str_contains($html, 'marketing team');
        });
    }

    public function test_a_change_request_override_keeps_its_wording(): void
    {
        $request = $this->content(['request_type' => 'change', 'page_url' => 'https://hcrg.test/clinic', 'status' => 'referred']);
        $approver = $this->out($request, 'Sam Lead', 'sam@example.com');

        $html = (new ApprovalOverridden($request, $approver))->render();

        $this->assertStringContainsString('has progressed this change request', $html);
        $this->assertStringContainsString('>Page<', $html);
        $this->assertStringContainsString('contact the marketing team', $html);
    }

    public function test_both_override_previews_render_in_their_own_lane(): void
    {
        $this->content(['status' => 'approved']);
        $this->loginAsAdmin();

        $this->get(route('admin.settings.mail.preview', 'content-approval-overridden'))
            ->assertSuccessful()
            ->assertSee('without your sign-off')
            ->assertDontSee('change request');

        $this->get(route('admin.settings.mail.preview', 'approval-overridden'))
            ->assertSuccessful()
            ->assertSee('has progressed this change request');
    }

    // --- 4. Dashboard approval numbers ---------------------------------------

    public function test_responses_do_not_drop_when_the_copy_is_revised(): void
    {
        $request = $this->content();
        $helen = $this->out($request, 'Dr Helen Johal — Consultant Podiatrist', 'helen@example.nhs.uk');
        $cara = $this->out($request, 'Dr Cara Byrne — Lead Nurse', 'cara@example.nhs.uk');

        // Round one: Helen asks for changes. Round two: Cara approves the revision.
        $this->post(route('approval.respond', $helen->token), ['status' => 'rejected', 'notes' => 'No.']);
        $this->loginAsAdmin();
        $this->patch(route('admin.requests.draft', $request), ['draft_content' => 'Version two.']);
        $this->post(route('admin.requests.send-approval', $request));
        $this->post(route('approval.respond', $cara->fresh()->token), ['status' => 'approved']);

        $before = $this->get(route('admin.dashboard'))->viewData('approvals');
        $this->assertSame(2, $before['responded']);
        $this->assertSame(1, $before['rejected']);
        $this->assertNotNull($before['avg_response_days']);

        $this->patch(route('admin.requests.draft', $request), ['draft_content' => 'Version three.', 'void_approval' => '1']);

        $after = $this->get(route('admin.dashboard'))->viewData('approvals');
        $this->assertSame(2, $after['responded']);
        $this->assertSame(1, $after['rejected']);
        $this->assertSame($before['avg_response_days'], $after['avg_response_days']);
    }

    public function test_an_admin_moving_the_status_back_is_not_a_clinician_saying_no(): void
    {
        $request = $this->content();
        ChangeRequestStatusLog::create([
            'change_request_id' => $request->id,
            'old_status' => 'awaiting_approval',
            'new_status' => 'in_progress',
        ]);

        $this->loginAsAdmin();
        $approvals = $this->get(route('admin.dashboard'))->viewData('approvals');

        $this->assertSame(0, $approvals['rejected']);
        $this->assertSame(0, $approvals['responded']);
    }

    public function test_one_day_reads_as_one_day(): void
    {
        $request = $this->content();
        $request->approvers()->create([
            'name' => 'Dr Helen Johal',
            'email' => 'helen@example.nhs.uk',
            'status' => 'approved',
            'requested_at' => now()->subDays(2),
            'responded_at' => now()->subDay(),
        ]);

        $this->loginAsAdmin();
        $this->get(route('admin.dashboard'))->assertSee('1 day</dd>', false)->assertDontSee('1 days');
    }

    // --- 5. A withdrawn sign-off that leaves the status alone ----------------

    public function test_a_withdrawn_sign_off_is_noted_even_when_the_status_stays(): void
    {
        $request = $this->content();
        $helen = $this->out($request, 'Dr Helen Johal — Consultant Podiatrist', 'helen@example.nhs.uk');
        $this->out($request, 'Dr Cara Byrne — Lead Nurse', 'cara@example.nhs.uk');
        // Approved but still waiting on Cara: only older requests are in this
        // state, from before the first answer decided.
        $helen->update(['status' => 'approved', 'responded_at' => now(), 'token' => null, 'approved_content_hash' => $request->draftContentHash()]);

        $this->loginAsAdmin();
        $this->patch(route('admin.requests.draft', $request), ['draft_content' => 'Version two.', 'void_approval' => '1']);

        $this->assertSame('awaiting_approval', $request->fresh()->status);
        $note = $request->notes()->where('note', 'like', ChangeRequest::COPY_CHANGED_NOTE.'%')->sole();
        $this->assertSame('Copy changed after sign-off — Dr Helen Johal’s approval no longer applies, so they will be asked again.', $note->note);
        $this->assertFalse($note->isConversation());
    }

    // --- 6. Names without job titles -----------------------------------------

    public function test_the_token_page_greets_the_clinician_by_name_only(): void
    {
        $request = $this->content();
        $helen = $this->out($request, 'Dr Helen Johal — Consultant Podiatrist', 'helen@example.nhs.uk');

        $this->get(route('approval.show', $helen->token))
            ->assertSuccessful()
            ->assertSee('<strong>Dr Helen Johal</strong>, you have been asked', false)
            ->assertDontSee('Consultant Podiatrist</strong>', false);
    }

    public function test_adding_a_clinician_names_them_without_their_job_title(): void
    {
        $this->loginAsAdmin();
        $request = $this->content(['status' => 'in_progress']);
        $clinician = ClinicalApprover::create(['name' => 'Dr Helen Johal', 'email' => 'helen@example.nhs.uk', 'job_title' => 'Consultant Podiatrist', 'is_active' => true]);

        $this->post(route('admin.requests.approvers.add', $request), ['clinical_approver_id' => $clinician->id])
            ->assertSessionHas('success', fn ($message) => str_starts_with($message, 'Dr Helen Johal has been emailed for approval.'));
    }

    // --- 7 and 8. Layout and smaller fixes -------------------------------------

    public function test_the_question_button_and_date_filter_fit_a_phone(): void
    {
        $this->loginAsAdmin();
        $request = $this->content(['requester_name' => 'Professor Bartholomew Featherstonehaugh-Smythe']);

        $this->get(route('admin.requests.show', $request))
            ->assertSee('<span class="min-w-0 truncate">Send as a question to Professor Bartholomew Featherstonehaugh-Smythe</span>', false);

        $this->get(route('admin.dashboard'))
            ->assertSee('class="flex flex-wrap items-end gap-2 max-w-full"', false);
    }

    public function test_clinicians_already_asked_cannot_be_chosen_again(): void
    {
        $this->loginAsAdmin();
        $request = $this->content();
        $helen = ClinicalApprover::create(['name' => 'Dr Helen Johal', 'email' => 'helen@example.nhs.uk', 'job_title' => 'Consultant Podiatrist', 'areas_of_expertise' => 'Diabetic foot care', 'is_active' => true]);
        $cara = ClinicalApprover::create(['name' => 'Dr Cara Byrne', 'email' => 'cara@example.nhs.uk', 'is_active' => true]);
        $this->out($request, $helen->label(), 'HELEN@example.nhs.uk');

        $html = $this->get(route('admin.requests.show', $request))->getContent();

        $this->assertMatchesRegularExpression('/value="'.$helen->id.'"[^>]*disabled[^>]*>Diabetic foot care — Dr Helen Johal \(already asked\)/', $html);
        $this->assertMatchesRegularExpression('/value="'.$cara->id.'"[^>]*>Dr Cara Byrne<\/option>/', $html);
    }

    public function test_the_publish_step_has_no_stray_space(): void
    {
        $this->loginAsAdmin();
        $request = $this->content(['status' => 'approved']);

        $html = $this->get(route('admin.requests.show', $request))->getContent();
        $this->assertStringContainsString('where it went live</a>, then mark it Live.', $html);
    }

    public function test_the_requester_hears_when_clinicians_approve_through_their_links(): void
    {
        $request = $this->content();
        $helen = $this->out($request, 'Dr Helen Johal', 'helen@example.nhs.uk');

        $this->post(route('approval.respond', $helen->token), ['status' => 'approved']);

        $this->assertSame('approved', $request->fresh()->status);
        Mail::assertSent(RequestStatusChanged::class, fn ($mail) => $mail->hasTo('jane@example.com')
            && $mail->newStatus === 'approved'
            && str_contains($mail->render(), 'The copy has been clinically approved'));
    }

    // --- 9. Public wording ---------------------------------------------------

    public function test_public_pages_use_sentence_case_stage_names(): void
    {
        $this->assertSame('Being written', ChangeRequest::publicStatusLabel('in_progress', 'content'));
        $this->assertSame('Sized up', ChangeRequest::publicStatusLabel('scoped', 'content'));
        $this->assertSame('Awaiting clinical approval', ChangeRequest::publicStatusLabel('awaiting_approval', 'content'));
        $this->assertSame('Live', ChangeRequest::publicStatusLabel('done', 'content'));
        // The admin keeps its own.
        $this->assertSame('Being Written', ChangeRequest::statusLabel('in_progress', 'content'));

        $request = $this->content(['status' => 'in_progress', 'public_title' => 'Winter vaccinations for children']);

        $this->get(route('suggestions'))->assertSee('Being written')->assertDontSee('Being Written');
        $this->getJson(route('suggestions.search', ['q' => 'When do winter vaccinations start for children?']))
            ->assertJsonPath('results.0.status', 'Being written');

        ChangeRequestStatusLog::create(['change_request_id' => $request->id, 'old_status' => 'scoped', 'new_status' => 'in_progress']);
        $this->get(\App\Http\Controllers\PublicSite\TrackingController::signedUrl($request))
            ->assertSuccessful()
            ->assertSee('Being written')
            ->assertDontSee('Being Written');
    }

    public function test_where_is_it_has_a_label(): void
    {
        $this->get('/')->assertSee('<label for="briefExistsDetail"', false);
    }
}
