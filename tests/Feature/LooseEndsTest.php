<?php

namespace Tests\Feature;

use App\Http\Controllers\PublicSite\TrackingController;
use App\Mail\RequestStatusChanged;
use App\Models\ChangeRequest;
use App\Models\ChangeRequestApprover;
use App\Models\ChangeRequestStatusLog;
use App\Models\Site;
use App\Models\SitemapPage;
use App\Services\SitemapService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Places that still spoke the change lane's language to content, or let a
 * small failure cost more than it should: the tracking page, the bulk menu,
 * the brief's site choices, the suggestions list, the sitemap refresh and the
 * status email's progress bar.
 */
class LooseEndsTest extends TestCase
{
    private Site $site;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->site = Site::create(['name' => 'Podiatry', 'domain' => 'podiatry.test', 'is_active' => true]);
    }

    private function content(array $overrides = []): ChangeRequest
    {
        return ChangeRequest::create(array_merge([
            'reference' => 'CR-'.strtoupper(bin2hex(random_bytes(3))),
            'request_type' => 'content',
            'site_id' => $this->site->id,
            'page_url' => 'new-content',
            'cpt_slug' => 'content',
            'status' => 'scoped',
            'requester_name' => 'Priya Sharma',
            'requester_email' => 'priya@example.com',
            'content_type' => 'service_explainer',
            'public_title' => 'Your first podiatry appointment',
        ], $overrides));
    }

    private function change(array $overrides = []): ChangeRequest
    {
        return ChangeRequest::create(array_merge([
            'reference' => 'WCR-'.strtoupper(bin2hex(random_bytes(3))),
            'request_type' => 'change',
            'site_id' => $this->site->id,
            'page_url' => 'https://podiatry.test/contact',
            'page_title' => 'Contact us',
            'cpt_slug' => 'page',
            'status' => 'requested',
            'requester_name' => 'John Doe',
            'requester_email' => 'john@example.com',
        ], $overrides));
    }

    // Tracking page

    public function test_live_content_reads_as_live_on_the_tracking_page_with_where_it_went(): void
    {
        $cr = $this->content([
            'status' => 'done',
            'published_url' => 'https://podiatry.test/first-appointment',
            'published_title' => 'Your first appointment',
        ]);
        ChangeRequestStatusLog::create(['change_request_id' => $cr->id, 'old_status' => 'approved', 'new_status' => 'done']);

        $html = $this->get(TrackingController::signedUrl($cr))->assertOk()->getContent();

        $this->assertStringContainsString("It's live", html_entity_decode($html, ENT_QUOTES));
        $this->assertStringContainsString("Here's where it went", html_entity_decode($html, ENT_QUOTES));
        $this->assertStringContainsString('data-published-links', $html);
        $this->assertStringContainsString('href="https://podiatry.test/first-appointment"', $html);
        // Links appear once, in the explainer, not again in a card below.
        $this->assertStringNotContainsString('Where it went live', $html);

        $this->assertStringNotContainsString('Complete', $html);
        $this->assertStringNotContainsString('The changes you requested have been made', $html);
        // Badge and history both say Live; nothing says Done.
        $this->assertSame(2, preg_match_all('/>\s*Live\s*</', $html));
        $this->assertDoesNotMatchRegularExpression('/>\s*Done\s*</', $html);
    }

    public function test_live_content_without_a_recorded_address_still_reads_as_live(): void
    {
        $cr = $this->content(['status' => 'done']);

        $html = $this->get(TrackingController::signedUrl($cr))->assertOk()->getContent();

        $this->assertStringContainsString('Your content has been published.', $html);
        $this->assertStringNotContainsString("where it went", html_entity_decode($html, ENT_QUOTES));
    }

    public function test_content_shows_its_sites_once(): void
    {
        $one = $this->content();
        $html = $this->get(TrackingController::signedUrl($one))->getContent();
        $this->assertSame(1, substr_count($html, '<dt class="text-gray-500">Site</dt>'));
        $this->assertStringNotContainsString('<dt class="text-gray-500">Sites</dt>', $html);

        $two = $this->content();
        $two->additionalSites()->attach(Site::create(['name' => 'Main', 'domain' => 'main.test', 'is_active' => true])->id);
        $html = $this->get(TrackingController::signedUrl($two))->getContent();
        $this->assertSame(1, substr_count($html, '<dt class="text-gray-500">Sites</dt>'));
        $this->assertStringNotContainsString('<dt class="text-gray-500">Site</dt>', $html);
        $this->assertStringContainsString('Podiatry, Main', $html);
    }

    public function test_a_finished_change_still_reads_as_complete(): void
    {
        $cr = $this->change(['status' => 'done']);

        $html = $this->get(TrackingController::signedUrl($cr))->assertOk()->getContent();

        $this->assertStringContainsString('Complete', $html);
        $this->assertStringContainsString('The changes you requested have been made', html_entity_decode($html, ENT_QUOTES));
        $this->assertStringContainsString('<dt class="text-gray-500">Site</dt>', $html);
        $this->assertDoesNotMatchRegularExpression('/>\s*Live\s*</', $html);
    }

    // Bulk status

    private function bulk(array $ids, string $status)
    {
        $this->loginAsAdmin();

        return $this->postJson(route('admin.requests.bulk.status'), ['ids' => $ids, 'status' => $status]);
    }

    public function test_bulk_skips_name_the_status_in_each_rows_own_lane(): void
    {
        $content = $this->content(['status' => 'done']);
        $change = $this->change(['status' => 'done']);

        $reasons = collect($this->bulk([$content->id, $change->id], 'done')->assertOk()->json('skips'))
            ->pluck('reason', 'reference');

        $this->assertSame('already Live', $reasons[$content->reference]);
        $this->assertSame('already Done', $reasons[$change->reference]);
    }

    public function test_content_with_nobody_asked_is_skipped_as_needing_a_clinical_approver(): void
    {
        $content = $this->content(['status' => 'scheduled', 'draft_content' => 'Bring your shoes.']);

        $response = $this->bulk([$content->id], 'done')->assertOk()->assertJson(['updated' => 0, 'skipped' => 1]);

        $this->assertSame('needs a clinical approver', $response->json('skips.0.reason'));
        $this->assertStringNotContainsString('still waiting on approval', $response->json('message'));
    }

    public function test_content_with_an_approver_still_to_answer_says_so(): void
    {
        $content = $this->content(['status' => 'awaiting_approval', 'draft_content' => 'Bring your shoes.']);
        ChangeRequestApprover::create([
            'change_request_id' => $content->id, 'name' => 'Dr Ann', 'email' => 'ann@example.com',
            'status' => 'pending', 'token' => ChangeRequestApprover::generateToken(), 'requested_at' => now(),
        ]);

        $response = $this->bulk([$content->id], 'approved')->assertOk();

        $this->assertSame('waiting on 1 approver', $response->json('skips.0.reason'));
    }

    public function test_the_bulk_menu_knows_each_rows_lane_and_contents_name_for_done(): void
    {
        $content = $this->content();
        $change = $this->change();
        $this->loginAsAdmin();

        $html = $this->get(route('admin.requests.index'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/value="'.$content->id.'"[^>]*data-request-type="content"/', $html);
        $this->assertMatchesRegularExpression('/value="'.$change->id.'"[^>]*data-request-type="change"/', $html);
        $this->assertStringContainsString('data-bulk-status="done" data-label="Done" data-label-content="Live"', $html);
        // The confirm reads the button's current label, so it matches the menu.
        $this->assertStringContainsString('var label = btn.textContent.trim();', $html);
    }

    // Brief: main home is not an extra site

    public function test_the_brief_hides_the_main_home_from_also_appears_on(): void
    {
        $other = Site::create(['name' => 'Main', 'domain' => 'main.test', 'is_active' => true]);
        $cr = $this->content();
        $this->loginAsAdmin();

        $html = $this->get(route('admin.requests.brief.edit', $cr))->assertOk()->getContent();

        $this->assertMatchesRegularExpression(
            '/<label class="cursor-pointer"\s+hidden\s*>\s*<input[^>]*value="'.$this->site->id.'"[^>]*disabled/',
            $html
        );
        $this->assertDoesNotMatchRegularExpression(
            '/<input[^>]*name="additional_site_ids\[\]" value="'.$other->id.'"[^>]*disabled/',
            $html
        );
        // And it keeps up as the main home changes.
        $this->assertStringContainsString('data-also-appears', $html);
    }

    public function test_a_posted_main_home_is_ignored_as_an_additional_site_on_create(): void
    {
        $other = Site::create(['name' => 'Main', 'domain' => 'main.test', 'is_active' => true]);
        $this->loginAsAdmin();

        $this->post(route('admin.requests.content.store'), [
            'page_title' => 'Podiatry first appointment',
            'site_id' => $this->site->id,
            'additional_site_ids' => [$this->site->id, $other->id],
        ])->assertRedirect();

        $cr = ChangeRequest::where('page_title', 'Podiatry first appointment')->sole();
        $this->assertSame([$other->id], $cr->additionalSites->pluck('id')->all());
    }

    // Suggestions

    public function test_a_bad_address_returns_to_the_card_it_was_typed_into(): void
    {
        $this->content(['reference' => 'CR-LOWER']);

        $this->from(route('suggestions').'?page=2')
            ->post(route('suggestions.watch', 'CR-LOWER'), ['email' => 'nope'])
            ->assertRedirect(route('suggestions').'?page=2#suggestion-CR-LOWER')
            ->assertSessionHasErrors('email', null, 'watch');
    }

    public function test_the_confirmation_also_returns_to_its_card(): void
    {
        $this->content(['reference' => 'CR-LOWER']);

        $this->from(route('suggestions'))
            ->post(route('suggestions.watch', 'CR-LOWER'), ['email' => 'someone@example.com'])
            ->assertRedirect(route('suggestions').'#suggestion-CR-LOWER');
    }

    // Sitemap back-off

    private function failingSitemap(): void
    {
        $this->site->update(['sitemap_url' => 'https://podiatry.test/sitemap.xml']);
        Http::fake(['podiatry.test/*' => Http::response('', 500)]);
    }

    public function test_a_failed_refresh_backs_off_while_pages_are_held(): void
    {
        $this->failingSitemap();
        SitemapPage::create(['site_id' => $this->site->id, 'url' => 'https://podiatry.test/a', 'cpt_slug' => 'page', 'page_title' => 'A']);
        $service = app(SitemapService::class);

        $this->assertFalse($service->refresh($this->site)['success']);

        // A timestamp, never an object.
        $this->assertIsInt(Cache::get('sitemap_refresh_failed_'.$this->site->id));
        $this->assertFalse($service->needsRefresh($this->site->fresh()));

        $this->getJson(route('api.sitemap.status', $this->site))
            ->assertOk()
            ->assertJson(['has_data' => true, 'needs_refresh' => false]);

        // The public refresh does not try again, so nobody waits on it.
        Http::assertSentCount(1);
        $this->postJson(route('api.sitemap.refresh', $this->site))->assertOk()->assertJson(['skipped' => true]);
        Http::assertSentCount(1);

        $this->travel(SitemapService::FAILURE_BACKOFF_MINUTES + 1)->minutes();
        $this->assertTrue($service->needsRefresh($this->site->fresh()));
    }

    public function test_with_no_pages_held_a_failed_refresh_is_tried_again(): void
    {
        $this->failingSitemap();
        $service = app(SitemapService::class);

        $service->refresh($this->site);

        $this->assertTrue($service->needsRefresh($this->site->fresh()));
    }

    public function test_a_successful_refresh_clears_the_back_off(): void
    {
        Cache::put('sitemap_refresh_failed_'.$this->site->id, now()->timestamp, now()->addMinutes(15));
        $this->site->update(['sitemap_url' => 'https://podiatry.test/sitemap.xml']);
        Http::fake(['podiatry.test/*' => Http::response(
            '<?xml version="1.0"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><url><loc>https://podiatry.test/b</loc></url></urlset>'
        )]);

        $this->assertTrue(app(SitemapService::class)->refresh($this->site)['success']);

        $this->assertFalse(Cache::has('sitemap_refresh_failed_'.$this->site->id));
    }

    // Status email progress bar

    public function test_the_status_email_names_content_stages_as_the_admin_does(): void
    {
        $cr = $this->content(['status' => 'awaiting_approval', 'draft_content' => 'Bring your shoes.']);

        $html = (new RequestStatusChanged($cr, 'in_progress', 'awaiting_approval'))->render();

        foreach (['Suggested', 'Sized Up', 'Being Written', 'Awaiting Clinical Approval', 'Approved', 'Live'] as $label) {
            $this->assertStringContainsString('line-height:1.2;">'.$label.'</p>', $html);
        }
        $this->assertStringNotContainsString('Sized up', $html);
        $this->assertStringNotContainsString('line-height:1.2;">Approval</p>', $html);
    }
}
