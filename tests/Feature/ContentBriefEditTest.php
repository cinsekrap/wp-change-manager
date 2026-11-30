<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\ChangeRequest;
use App\Models\CptType;
use App\Models\Site;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * The create form says only the title is needed. Whatever it skips — the brief,
 * the job, the main home, the deadline — has to be fillable afterwards, or the
 * structured fields never appear and the site stays "—" for good.
 */
class ContentBriefEditTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function site(string $name): Site
    {
        return Site::firstOrCreate(['domain' => strtolower($name).'.test'], ['name' => $name, 'is_active' => true]);
    }

    private function bare(array $overrides = []): ChangeRequest
    {
        return ChangeRequest::create(array_merge([
            'reference' => 'CR-'.strtoupper(bin2hex(random_bytes(3))),
            'request_type' => 'content',
            'site_id' => null,
            'page_url' => 'new-content',
            'page_title' => 'Podiatry explainer',
            'cpt_slug' => 'content',
            'status' => 'suggested',
        ], $overrides));
    }

    public function test_the_brief_tab_links_to_the_edit_form(): void
    {
        $request = $this->bare();
        $this->loginAsAdmin();

        $this->get(route('admin.requests.show', $request))
            ->assertSuccessful()
            ->assertSee(route('admin.requests.brief.edit', $request), false)
            ->assertSee('Edit brief');
    }

    public function test_the_edit_form_opens_with_what_is_stored(): void
    {
        $request = $this->bare([
            'content_type' => 'appointment_prep',
            'content_brief' => ['achieve' => 'Fewer calls about first appointments.', 'audience' => ['patients']],
            'deadline_date' => '2027-01-15',
        ]);
        $this->loginAsAdmin();

        $this->get(route('admin.requests.brief.edit', $request))
            ->assertSuccessful()
            ->assertSee('Edit brief')
            ->assertSee('value="Podiatry explainer"', false)
            ->assertSee('value="appointment_prep" checked', false)
            ->assertSee('Fewer calls about first appointments.')
            ->assertSee('value="2027-01-15"', false)
            ->assertSee('Save brief');
    }

    public function test_everything_skipped_at_creation_can_be_filled_in(): void
    {
        $home = $this->site('Podiatry');
        $other = $this->site('Main');
        $request = $this->bare();
        $this->loginAsAdmin();

        $this->patch(route('admin.requests.brief.update', $request), [
            'page_title' => 'Podiatry first appointment',
            'content_type' => 'appointment_prep',
            'site_id' => $home->id,
            'additional_site_ids' => [$home->id, $other->id],
            'deadline_date' => '2027-02-01',
            'deadline_reason' => 'Clinic opens',
            'brief' => ['achieve' => 'Fewer calls.', 'know_or_do' => 'What to bring.', 'audience' => ['patients']],
        ])->assertRedirect(route('admin.requests.show', $request).'#brief');

        $request->refresh();
        $this->assertSame('Podiatry first appointment', $request->page_title);
        $this->assertSame('appointment_prep', $request->content_type);
        $this->assertSame($home->id, $request->site_id);
        // The main home is not also an additional site.
        $this->assertSame([$other->id], $request->additionalSites->pluck('id')->all());
        $this->assertSame('2027-02-01', $request->deadline_date->format('Y-m-d'));
        $this->assertSame('Fewer calls.', $request->content_brief['achieve']);
    }

    public function test_choosing_a_job_brings_up_its_fields(): void
    {
        CptType::updateOrCreate(['slug' => 'needs'], [
            'name' => 'Needs',
            'request_mode' => 'normal',
            'content_kinds' => ['appointment_prep'],
            'form_config' => ['content_areas' => [
                ['name' => 'Need Introduction', 'type' => 'textarea'],
            ]],
        ]);
        $request = $this->bare(['status' => 'in_progress']);
        $this->loginAsAdmin();

        $this->assertFalse($request->hasStructuredDraft());

        $this->patch(route('admin.requests.brief.update', $request), ['content_type' => 'appointment_prep']);

        $this->assertTrue($request->fresh()->hasStructuredDraft());
        $this->get(route('admin.requests.show', $request))
            ->assertSee('name="fields[Need Introduction]"', false);
    }

    public function test_changing_page_type_keeps_the_copy_for_moving(): void
    {
        CptType::updateOrCreate(['slug' => 'needs'], [
            'name' => 'Needs', 'request_mode' => 'normal', 'content_kinds' => ['appointment_prep'],
            'form_config' => ['content_areas' => [['name' => 'Need Introduction', 'type' => 'textarea']]],
        ]);
        CptType::updateOrCreate(['slug' => 'services'], [
            'name' => 'Services', 'request_mode' => 'normal', 'content_kinds' => ['service_explainer'],
            'form_config' => ['content_areas' => [['name' => 'Service Overview', 'type' => 'textarea']]],
        ]);
        $request = $this->bare([
            'content_type' => 'appointment_prep',
            'draft_fields' => ['Need Introduction' => 'Bring your letter.'],
            'draft_content' => "Need Introduction\nBring your letter.",
        ]);
        $this->loginAsAdmin();

        $this->patch(route('admin.requests.brief.update', $request), ['content_type' => 'service_explainer']);

        $request->refresh();
        // Fields named for the old page type are dropped; the copy is not.
        $this->assertNull($request->draft_fields);
        $this->assertSame("Need Introduction\nBring your letter.", $request->draft_content);
        $this->assertTrue($request->hasUnplacedDraft());
    }

    public function test_an_edit_is_on_the_audit_trail_with_what_it_was(): void
    {
        $request = $this->bare(['content_brief' => ['achieve' => 'Old aim.']]);
        $this->loginAsAdmin();

        $this->patch(route('admin.requests.brief.update', $request), [
            'page_title' => 'Podiatry explainer',
            'brief' => ['achieve' => 'New aim.'],
        ]);

        $log = AuditLog::where('action', 'content_brief_updated')->sole();
        $this->assertSame(['content_brief' => ['achieve' => 'Old aim.']], $log->old_values);
        $this->assertSame(['content_brief' => ['achieve' => 'New aim.']], $log->new_values);
        // Only what changed is recorded.
        $this->assertArrayNotHasKey('page_title', $log->new_values);
    }

    public function test_saving_without_a_change_logs_nothing(): void
    {
        $request = $this->bare(['content_brief' => ['achieve' => 'Same aim.']]);
        $this->loginAsAdmin();

        $this->patch(route('admin.requests.brief.update', $request), [
            'page_title' => 'Podiatry explainer',
            'brief' => ['achieve' => 'Same aim.'],
        ])->assertSessionHas('success', 'No changes to save.');

        $this->assertSame(0, AuditLog::where('action', 'content_brief_updated')->count());
    }

    public function test_recorded_addresses_follow_their_site_when_the_home_changes(): void
    {
        $old = $this->site('Old');
        $new = $this->site('New');
        $request = $this->bare(['site_id' => $old->id, 'published_url' => 'https://old.test/page']);
        $request->additionalSites()->attach($new->id, ['published_url' => 'https://new.test/page']);
        $this->loginAsAdmin();

        $this->patch(route('admin.requests.brief.update', $request), [
            'page_title' => 'Podiatry explainer',
            'site_id' => $new->id,
            'additional_site_ids' => [$old->id],
        ]);

        $request->refresh();
        $this->assertSame('https://new.test/page', $request->publishedFor($new->id)['published_url']);
        $this->assertSame('https://old.test/page', $request->publishedFor($old->id)['published_url']);
    }

    public function test_a_public_suggestion_keeps_brief_answers_the_form_does_not_ask(): void
    {
        $request = $this->bare([
            'page_title' => null,
            'requester_name' => 'Jane Doe',
            'requester_email' => 'jane@example.com',
            'content_brief' => ['achieve' => 'Aim.', 'something_else' => 'Kept.'],
        ]);
        $this->loginAsAdmin();

        // No working title: a suggestion from the public form has none to keep.
        $this->patch(route('admin.requests.brief.update', $request), ['brief' => ['achieve' => 'New aim.']])
            ->assertSessionHasNoErrors();

        $this->assertEquals(['achieve' => 'New aim.', 'something_else' => 'Kept.'], $request->fresh()->content_brief);
    }

    public function test_a_brief_with_one_audience_stored_as_text_still_opens(): void
    {
        $request = $this->bare(['content_brief' => ['audience' => 'patients']]);
        $this->loginAsAdmin();

        $this->get(route('admin.requests.brief.edit', $request))
            ->assertSuccessful()
            ->assertSee('value="patients"', false);
    }

    public function test_change_requests_have_no_brief_to_edit(): void
    {
        $request = $this->bare(['request_type' => 'change', 'page_url' => '/a-page', 'cpt_slug' => 'pages']);
        $this->loginAsAdmin();

        $this->get(route('admin.requests.brief.edit', $request))->assertNotFound();
        $this->patch(route('admin.requests.brief.update', $request), [])->assertNotFound();
    }

    public function test_the_create_form_says_its_help_once(): void
    {
        $this->site('Main');
        $this->loginAsAdmin();

        $html = $this->get(route('admin.requests.content.create'))->assertSuccessful()->getContent();

        $this->assertSame(1, substr_count($html, 'What the clinical approver reads alongside the copy.'));
        $this->assertSame(1, substr_count($html, 'Content can go on more than one site.'));
    }
}
