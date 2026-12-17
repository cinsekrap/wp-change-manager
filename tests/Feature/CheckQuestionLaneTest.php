<?php

namespace Tests\Feature;

use App\Models\ChangeRequest;
use App\Models\CheckQuestion;
use App\Models\Site;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Check questions say which requests they're asked on. The existing ones were
 * written for change requests, so new content stops asking them.
 */
class CheckQuestionLaneTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function question(string $text, string $appliesTo = 'change', bool $required = true): CheckQuestion
    {
        return CheckQuestion::create([
            'question_text' => $text,
            'options' => [['label' => 'Yes', 'pass' => true], ['label' => 'No', 'pass' => false]],
            'is_required' => $required,
            'applies_to' => $appliesTo,
        ]);
    }

    private function site(array $overrides = []): Site
    {
        return Site::create(array_merge(['name' => 'Community Health', 'domain' => 'community.example', 'is_active' => true], $overrides));
    }

    private function changePayload(Site $site, array $answers): array
    {
        $this->listPage($site->id, 'https://community.example/opening-times', 'Opening times');

        return [
            'site_id' => $site->id,
            'page_url' => 'https://community.example/opening-times',
            'page_title' => 'Opening times',
            'cpt_slug' => 'page',
            'requester_name' => 'Sam Carer',
            'requester_email' => 'sam@example.com',
            'check_answers' => $answers,
            'items' => [['action_type' => 'change', 'current_content' => 'Old.', 'description' => 'New.']],
        ];
    }

    private function contentPayload(Site $site, array $answers): array
    {
        return [
            'site_id' => $site->id,
            'page_url' => 'new-content',
            'cpt_slug' => 'content',
            'is_new_page' => true,
            'request_type' => 'content',
            'content_type' => array_key_first(config('content-types')),
            'content_brief' => [
                'achieve' => 'Fewer calls about the first appointment.',
                'audience' => ['patients'],
                'know_or_do' => 'What to bring.',
                'already_exists' => 'no',
            ],
            'requester_name' => 'Jo Parent',
            'requester_email' => 'jo@example.com',
            'check_answers' => $answers,
            'items' => [],
        ];
    }

    private function answer(CheckQuestion $q, string $answer, bool $claimedPass = true): array
    {
        return ['question_id' => $q->id, 'question_text' => $q->question_text, 'answer' => $answer, 'pass' => $claimedPass];
    }

    public function test_existing_and_new_questions_default_to_change_requests(): void
    {
        $question = CheckQuestion::create(['question_text' => 'Spell-checked?', 'options' => ['Yes', 'No']]);

        $this->assertSame('change', $question->fresh()->applies_to);
        $this->assertTrue($question->appliesToLane('change'));
        $this->assertFalse($question->appliesToLane('content'));
    }

    public function test_admins_choose_which_requests_a_question_applies_to(): void
    {
        $this->loginAsAdmin();

        $this->post(route('admin.questions.store'), [
            'question_text' => 'Has a clinician seen the brief?',
            'options' => [['label' => 'Yes', 'pass' => true], ['label' => 'No', 'pass' => false]],
            'applies_to' => 'content',
            'is_active' => true,
            'is_required' => true,
        ])->assertRedirect(route('admin.questions.index'));

        $question = CheckQuestion::firstOrFail();
        $this->assertSame('content', $question->applies_to);

        $this->get(route('admin.questions.index'))->assertSuccessful()->assertSee('Applies to')->assertSee('New content');
        $this->get(route('admin.questions.edit', $question))->assertSuccessful()
            ->assertSee('name="applies_to" value="content" checked', false);

        $this->put(route('admin.questions.update', $question), [
            'question_text' => $question->question_text,
            'options' => $question->options,
            'applies_to' => 'both',
            'is_active' => true,
            'is_required' => true,
        ])->assertRedirect(route('admin.questions.index'));
        $this->assertSame('both', $question->fresh()->applies_to);

        $this->put(route('admin.questions.update', $question), [
            'question_text' => $question->question_text,
            'options' => $question->options,
            'applies_to' => 'everything',
        ])->assertSessionHasErrors('applies_to');
    }

    public function test_the_wizard_marks_each_question_with_its_lane(): void
    {
        $this->site();
        $this->question('Spell-checked?');
        $this->question('Clinician seen it?', 'both');

        $this->get('/')->assertSuccessful()
            ->assertSee('data-applies-to="change"', false)
            ->assertSee('data-applies-to="both"', false);
    }

    public function test_new_content_ignores_answers_to_change_only_questions(): void
    {
        $site = $this->site();
        $changeOnly = $this->question('Spell-checked?');
        $both = $this->question('Clinician seen it?', 'both', false);

        $this->postJson('/submit', $this->contentPayload($site, [
            $this->answer($changeOnly, 'Yes'),
            $this->answer($both, 'Yes'),
        ]))->assertSuccessful();

        $answers = ChangeRequest::firstOrFail()->check_answers;
        $this->assertCount(1, $answers);
        $this->assertSame($both->id, $answers[0]['question_id']);
    }

    public function test_new_content_is_not_held_up_by_a_required_change_question(): void
    {
        $site = $this->site();
        $this->question('Spell-checked?');

        $this->postJson('/submit', $this->contentPayload($site, []))->assertSuccessful();
    }

    public function test_a_required_question_for_the_lane_must_be_answered(): void
    {
        $site = $this->site();
        $this->question('Spell-checked?');

        $this->postJson('/submit', $this->changePayload($site, []))
            ->assertStatus(422)
            ->assertJsonValidationErrors('check_answers');
    }

    public function test_whether_an_answer_passes_comes_from_the_question_not_the_browser(): void
    {
        $site = $this->site(['default_approvers' => [['name' => 'Manager', 'email' => 'manager@example.com']]]);
        $question = $this->question('Spell-checked?');

        // The browser claims "No" passes; the question says it doesn't.
        $this->postJson('/submit', $this->changePayload($site, [$this->answer($question, 'No', true)]))->assertSuccessful();

        $request = ChangeRequest::firstOrFail();
        $this->assertFalse($request->check_answers[0]['pass']);
        $this->assertSame('requested', $request->status);
        $this->assertCount(0, $request->approvers);
    }

    public function test_passing_answers_still_refer_a_change_automatically(): void
    {
        $site = $this->site(['default_approvers' => [['name' => 'Manager', 'email' => 'manager@example.com']]]);
        $question = $this->question('Spell-checked?');

        $this->postJson('/submit', $this->changePayload($site, [$this->answer($question, 'Yes', false)]))->assertSuccessful();

        $request = ChangeRequest::firstOrFail();
        $this->assertTrue($request->check_answers[0]['pass']);
        $this->assertSame('referred', $request->status);
    }
}
