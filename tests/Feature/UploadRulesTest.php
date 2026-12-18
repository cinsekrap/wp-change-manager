<?php

namespace Tests\Feature;

use App\Models\CptType;
use App\Models\Setting;
use App\Models\Site;
use App\Support\UploadRules;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Super admins choose which files each part of the request form takes, and how
 * big. Until they do, everything works as it always has.
 */
class UploadRulesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function pdf(int $kb = 10): UploadedFile
    {
        return UploadedFile::fake()->create('notes.pdf', $kb, 'application/pdf');
    }

    private function docx(): UploadedFile
    {
        return UploadedFile::fake()->create('changes.docx', 10, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');
    }

    public function test_nothing_saved_means_everything_up_to_128mb(): void
    {
        foreach (array_keys(UploadRules::CONTEXTS) as $context) {
            $this->assertSame(array_keys(UploadRules::CATEGORIES), UploadRules::for($context)['categories']);
            $this->assertSame(128, UploadRules::for($context)['max_mb']);
        }

        $this->postJson(route('api.upload'), ['file' => $this->docx(), 'context' => 'changes'])->assertOk();
    }

    public function test_switching_word_off_for_changes_refuses_word_there_but_not_elsewhere(): void
    {
        UploadRules::save([
            'changes' => ['categories' => ['images', 'pdf'], 'max_mb' => 128],
            'sections' => ['categories' => array_keys(UploadRules::CATEGORIES), 'max_mb' => 128],
            'brief' => ['categories' => array_keys(UploadRules::CATEGORIES), 'max_mb' => 128],
        ]);

        $this->postJson(route('api.upload'), ['file' => $this->docx(), 'context' => 'changes'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('file');
        $this->postJson(route('api.upload'), ['file' => $this->pdf(), 'context' => 'changes'])->assertOk();
        $this->postJson(route('api.upload'), ['file' => $this->docx(), 'context' => 'sections'])->assertOk();

        // A place left out of the save has uploads off.
        $this->postJson(route('api.upload'), ['file' => $this->pdf(), 'context' => 'issue'])
            ->assertStatus(422)
            ->assertJson(['message' => 'Files can\'t be attached here.']);
    }

    public function test_an_upload_with_no_context_gets_the_rules_for_changes(): void
    {
        UploadRules::save(['changes' => ['categories' => ['pdf'], 'max_mb' => 128], 'sections' => ['categories' => ['pdf'], 'max_mb' => 128]]);

        $this->postJson(route('api.upload'), ['file' => $this->docx()])->assertStatus(422);
        $this->postJson(route('api.upload'), ['file' => $this->pdf()])->assertOk();
    }

    public function test_the_size_limit_is_per_place(): void
    {
        UploadRules::save([
            'changes' => ['categories' => ['pdf'], 'max_mb' => 1],
            'sections' => ['categories' => ['pdf'], 'max_mb' => 5],
        ]);

        $this->postJson(route('api.upload'), ['file' => $this->pdf(2048), 'context' => 'changes'])
            ->assertStatus(422)
            ->assertJsonFragment(['That file is larger than 1MB.']);
        $this->postJson(route('api.upload'), ['file' => $this->pdf(2048), 'context' => 'sections'])->assertOk();
    }

    public function test_saved_rules_are_cleaned_on_read(): void
    {
        Setting::set(UploadRules::SETTING, json_encode([
            'changes' => ['categories' => ['pdf', 'exe'], 'max_mb' => 9999],
            'nonsense' => ['categories' => ['pdf']],
        ]));

        $this->assertSame(['pdf'], UploadRules::for('changes')['categories']);
        $this->assertSame(128, UploadRules::for('changes')['max_mb']);
        $this->assertArrayNotHasKey('nonsense', UploadRules::all());
    }

    public function test_only_super_admins_can_see_or_change_the_settings(): void
    {
        $this->loginAsAdmin(['role' => 'editor']);

        $this->get(route('admin.settings.uploads'))->assertForbidden();
        $this->put(route('admin.settings.uploads.update'), ['rules' => []])->assertForbidden();
    }

    public function test_a_super_admin_can_switch_types_off_and_set_limits(): void
    {
        $this->loginAsAdmin();

        $this->get(route('admin.settings.uploads'))
            ->assertOk()
            ->assertSee('Attachments on a change')
            ->assertSee('File sections');

        $rules = collect(UploadRules::CONTEXTS)->map(fn () => ['categories' => array_keys(UploadRules::CATEGORIES), 'max_mb' => 128])->all();
        $rules['changes'] = ['max_mb' => 20]; // every type off

        $this->put(route('admin.settings.uploads.update'), ['rules' => $rules])
            ->assertRedirect(route('admin.settings.uploads'));

        $this->assertFalse(UploadRules::allowsUploads('changes'));
        $this->assertSame(20, UploadRules::for('changes')['max_mb']);
        $this->assertTrue(UploadRules::allowsUploads('sections'));

        $this->get(route('admin.settings.uploads'))->assertSee('Uploads off');
    }

    public function test_file_sections_must_keep_at_least_one_type(): void
    {
        $this->loginAsAdmin();

        $rules = collect(UploadRules::CONTEXTS)->map(fn () => ['categories' => ['pdf'], 'max_mb' => 128])->all();
        $rules['sections'] = ['max_mb' => 128];

        $this->put(route('admin.settings.uploads.update'), ['rules' => $rules])
            ->assertSessionHasErrors('rules.sections.categories');

        $this->assertTrue(UploadRules::allowsUploads('sections'));
    }

    public function test_the_request_form_hides_an_uploader_that_is_switched_off(): void
    {
        UploadRules::save([
            'changes' => ['categories' => [], 'max_mb' => 128],
            'sections' => ['categories' => ['pdf'], 'max_mb' => 10],
            'brief' => ['categories' => ['images', 'pdf'], 'max_mb' => 50],
        ]);
        Site::create(['name' => 'Site', 'domain' => 'site.example', 'is_active' => true]);

        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('"changes":{"allowed":false', $html);
        $this->assertStringContainsString('accept=".jpg,.jpeg,.png,.gif,.pdf"', $html);
        $this->assertStringContainsString('Images and PDFs up to 50MB each, 5 files max.', $html);
    }

    public function test_a_file_uploaded_for_a_file_section_cannot_be_sent_as_an_attachment_on_a_change(): void
    {
        $site = Site::create(['name' => 'Site', 'domain' => 'site.example', 'is_active' => true]);
        \App\Models\SitemapPage::create(['site_id' => $site->id, 'url' => 'https://site.example/a/', 'cpt_slug' => 'page', 'page_title' => 'A']);
        CptType::firstOrCreate(['slug' => 'page'], ['name' => 'Pages', 'is_active' => true]);

        $upload = $this->postJson(route('api.upload'), ['file' => $this->docx(), 'context' => 'sections'])->assertOk()->json();

        $this->postJson(route('submit'), [
            'site_id' => $site->id,
            'page_url' => 'https://site.example/a/',
            'cpt_slug' => 'page',
            'request_type' => 'change',
            'requester_name' => 'Jane',
            'requester_email' => 'jane@example.com',
            'items' => [[
                'action_type' => 'add',
                'description' => 'See the attached document.',
                'files' => [[
                    'filename' => $upload['filename'],
                    'original_name' => 'changes.docx',
                    'mime_type' => $upload['mime_type'],
                    'file_size' => $upload['file_size'],
                ]],
            ]],
        ])->assertStatus(422)->assertJsonValidationErrors('items.0.files.0');
    }

    public function test_a_type_switched_off_after_upload_is_refused_at_submission(): void
    {
        $site = Site::create(['name' => 'Site', 'domain' => 'site.example', 'is_active' => true]);
        \App\Models\SitemapPage::create(['site_id' => $site->id, 'url' => 'https://site.example/a/', 'cpt_slug' => 'page', 'page_title' => 'A']);
        CptType::firstOrCreate(['slug' => 'page'], ['name' => 'Pages', 'is_active' => true]);

        $upload = $this->postJson(route('api.upload'), ['file' => $this->docx(), 'context' => 'changes'])->assertOk()->json();

        UploadRules::save([
            'changes' => ['categories' => ['pdf'], 'max_mb' => 128],
            'sections' => ['categories' => ['pdf'], 'max_mb' => 128],
        ]);

        $this->postJson(route('submit'), [
            'site_id' => $site->id,
            'page_url' => 'https://site.example/a/',
            'cpt_slug' => 'page',
            'request_type' => 'change',
            'requester_name' => 'Jane',
            'requester_email' => 'jane@example.com',
            'items' => [[
                'action_type' => 'add',
                'description' => 'See the attached document.',
                'files' => [[
                    'filename' => $upload['filename'],
                    'original_name' => 'changes.docx',
                    'mime_type' => $upload['mime_type'],
                    'file_size' => $upload['file_size'],
                ]],
            ]],
        ])->assertStatus(422)->assertJsonValidationErrors('items.0.files.0');
    }
}
