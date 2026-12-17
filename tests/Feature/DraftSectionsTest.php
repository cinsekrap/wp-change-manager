<?php

namespace Tests\Feature;

use App\Models\ChangeRequest;
use App\Models\CptType;
use App\Models\Site;
use Tests\TestCase;

/**
 * A content draft keeps the sections it was written in when its page type's
 * sections change, so the page type shows only its current ones.
 */
class DraftSectionsTest extends TestCase
{
    private array $old = [
        ['name' => 'Intro', 'type' => 'textarea', 'required' => false, 'help' => '', 'sub_fields' => []],
        ['name' => 'Body', 'type' => 'richtext', 'required' => false, 'help' => '', 'sub_fields' => []],
    ];

    private function type(): CptType
    {
        return CptType::create(['slug' => 'services', 'name' => 'Services', 'content_kinds' => ['service_explainer'], 'form_config' => ['content_areas' => $this->old]]);
    }

    private function draft(array $fields = ['Intro' => 'Hello.']): ChangeRequest
    {
        $site = Site::firstOrCreate(['domain' => 'community.example'], ['name' => 'Community Health', 'is_active' => true]);

        return ChangeRequest::create([
            'reference' => 'CR-'.strtoupper(bin2hex(random_bytes(3))),
            'request_type' => 'content',
            'site_id' => $site->id,
            'page_url' => 'new-content',
            'cpt_slug' => 'content',
            'status' => 'in_progress',
            'requester_name' => 'Jane Doe',
            'requester_email' => 'jane@example.com',
            'content_type' => 'service_explainer',
            'draft_content' => "Intro\nHello.",
            'draft_fields' => $fields,
        ]);
    }

    private function newSections(): array
    {
        return [['name' => 'Introduction', 'type' => 'textarea', 'required' => false, 'help' => '', 'placeholder' => '', 'options' => [], 'word_limit' => null, 'sub_fields' => [], 'repeatable' => false, 'allow_add' => true, 'reading_age' => true]];
    }

    public function test_editing_a_types_sections_in_the_admin_leaves_drafts_as_they_were(): void
    {
        $type = $this->type();
        $draft = $this->draft();
        $this->loginAsAdmin();

        $this->put(route('admin.cpts.update', $type), [
            'name' => 'Services', 'slug' => 'services', 'sort_order' => 0, 'is_active' => 1,
            'request_mode' => 'normal', 'content_kinds' => ['service_explainer'],
            'content_areas' => $this->newSections(),
        ])->assertSessionHasNoErrors();

        $this->assertSame(['Introduction'], array_column($type->fresh()->form_config['content_areas'], 'name'));
        $this->assertSame($this->old, $draft->fresh()->contentFields());

        // The draft editor shows the draft's own sections, with its copy.
        $this->get(route('admin.requests.show', $draft))->assertSuccessful()
            ->assertSee('data-field="Intro"', false)
            ->assertSee('Hello.')
            ->assertDontSee('data-field="Introduction"', false);
    }

    public function test_a_kind_moving_to_another_type_leaves_drafts_as_they_were(): void
    {
        $type = $this->type();
        $draft = $this->draft();
        CptType::create(['slug' => 'needs', 'name' => 'Needs', 'form_config' => ['content_areas' => $this->newSections()]]);

        $type->update(['content_kinds' => []]);
        CptType::where('slug', 'needs')->first()->update(['content_kinds' => ['service_explainer']]);

        $this->assertSame($this->old, $draft->fresh()->contentFields());
    }

    public function test_deleting_a_type_leaves_drafts_as_they_were(): void
    {
        $type = $this->type();
        $draft = $this->draft();

        $type->delete();

        $this->assertSame($this->old, $draft->fresh()->contentFields());
    }

    public function test_a_draft_with_nothing_written_uses_the_new_sections(): void
    {
        $type = $this->type();
        $draft = $this->draft(['Intro' => '']);

        $type->update(['form_config' => ['content_areas' => $this->newSections()]]);

        $this->assertNull($draft->fresh()->draft_field_config);
        $this->assertSame(['Introduction'], array_column($draft->fresh()->contentFields(), 'name'));
    }

    public function test_other_changes_to_a_type_do_not_touch_drafts(): void
    {
        $type = $this->type();
        $draft = $this->draft();

        $type->update(['name' => 'Our services']);

        $this->assertNull($draft->fresh()->draft_field_config);
    }

    public function test_saving_a_draft_after_the_sections_change_keeps_its_own_version(): void
    {
        $type = $this->type();
        $draft = $this->draft();
        $type->update(['form_config' => ['content_areas' => $this->newSections()]]);
        $user = $this->loginAsAdmin();
        $draft->update(['assigned_to' => $user->id]);

        $this->patch(route('admin.requests.draft', $draft), ['fields' => ['Intro' => 'Hello again.', 'Body' => 'More.']])
            ->assertSessionHasNoErrors();

        $draft->refresh();
        $this->assertSame(['Intro' => 'Hello again.', 'Body' => 'More.'], $draft->draft_fields);
        $this->assertSame($this->old, $draft->contentFields());
        $this->assertStringContainsString('Hello again.', $draft->draft_content);
    }
}
