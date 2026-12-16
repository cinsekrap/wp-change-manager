<?php

namespace Tests\Feature;

use App\Http\Controllers\PublicSite\TrackingController;
use App\Mail\IssueReceived;
use App\Mail\RequestStatusChanged;
use App\Mail\RequestSubmitted;
use App\Models\ChangeRequest;
use App\Models\CheckQuestion;
use App\Models\Site;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Bug reports and ideas for the websites: their own questions, no approval,
 * no SLA, and statuses of their own, each closing one explained to the
 * requester.
 */
class BugsAndIdeasTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function site(): Site
    {
        return Site::firstOrCreate(['domain' => 'surreychildandfamily.example'], [
            'name' => 'Surrey Child and Family',
            'is_active' => true,
            // Would be asked to approve a change request; never a bug or idea.
            'default_approvers' => [['name' => 'Jo Alexander', 'email' => 'jo@example.com']],
        ]);
    }

    private function bugPayload(array $overrides = [], array $issue = []): array
    {
        return array_merge([
            'site_id' => $this->site()->id,
            'page_url' => 'https://surreychildandfamily.example/referrals',
            'cpt_slug' => 'issue',
            'request_type' => 'bug',
            'issue' => array_merge([
                'summary' => 'The referral form goes blank',
                'what_happened' => 'I pressed Submit and the page went blank.',
                'expected' => 'A page saying the referral was sent.',
                'frequency' => 'every_time',
                'affects' => 'everyone',
                'device' => 'phone',
                'browser' => 'Safari on iOS',
                'error_message' => '',
            ], $issue),
            'brief_files' => [],
            'requester_name' => 'Sam Carer',
            'requester_email' => 'sam@example.com',
            'priority' => 'normal',
            'check_answers' => [],
            'items' => [],
        ], $overrides);
    }

    private function ideaPayload(array $issue = []): array
    {
        return $this->bugPayload([
            'request_type' => 'idea',
            'page_url' => ChangeRequest::WHOLE_SITE,
            'issue' => array_merge([
                'summary' => 'Opening times on service pages',
                'problem' => "Families can't find clinic times on their phone.",
                'audience' => ['public'],
                'workaround' => 'They ring the switchboard.',
                'example_url' => 'https://example.org/clinics',
            ], $issue),
        ]);
    }

    private function issue(string $type = 'bug', string $status = 'requested', array $attributes = []): ChangeRequest
    {
        return ChangeRequest::create(array_merge([
            'reference' => 'WCR-'.strtoupper(bin2hex(random_bytes(3))),
            'request_type' => $type,
            'site_id' => $this->site()->id,
            'page_url' => ChangeRequest::WHOLE_SITE,
            'cpt_slug' => 'issue',
            'status' => $status,
            'requester_name' => 'Sam Carer',
            'requester_email' => 'sam@example.com',
            'issue_details' => $type === 'bug'
                ? ['summary' => 'The referral form goes blank', 'what_happened' => 'It went blank.', 'expected' => 'A thank-you page.', 'frequency' => 'sometimes', 'affects' => 'some_people']
                : ['summary' => 'Opening times on service pages', 'problem' => 'Hard to find.', 'audience' => ['public', 'staff']],
        ], $attributes));
    }

    // --- Sending one ---------------------------------------------------------

    public function test_a_bug_report_is_stored_with_its_answers_and_no_approvers(): void
    {
        $this->postJson('/submit', $this->bugPayload())->assertSuccessful();

        $bug = ChangeRequest::where('request_type', 'bug')->firstOrFail();
        $this->assertSame('requested', $bug->status);
        $this->assertSame('The referral form goes blank', $bug->subjectDescription());
        $this->assertSame('every_time', $bug->issueDetail('frequency'));
        $this->assertNull($bug->issueDetail('error_message'), 'Empty answers are not stored');
        $this->assertSame('https://surreychildandfamily.example/referrals', $bug->issuePageUrl());
        // The site's approvers would have been asked about a change request.
        $this->assertCount(0, $bug->approvers);
        $this->assertCount(0, $bug->items);

        Mail::assertSent(IssueReceived::class, fn ($mail) => $mail->hasTo('sam@example.com')
            && str_contains($mail->render(), 'We have your fault report'));
        Mail::assertNotSent(RequestSubmitted::class);
    }

    public function test_an_idea_can_be_for_the_whole_site(): void
    {
        $this->postJson('/submit', $this->ideaPayload())->assertSuccessful();

        $idea = ChangeRequest::where('request_type', 'idea')->firstOrFail();
        $this->assertNull($idea->issuePageUrl());
        $this->assertSame(['public'], $idea->issueDetail('audience'));
        $this->assertNull($idea->issueDetail('frequency'), 'Bug answers are not kept on an idea');
        Mail::assertSent(IssueReceived::class, fn ($mail) => str_contains($mail->render(), 'We have your idea')
            && str_contains($mail->render(), 'Across the whole site'));
    }

    public function test_the_required_answers_are_required(): void
    {
        $this->postJson('/submit', $this->bugPayload([], ['what_happened' => '', 'frequency' => 'often']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['issue.what_happened', 'issue.frequency']);

        $this->postJson('/submit', $this->ideaPayload(['audience' => []]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['issue.audience']);
    }

    public function test_the_page_must_be_on_the_chosen_site(): void
    {
        $this->postJson('/submit', $this->bugPayload(['page_url' => 'https://elsewhere.example/page']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['page_url']);
    }

    public function test_only_bug_and_idea_questions_are_asked(): void
    {
        $changeQuestion = CheckQuestion::create(['question_text' => 'Is the wording approved?', 'options' => [['label' => 'Yes', 'pass' => true]], 'is_active' => true, 'is_required' => true, 'applies_to' => 'both']);
        $issueQuestion = CheckQuestion::create(['question_text' => 'Tried another browser?', 'options' => [['label' => 'Yes', 'pass' => true], ['label' => 'No', 'pass' => false]], 'is_active' => true, 'is_required' => true, 'applies_to' => 'issue']);

        // "Both" means change and content: it isn't asked here, so isn't required.
        $this->postJson('/submit', $this->bugPayload())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['check_answers']);

        $this->postJson('/submit', $this->bugPayload(['check_answers' => [
            ['question_id' => $issueQuestion->id, 'question_text' => 'Tried another browser?', 'answer' => 'No'],
            ['question_id' => $changeQuestion->id, 'question_text' => 'Is the wording approved?', 'answer' => 'Yes'],
        ]]))->assertSuccessful();

        $answers = ChangeRequest::where('request_type', 'bug')->first()->check_answers;
        $this->assertCount(1, $answers, 'An answer to a question not asked on bugs is dropped');
        $this->assertSame($issueQuestion->id, $answers[0]['question_id']);
        // A "No" still doesn't send it for approval.
        $this->assertSame('requested', ChangeRequest::where('request_type', 'bug')->first()->status);
    }

    public function test_admins_can_put_a_question_in_the_bugs_and_ideas_category(): void
    {
        $this->loginAsAdmin();

        $this->post(route('admin.questions.store'), [
            'question_text' => 'Have you cleared your cache?',
            'options' => [['label' => 'Yes', 'pass' => '1'], ['label' => 'No']],
            'is_active' => '1',
            'applies_to' => 'issue',
        ])->assertRedirect();

        $question = CheckQuestion::where('question_text', 'Have you cleared your cache?')->firstOrFail();
        $this->assertSame('Bugs and ideas', $question->appliesToLabel());
        $this->assertTrue($question->appliesToLane('bug'));
        $this->assertTrue($question->appliesToLane('idea'));
        $this->assertFalse($question->appliesToLane('change'));
    }

    // --- Statuses ------------------------------------------------------------

    public function test_bugs_and_ideas_have_their_own_statuses(): void
    {
        $bug = $this->issue('bug')->statusOptions();
        foreach (['requested', 'investigating', 'confirmed', 'in_development', 'scheduled', 'on_hold', 'done', 'cant_reproduce', 'working_as_intended', 'duplicate', 'cancelled'] as $status) {
            $this->assertContains($status, $bug);
        }
        foreach (['planned', 'declined', 'referred', 'requires_referral', 'approved', 'suggested', 'training'] as $status) {
            $this->assertNotContains($status, $bug);
        }

        $idea = $this->issue('idea')->statusOptions();
        foreach (['requested', 'planned', 'in_development', 'scheduled', 'done', 'declined', 'duplicate', 'cancelled'] as $status) {
            $this->assertContains($status, $idea);
        }
        foreach (['investigating', 'confirmed', 'cant_reproduce', 'working_as_intended', 'approved', 'referred'] as $status) {
            $this->assertNotContains($status, $idea);
        }

        // And none of theirs leak into the other lanes.
        $change = ChangeRequest::make(['request_type' => 'change', 'status' => 'requested'])->statusOptions();
        $this->assertEmpty(array_intersect(ChangeRequest::ISSUE_ONLY_STATUSES, $change));
    }

    public function test_done_and_declined_are_named_for_what_they_mean(): void
    {
        $this->assertSame('Fixed', ChangeRequest::statusLabel('done', 'bug'));
        $this->assertSame('Released', ChangeRequest::statusLabel('done', 'idea'));
        $this->assertSame('Not Planned', ChangeRequest::statusLabel('declined', 'idea'));
        $this->assertSame("Can't Reproduce", ChangeRequest::statusLabel('cant_reproduce', 'bug'));
        $this->assertSame('Done', ChangeRequest::statusLabel('done', 'change'));
    }

    public function test_an_idea_can_go_straight_to_planned(): void
    {
        $idea = $this->issue('idea');
        $this->loginAsAdmin();

        $this->patch(route('admin.requests.status', $idea), ['status' => 'planned'])->assertSessionHas('success');

        $this->assertSame('planned', $idea->fresh()->status);
        Mail::assertSent(RequestStatusChanged::class, fn ($mail) => str_contains($mail->render(), "going to do this"));
    }

    public function test_closing_without_doing_the_work_always_needs_a_reason(): void
    {
        $bug = $this->issue('bug', 'investigating');
        $this->loginAsAdmin();

        foreach (['cant_reproduce', 'working_as_intended', 'duplicate', 'cancelled'] as $status) {
            $this->patch(route('admin.requests.status', $bug), ['status' => $status])
                ->assertSessionHasErrors('rejection_reason');
        }
        $this->assertSame('investigating', $bug->fresh()->status);

        $this->patch(route('admin.requests.status', $bug), [
            'status' => 'cant_reproduce',
            'rejection_reason' => 'Tried Safari and Chrome on iOS 18; the form sent every time.',
        ])->assertSessionHas('success');

        $this->assertSame('cant_reproduce', $bug->fresh()->status);
        $this->assertFalse($bug->fresh()->isActive());
        Mail::assertSent(RequestStatusChanged::class, function ($mail) {
            $html = $mail->render();

            return $mail->hasTo('sam@example.com')
                && str_contains($html, 'couldn&#039;t make it happen')
                && str_contains($html, 'What we tried:')
                && str_contains($html, 'Tried Safari and Chrome on iOS 18');
        });
    }

    public function test_a_duplicate_names_the_request_it_duplicates(): void
    {
        $original = $this->issue('bug', 'confirmed');
        $bug = $this->issue('bug');
        $this->loginAsAdmin();

        $this->patch(route('admin.requests.status', $bug), ['status' => 'duplicate', 'rejection_reason' => 'Same form.'])
            ->assertSessionHasErrors('duplicate_of');
        $this->patch(route('admin.requests.status', $bug), ['status' => 'duplicate', 'rejection_reason' => 'Same form.', 'duplicate_of' => 'WCR-NOPE'])
            ->assertSessionHasErrors('duplicate_of');
        $this->patch(route('admin.requests.status', $bug), ['status' => 'duplicate', 'rejection_reason' => 'Same form.', 'duplicate_of' => $bug->reference])
            ->assertSessionHasErrors('duplicate_of');

        $this->patch(route('admin.requests.status', $bug), [
            'status' => 'duplicate',
            'rejection_reason' => 'Same form.',
            'duplicate_of' => strtolower($original->reference),
        ])->assertSessionHas('success');

        $this->assertTrue($bug->fresh()->duplicateOf->is($original));
        Mail::assertSent(RequestStatusChanged::class, fn ($mail) => str_contains($mail->render(), "tracked as <strong>{$original->reference}</strong>"));

        $this->get(route('admin.requests.show', $bug))->assertSee('Duplicate of')->assertSee($original->reference);
        $this->get(TrackingController::signedUrl($bug->fresh()))
            ->assertSee('Already reported')
            ->assertSee($original->reference)
            ->assertSee('confirmed');
    }

    // --- No SLA, no approval -------------------------------------------------

    public function test_bugs_and_ideas_have_no_sla(): void
    {
        $old = $this->issue('bug', 'investigating', ['created_at' => now()->subMonths(2)]);

        $this->assertFalse($old->hasSla());
        $this->assertNull($old->slaSummary());
        $this->assertFalse(ChangeRequest::overdue()->whereKey($old->id)->exists());
    }

    public function test_the_request_page_shows_the_report_and_no_approvals(): void
    {
        $bug = $this->issue('bug', 'requested', [
            'page_url' => 'https://surreychildandfamily.example/referrals',
            'issue_details' => ['summary' => 'The referral form goes blank', 'what_happened' => 'It went blank.', 'expected' => 'A thank-you page.', 'frequency' => 'sometimes', 'affects' => 'everyone', 'device' => 'phone', 'browser' => 'Safari on iOS'],
        ]);
        $this->loginAsAdmin();

        $this->get(route('admin.requests.show', $bug))
            ->assertSuccessful()
            ->assertSee('Bug report')
            ->assertSee('The bug')
            ->assertSeeInOrder(['What happened', 'It went blank.', 'What should have happened', 'A thank-you page.'])
            ->assertSee('Everyone visiting the site')
            ->assertSee('Phone, Safari on iOS')
            ->assertSee('https://surreychildandfamily.example/referrals')
            ->assertDontSee('id="approvalsCard"', false)
            ->assertDontSee('Add site approvers');

        $this->get(route('admin.requests.show', $this->issue('idea')))
            ->assertSuccessful()
            ->assertSee('The idea')
            ->assertSee('The public or patients, Staff')
            ->assertSee('Across the whole site')
            ->assertDontSee('whole-site');
    }

    public function test_the_list_can_show_just_bugs(): void
    {
        $bug = $this->issue('bug');
        $idea = $this->issue('idea');
        $this->loginAsAdmin();

        $this->get(route('admin.requests.index', ['type' => 'bug']))
            ->assertSee($bug->reference)
            ->assertDontSee($idea->reference)
            ->assertSee('title="Bug report"', false);
    }

    public function test_the_tracking_page_speaks_to_bugs_and_ideas(): void
    {
        $this->get(TrackingController::signedUrl($this->issue('bug', 'done')))
            ->assertSee('Fixed')
            ->assertSee('The problem')
            ->assertSee('Across the whole site')
            ->assertDontSee('Change items');

        $this->get(TrackingController::signedUrl($this->issue('idea', 'declined', ['rejection_reason' => 'Opening times change too often.'])))
            ->assertSee('Not planned')
            ->assertSee('Opening times change too often.');
    }

    public function test_the_received_emails_have_templates_and_previews(): void
    {
        $this->assertArrayHasKey('bug_received', config('email-templates'));
        $this->assertArrayHasKey('idea_received', config('email-templates'));
        $this->issue();
        $this->loginAsAdmin();

        $this->get(route('admin.settings.mail.preview', 'bug-received'))->assertSuccessful()->assertSee('We have your fault report');
        $this->get(route('admin.settings.mail.preview', 'idea-received'))->assertSuccessful()->assertSee('We have your idea');
    }

    public function test_asking_the_requester_a_question_works_for_a_bug(): void
    {
        $bug = $this->issue('bug', 'investigating');
        $this->loginAsAdmin();

        $this->post(route('admin.requests.request-clarification', $bug), ['clarification_message' => 'Which phone were you using?'])
            ->assertRedirect();
        $this->assertSame('awaiting_user', $bug->fresh()->status);

        $this->get(\App\Http\Controllers\PublicSite\ClarificationController::respondUrl($bug->fresh()))
            ->assertSuccessful()
            ->assertSee('Which phone were you using?')
            ->assertSee('The referral form goes blank')
            ->assertDontSee('whole-site');
    }

    public function test_the_dashboard_copes_with_bugs_and_ideas(): void
    {
        $this->issue('bug', 'done');
        $this->issue('idea', 'planned');
        $this->loginAsAdmin();

        $this->get(route('admin.dashboard'))->assertSuccessful();
    }
}
