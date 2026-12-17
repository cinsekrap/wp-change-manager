<?php

namespace Tests\Feature;

use App\Models\ChangeRequest;
use App\Models\CptType;
use App\Models\Site;
use App\Models\SitemapPage;
use App\Support\ThemeContentTypes;
use Database\Seeders\CptTypeSeeder;
use Tests\TestCase;

class ThemeContentTypesTest extends TestCase
{
    private function runMigration(): void
    {
        $migration = require database_path('migrations/2026_12_18_000001_set_up_content_types_from_the_theme.php');
        $migration->up();
    }

    private function area(string $name, string $type = 'textarea', array $extra = []): array
    {
        return array_merge(['name' => $name, 'type' => $type, 'required' => false, 'help' => '', 'sub_fields' => [], 'repeatable' => false], $extra);
    }

    private function areaNames(string $slug): array
    {
        return array_column(CptType::where('slug', $slug)->first()->form_config['content_areas'], 'name');
    }

    private function contentDraft(string $kind, array $fields): ChangeRequest
    {
        $site = Site::create(['name' => 'Community Health', 'domain' => 'community.example', 'is_active' => true]);

        return ChangeRequest::create([
            'reference' => 'CR-'.strtoupper(bin2hex(random_bytes(3))),
            'request_type' => 'content',
            'site_id' => $site->id,
            'page_url' => 'new-content',
            'cpt_slug' => 'content',
            'status' => 'in_progress',
            'requester_name' => 'Jane Doe',
            'requester_email' => 'jane@example.com',
            'content_type' => $kind,
            'draft_content' => 'The copy so far.',
            'draft_fields' => $fields,
        ]);
    }

    public function test_an_update_replaces_sections_and_adds_the_themes_types(): void
    {
        CptType::create(['slug' => 'services', 'name' => 'Our services', 'form_config' => ['content_areas' => [$this->area('Old box')]]]);
        CptType::create(['slug' => 'vacancies', 'name' => 'Vacancies', 'form_config' => ['content_areas' => [$this->area('Salary', 'text')]]]);

        $this->runMigration();

        $services = $this->areaNames('services');
        $this->assertNotContains('Old box', $services);
        $this->assertContains('Getting help from the service', $services);
        $this->assertSame('Our services', CptType::where('slug', 'services')->first()->name, 'the name an admin gave is kept');

        foreach (['page', 'professional-services', 'needs', 'self-help-guides', 'case-studies', 'latest', 'stories', 'locations', 'events', 'people', 'webinars'] as $slug) {
            $this->assertTrue(CptType::where('slug', $slug)->where('is_active', true)->exists(), "{$slug} is set up");
        }

        $this->assertSame(['Salary'], $this->areaNames('vacancies'), 'a type the theme does not define is left alone');
    }

    public function test_drafts_keep_the_sections_they_were_written_in_and_the_type_shows_only_the_themes(): void
    {
        $old = [
            $this->area('Intro'),
            $this->area('Questions and answers', 'textarea', ['help' => 'Old help']),
        ];
        CptType::create(['slug' => 'services', 'name' => 'Services', 'content_kinds' => ['service_explainer'], 'form_config' => ['content_areas' => $old]]);
        $fields = ['Intro' => 'Some copy.', 'Questions and answers' => 'Q? A.'];
        $draft = $this->contentDraft('service_explainer', $fields);
        $empty = $this->contentDraft('service_explainer', ['Intro' => '  ']);

        $this->runMigration();

        // The type has the theme's sections and nothing left over.
        $this->assertSame(
            array_column(ThemeContentTypes::definitions()['services']['areas'], 'name'),
            $this->areaNames('services'),
        );

        // The draft opens in the sections it was written in, untouched.
        $draft->refresh();
        $this->assertSame($old, $draft->contentFields());
        $this->assertSame($fields, $draft->draft_fields);
        $this->assertSame('The copy so far.', $draft->draft_content);

        // A draft with nothing in it yet uses the new sections.
        $this->assertContains('Getting help from the service', array_column($empty->fresh()->contentFields(), 'name'));
    }

    public function test_listed_pages_move_to_the_new_types(): void
    {
        CptType::create(['slug' => 'page', 'name' => 'Pages']);
        $site = Site::create(['name' => 'Community Health', 'domain' => 'community.example', 'is_active' => true]);
        $need = SitemapPage::create(['site_id' => $site->id, 'url' => 'https://community.example/needs/anxiety/', 'cpt_slug' => 'page']);
        $plain = SitemapPage::create(['site_id' => $site->id, 'url' => 'https://community.example/about-us/', 'cpt_slug' => 'page']);

        $this->runMigration();

        $this->assertSame('needs', $need->fresh()->cpt_slug);
        $this->assertSame('page', $plain->fresh()->cpt_slug);
    }

    public function test_a_new_install_gets_the_themes_types_from_its_seeder(): void
    {
        $this->runMigration();
        $this->assertSame(0, CptType::count(), 'the migration leaves a new install to its seeder');

        $this->seed(CptTypeSeeder::class);

        $this->assertContains('Questions and answers', $this->areaNames('needs'));
    }

    public function test_the_admin_form_shows_the_sections_and_saves_them_back_unchanged(): void
    {
        $this->seed(CptTypeSeeder::class);
        $this->loginAsAdmin();
        $needs = CptType::where('slug', 'needs')->first();
        $before = $needs->form_config;

        $this->get(route('admin.cpts.edit', $needs))->assertSuccessful()
            ->assertSee('Local useful links')
            ->assertSee('Questions and answers');

        $this->put(route('admin.cpts.update', $needs), [
            'name' => $needs->name,
            'slug' => $needs->slug,
            'sort_order' => $needs->sort_order,
            'is_active' => 1,
            'request_mode' => 'normal',
            'content_areas' => $before['content_areas'],
        ])->assertSessionHasNoErrors();

        $this->assertEquals($before, $needs->fresh()->form_config);
    }

    public function test_every_section_is_one_the_admin_form_could_save(): void
    {
        $definitions = ThemeContentTypes::definitions();

        foreach ($definitions as $slug => $type) {
            $this->assertMatchesRegularExpression('/^[a-z-]+$/', $slug);
            $names = array_column($type['areas'], 'name');
            $this->assertSame(array_unique($names), $names, "{$slug} has no duplicate sections");

            foreach ($type['areas'] as $area) {
                $this->assertContains($area['type'], ['text', 'textarea', 'select', 'checkbox', 'date', 'file', 'richtext', 'group']);
                $this->assertLessThanOrEqual(500, mb_strlen($area['help']));
                foreach ($area['sub_fields'] as $sub) {
                    $this->assertContains($sub['type'], ['text', 'textarea']);
                }
                if ($area['type'] === 'select') {
                    $this->assertNotEmpty($area['options']);
                }
            }
        }
    }
}
