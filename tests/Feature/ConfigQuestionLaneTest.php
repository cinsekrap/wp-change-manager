<?php

namespace Tests\Feature;

use App\Models\CheckQuestion;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * Which lane a check question belongs to has to survive moving configuration
 * between installs, or every imported question falls back to change requests.
 */
class ConfigQuestionLaneTest extends TestCase
{
    private function question(array $overrides = []): CheckQuestion
    {
        return CheckQuestion::create(array_merge([
            'question_text' => 'Has the service lead agreed this?',
            'options' => [['label' => 'Yes', 'pass' => true], ['label' => 'No', 'pass' => false]],
            'sort_order' => 1,
            'is_active' => true,
            'is_required' => true,
            'applies_to' => 'both',
        ], $overrides));
    }

    private function import(array $questions)
    {
        $file = UploadedFile::fake()->createWithContent('config.json', json_encode([
            'version' => 1,
            'check_questions' => $questions,
        ]));

        return $this->post(route('admin.settings.config.import'), [
            'config_file' => $file,
            'import_sections' => ['check_questions'],
        ]);
    }

    public function test_export_includes_which_requests_a_question_applies_to(): void
    {
        $this->loginAsAdmin();
        $this->question();

        $json = $this->post(route('admin.settings.config.export'), ['sections' => ['check_questions']])
            ->assertOk()
            ->json();

        $this->assertSame('both', $json['check_questions'][0]['applies_to']);
    }

    public function test_import_keeps_which_requests_a_question_applies_to(): void
    {
        $this->loginAsAdmin();

        $this->import([[
            'question_text' => 'Is this content clinically reviewed?',
            'options' => [['label' => 'Yes', 'pass' => true]],
            'applies_to' => 'content',
        ]])->assertRedirect();

        $this->assertSame('content', CheckQuestion::where('question_text', 'Is this content clinically reviewed?')->value('applies_to'));
    }

    public function test_import_ignores_an_unknown_lane(): void
    {
        $this->loginAsAdmin();
        $existing = $this->question(['applies_to' => 'content']);

        $this->import([
            ['question_text' => $existing->question_text, 'applies_to' => 'everything'],
            ['question_text' => 'A new question', 'options' => [], 'applies_to' => '<script>'],
        ])->assertRedirect();

        $this->assertSame('content', $existing->fresh()->applies_to);
        $this->assertSame('change', CheckQuestion::where('question_text', 'A new question')->value('applies_to'));
    }
}
