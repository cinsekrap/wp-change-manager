<?php

namespace Tests\Feature;

use App\Models\ChangeRequest;
use App\Models\Site;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Sites without a content designer: "Something new" becomes a new page whose
 * copy the requester writes, sent as a change request.
 */
class NewPageWithoutDesignerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function site(bool $designer): Site
    {
        return Site::create([
            'name' => $designer ? 'With designer' : 'Without designer',
            'domain' => $designer ? 'with.example' : 'without.example',
            'is_active' => true,
            'has_content_designer' => $designer,
        ]);
    }

    private function newPage(Site $site, array $overrides = []): array
    {
        return array_merge([
            'site_id' => $site->id,
            'request_type' => 'change',
            'is_new_page' => true,
            'page_url' => 'new-page',
            'page_title' => 'Our podiatry clinic',
            'cpt_slug' => 'page',
            'requester_name' => 'Jane Doe',
            'requester_email' => 'jane@example.com',
            'check_answers' => [],
            'items' => [
                ['action_type' => 'add', 'content_area' => 'Body', 'description' => 'We run a podiatry clinic every Tuesday.'],
            ],
        ], $overrides);
    }

    public function test_sites_have_no_content_designer_until_one_is_ticked(): void
    {
        $this->loginAsAdmin();
        $this->post(route('admin.sites.store'), ['name' => 'New', 'domain' => 'new.example', 'is_active' => true]);
        $site = Site::where('domain', 'new.example')->first();
        $this->assertFalse($site->has_content_designer);

        $this->get(route('admin.sites.create'))->assertSee('Has a content designer')
            ->assertDontSee('name="has_content_designer" id="has_content_designer" value="1" checked', false);
        // The sites list labels the sites that have one.
        $this->get(route('admin.sites.index'))->assertDontSee('>Content designer</span>', false);
        $site->update(['has_content_designer' => true]);
        $this->get(route('admin.sites.index'))->assertSee('>Content designer</span>', false);
    }

    public function test_the_site_form_turns_the_content_designer_off_and_on(): void
    {
        $this->loginAsAdmin();
        $site = $this->site(true);
        $form = ['name' => $site->name, 'domain' => $site->domain, 'is_active' => true];

        $this->put(route('admin.sites.update', $site), $form + ['has_content_designer' => '0']);
        $this->assertFalse($site->fresh()->has_content_designer);

        // A save that doesn't mention it leaves it as it is.
        $this->put(route('admin.sites.update', $site), $form);
        $this->assertFalse($site->fresh()->has_content_designer);

        $this->put(route('admin.sites.update', $site), $form + ['has_content_designer' => '1']);
        $this->assertTrue($site->fresh()->has_content_designer);
    }

    public function test_the_request_form_knows_which_sites_have_a_content_designer(): void
    {
        $with = $this->site(true);
        $without = $this->site(false);

        $html = $this->get('/')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/id="site-option-'.$with->id.'"[^>]*data-content-designer="1"/s', $html);
        $this->assertMatchesRegularExpression('/id="site-option-'.$without->id.'"[^>]*data-content-designer="0"/s', $html);
    }

    public function test_a_new_page_without_a_designer_is_a_change_request_with_its_copy(): void
    {
        $site = $this->site(false);

        $this->postJson('/submit', $this->newPage($site))->assertSuccessful();

        $request = ChangeRequest::with('items')->first();
        $this->assertSame('change', $request->request_type);
        $this->assertTrue($request->is_new_page);
        $this->assertSame('Our podiatry clinic', $request->subjectDescription());
        $this->assertSame('add', $request->items->first()->action_type);
        // The change-request turnaround applies.
        $this->assertTrue($request->hasSla());
    }

    public function test_a_new_page_needs_a_title(): void
    {
        $this->postJson('/submit', $this->newPage($this->site(false), ['page_title' => '']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('page_title');
        $this->assertDatabaseCount('change_requests', 0);
    }

    public function test_a_site_with_a_content_designer_takes_new_content_as_a_brief(): void
    {
        $this->postJson('/submit', $this->newPage($this->site(true)))
            ->assertStatus(422)
            ->assertJsonValidationErrors('site_id');
        $this->assertDatabaseCount('change_requests', 0);
    }

    public function test_the_request_page_shows_a_new_page_by_its_title_without_a_page_link(): void
    {
        $this->postJson('/submit', $this->newPage($this->site(false)))->assertSuccessful();
        $this->loginAsAdmin();

        $this->get(route('admin.requests.show', ChangeRequest::first()))
            ->assertOk()
            ->assertSee('Our podiatry clinic')
            ->assertDontSee('href="new-page"', false)
            ->assertDontSee('Open the page');
    }
}
