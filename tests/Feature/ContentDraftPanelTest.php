<?php

namespace Tests\Feature;

use App\Models\ChangeRequest;
use App\Models\CptType;
use App\Models\Site;
use App\Support\ReadingAge;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * What the designer sees around the copy while writing and revising it: the
 * brief, who has it and who has signed it, what was asked for, and where it is
 * going.
 */
class ContentDraftPanelTest extends TestCase
{
    private string $simple = 'If you are coming to see us, you do not need to bring much. '
        .'Bring a list of any medicines you take. Bring your glasses if you wear them. '
        .'A friend or family member can come in with you if you would like that.';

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
            'status' => 'awaiting_approval',
            'requester_name' => 'Jane Doe',
            'requester_email' => 'jane@example.com',
            'content_type' => 'referral_self',
            'draft_content' => 'Version one.',
        ], $overrides));
    }

    private function approve(ChangeRequest $request, string $name, string $date): void
    {
        $request->approvers()->create([
            'name' => $name,
            'email' => str($name)->slug().'@example.nhs.uk',
            'status' => 'approved',
            'responded_at' => $date,
            'approved_content_hash' => $request->draftContentHash(),
            'approved_content_snapshot' => $request->draft_content,
        ]);
    }

    private function page(ChangeRequest $request, string $query = '')
    {
        $this->loginAsAdmin();

        return $this->get(route('admin.requests.show', $request).$query)->assertSuccessful();
    }

    // --- Changes asked for -----------------------------------------------------

    public function test_the_clinicians_notes_are_quoted_where_the_copy_is_revised(): void
    {
        $request = $this->content(['status' => 'in_progress']);
        $request->approvers()->create([
            'name' => 'Dr Cara Byrne',
            'email' => 'c@example.nhs.uk',
            'status' => 'rejected',
            'notes' => 'The dosage line needs a caveat.',
            'responded_at' => '2026-11-03 10:00:00',
        ]);

        $this->page($request)
            ->assertSee('Changes asked for')
            ->assertSee('Dr Cara Byrne asked for changes to this version.')
            ->assertSee('The dosage line needs a caveat.')
            ->assertSee('3 Nov 2026');
    }

    // --- Out for sign-off ------------------------------------------------------

    public function test_while_out_with_clinicians_the_strip_says_who_has_it_and_who_signed(): void
    {
        $request = $this->content();
        $this->approve($request, 'Dr Helen Johal', '2026-11-04 09:00:00');
        $pending = $request->approvers()->create(['name' => 'Dr Cara Byrne', 'email' => 'c@example.nhs.uk', 'token' => 'abc']);
        $pending->forceFill(['created_at' => '2026-11-01 12:00:00', 'requested_at' => '2026-11-02 12:00:00'])->save();

        $this->page($request)
            ->assertSee('Out for clinical sign-off')
            ->assertSee('With Dr Cara Byrne since 2 Nov 2026')
            ->assertSee('Dr Helen Johal approved this version on 4 Nov 2026')
            ->assertSee('Their link always shows the copy as it stands', false)
            // Saving asks first, because the clinician approves whatever it says.
            ->assertSee('data-confirm="This withdraws the clinical approval already given to this copy. Dr Cara Byrne will see the new version when they open their link. Continue?"', false);
    }

    public function test_saving_asks_first_while_a_clinician_has_the_copy(): void
    {
        $request = $this->content();
        $request->approvers()->create(['name' => 'Dr Cara Byrne', 'email' => 'c@example.nhs.uk', 'token' => 'abc', 'requested_at' => now()]);

        $this->page($request)
            ->assertSee('data-confirm="Dr Cara Byrne will see the new version when they open their link. Save anyway?"', false);
    }

    public function test_no_strip_when_nobody_is_waiting(): void
    {
        $this->page($this->content(['status' => 'in_progress']))
            ->assertDontSee('Out for clinical sign-off');
    }

    public function test_saving_while_out_says_who_had_the_earlier_version(): void
    {
        $request = $this->content();
        $request->approvers()->create(['name' => 'Dr Cara Byrne', 'email' => 'c@example.nhs.uk', 'token' => 'abc', 'requested_at' => now()]);
        $this->loginAsAdmin();

        $this->patch(route('admin.requests.draft', $request), ['draft_content' => 'Version two.'])
            ->assertSessionHas('success', 'Draft saved. Dr Cara Byrne will see the new version when they open their link.');
    }

    // --- Locked and unlocked ---------------------------------------------------

    public function test_the_lock_names_every_approver_and_date(): void
    {
        $request = $this->content(['status' => 'approved']);
        $this->approve($request, 'Dr Helen Johal', '2026-11-03 09:00:00');
        $this->approve($request, 'Dr Cara Byrne', '2026-11-04 09:00:00');

        $this->page($request)
            ->assertSee('Approved and locked')
            ->assertSee('Clinically approved by Dr Helen Johal (3 Nov 2026) and Dr Cara Byrne (4 Nov 2026).')
            ->assertSee('withdraws those approvals and returns it to you to send for approval');
    }

    public function test_unlocking_names_every_sign_off_that_saving_withdraws(): void
    {
        $request = $this->content(['status' => 'approved']);
        $this->approve($request, 'Dr Helen Johal', '2026-11-03 09:00:00');
        $this->approve($request, 'Dr Cara Byrne', '2026-11-04 09:00:00');

        $this->page($request, '?unlock_draft=1')
            ->assertSee('withdraws the sign-off from Dr Helen Johal (3 Nov 2026) and Dr Cara Byrne (4 Nov 2026)')
            ->assertSee('returns it to you to send for approval')
            ->assertDontSee('Awaiting Clinical Approval. Leave');
    }

    public function test_an_edit_that_withdraws_sign_off_returns_it_to_being_written(): void
    {
        $request = $this->content(['status' => 'approved']);
        $this->approve($request, 'Dr Helen Johal', '2026-11-03 09:00:00');
        $this->loginAsAdmin();

        $this->patch(route('admin.requests.draft', $request), [
            'draft_content' => 'Version two.',
            'void_approval' => '1',
        ]);

        // Nobody has been sent the new version, so nobody is being waited on.
        $this->assertSame('in_progress', $request->fresh()->status);
        Mail::assertNothingSent();
    }

    // --- Where it will go / went live ------------------------------------------

    public function test_before_approval_the_card_lists_sites_without_address_fields(): void
    {
        $this->page($this->content(['status' => 'in_progress']))
            ->assertSee('Where it will go')
            ->assertDontSee('Where it went live')
            ->assertDontSee('name="published[', false)
            ->assertDontSee('Save addresses');
    }

    public function test_from_approval_the_card_takes_addresses(): void
    {
        $this->page($this->content(['status' => 'approved']))
            ->assertSee('Where it went live')
            ->assertSee('name="published[', false)
            ->assertSee('The suggester gets these by email when it goes Live.');
    }

    public function test_content_the_team_started_does_not_mention_a_suggester(): void
    {
        $this->page($this->content(['status' => 'approved', 'requester_name' => null, 'requester_email' => null]))
            ->assertSee('Where it went live')
            ->assertDontSee('suggester')
            ->assertDontSee("requester's list", false);
    }

    public function test_a_site_can_be_planned_before_approval(): void
    {
        $request = $this->content(['status' => 'in_progress']);
        $other = Site::create(['name' => 'Other', 'domain' => 'other.test', 'is_active' => true]);
        $this->loginAsAdmin();

        $this->patch(route('admin.requests.published', $request), ['add_site_id' => $other->id])
            ->assertRedirect(route('admin.requests.show', $request).'#where-it-went-live')
            ->assertSessionHas('success', 'Site added.');

        $this->assertTrue($request->fresh()->additionalSites->contains('id', $other->id));
    }

    // --- Brief alongside the copy, and returning to the right tab --------------

    public function test_the_brief_is_summarised_above_the_draft(): void
    {
        $this->page($this->content([
            'status' => 'in_progress',
            'content_brief' => ['achieve' => 'Fewer calls.', 'know_or_do' => 'What to bring.', 'audience' => ['patients']],
        ]))
            ->assertSee('data-brief-summary', false)
            ->assertSeeInOrder(['data-brief-summary', 'Fewer calls.', 'What to bring.', 'Draft copy'], false);
    }

    public function test_saving_the_public_title_returns_to_the_brief_tab(): void
    {
        $request = $this->content(['status' => 'suggested']);
        $this->loginAsAdmin();

        $this->patch(route('admin.requests.public-title', $request), ['public_title' => 'Your first appointment'])
            ->assertRedirect(route('admin.requests.show', $request).'#publicTitle');
    }

    public function test_the_tabs_are_marked_up_as_tabs(): void
    {
        $this->page($this->content())
            ->assertSee('role="tablist"', false)
            ->assertSee('role="tab" id="tab-work"', false)
            ->assertSee('aria-controls="panel-brief"', false)
            ->assertSee('aria-selected="true"', false);
    }

    // --- Writing aids -----------------------------------------------------------

    private function structured(array $fields): ChangeRequest
    {
        CptType::updateOrCreate(['slug' => 'needs'], [
            'name' => 'Needs',
            'request_mode' => 'normal',
            'content_kinds' => ['appointment_prep'],
            'form_config' => ['content_areas' => [
                ['name' => 'Summary', 'type' => 'textarea', 'word_limit' => 40, 'reading_age' => true],
                ['name' => 'Questions and Answers', 'type' => 'group', 'repeatable' => true, 'reading_age' => true, 'sub_fields' => [
                    ['name' => 'Question', 'type' => 'text'],
                    ['name' => 'Answer', 'type' => 'textarea'],
                ]],
            ]],
        ]);

        return $this->content([
            'status' => 'in_progress',
            'content_type' => 'appointment_prep',
            'draft_fields' => $fields,
            'draft_content' => ChangeRequest::renderDraftFields(
                CptType::where('slug', 'needs')->first()->form_config['content_areas'], $fields
            ),
        ]);
    }

    public function test_a_word_limit_counts_the_words_written(): void
    {
        $words = implode(' ', array_fill(0, 53, 'word'));

        $this->page($this->structured(['Summary' => $words]))
            ->assertSee('<span data-word-count>53</span> / ~40 words', false)
            ->assertDontSee('Aim for about 40 words');
    }

    public function test_grouped_textareas_are_measured_too(): void
    {
        $this->page($this->structured(['Questions and Answers' => [['Question' => 'Q?', 'Answer' => 'A.']]]))
            ->assertSee('data-sub="Answer"', false)
            ->assertSeeInOrder(['data-sub="Answer"', 'data-reading-age-live', 'data-reading-age-live-badge'], false);
    }

    public function test_the_whole_draft_gets_one_reading_age_and_the_save_check(): void
    {
        $request = $this->structured(['Summary' => $this->simple]);

        $html = $this->page($request)->getContent();

        // The text the clinician approves, measured as one piece.
        $this->assertStringContainsString('data-reading-age-badge-for="draftWhole"', $html);
        $this->assertStringContainsString('data-reading-age-warning-for="draftWhole"', $html);
        $this->assertStringContainsString(e($request->draft_content), $html);
        // One gate on the whole, not one per field as well.
        $this->assertSame(1, preg_match_all('/data-reading-age-badge-for="\w+"/', $html));
    }

    public function test_locked_copy_shows_its_reading_age(): void
    {
        $request = $this->content(['status' => 'approved', 'draft_content' => $this->simple]);
        $this->approve($request, 'Dr Helen Johal', '2026-11-03 09:00:00');

        $this->page($request)
            ->assertSee('Approved and locked')
            ->assertSee('Reading age: '.ReadingAge::grade($this->simple));
    }
}
