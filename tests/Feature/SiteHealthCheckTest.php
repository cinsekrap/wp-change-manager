<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\SiteHealthCheck;
use App\Models\SitemapPage;
use App\Services\CertificateInspector;
use App\Services\SiteHealthService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SiteHealthCheckTest extends TestCase
{
    /** Pages that should answer with something other than a healthy page, by URL. */
    private array $pages = [];

    private ?Carbon $certificateExpiry = null;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            $page = $this->pages[$request->url()] ?? null;

            return is_callable($page) ? $page($request) : ($page ?? Http::response('<html><body>Fine</body></html>', 200));
        });

        // The certificate check opens a real socket, so it is never run here.
        $test = $this;
        $this->app->instance(CertificateInspector::class, new class($test) extends CertificateInspector {
            public function __construct(private SiteHealthCheckTest $test) {}

            public function expiresAt(string $host): ?Carbon
            {
                return $this->test->certificateExpiry();
            }
        });
    }

    public function certificateExpiry(): ?Carbon
    {
        return $this->certificateExpiry;
    }

    private function site(array $attributes = []): Site
    {
        return Site::create(array_merge(['name' => 'Example', 'domain' => 'example.test', 'is_active' => true], $attributes));
    }

    private function page(Site $site, string $url, string $type = 'page', ?string $title = null): SitemapPage
    {
        return SitemapPage::create(['site_id' => $site->id, 'url' => $url, 'cpt_slug' => $type, 'page_title' => $title ?? basename($url)]);
    }

    private function requestedUrls(int $skip = 0): array
    {
        return collect(Http::recorded())->slice($skip)->values()->map(fn ($pair) => $pair[0]->url())->all();
    }

    public function test_each_kind_of_failure_is_recognised_with_a_reason(): void
    {
        $this->pages = [
            'https://example.test/server-error' => Http::response('<html>Oops</html>', 500),
            'https://example.test/missing' => Http::response('Not here', 404),
            'https://example.test/blocked' => Http::response('Forbidden', 403),
            'https://example.test/critical' => Http::response('<p>There has been a critical error on this website.</p>', 200),
            'https://example.test/database' => Http::response('<h1>Error establishing a database connection</h1>', 500),
            'https://example.test/maintenance' => Http::response('Briefly unavailable for scheduled maintenance. Check back in a minute.', 503),
            'https://example.test/fatal' => Http::response('<br /><b>Fatal error</b>:  Uncaught Error: Call to undefined function get_field() in /home/site/wp-content/themes/theme/single-news.php:42', 200),
            'https://example.test/blank' => Http::response("  \n ", 200),
            'https://example.test/slow' => fn ($request) => Http::failedConnection('cURL error 28: Operation timed out after 15001 milliseconds')($request),
            'https://example.test/down' => fn ($request) => Http::failedConnection('cURL error 7: Failed to connect to example.test port 443')($request),
            'https://example.test/fine' => Http::response('<html><h2>Fatal error: what it means</h2> A page about how we handle them.</html>', 200),
        ];

        $pages = collect(array_keys($this->pages))->map(fn ($url) => ['url' => $url, 'title' => null])->all();
        $failures = collect(app(SiteHealthService::class)->probe($pages))->keyBy(fn ($f) => basename($f['url']));

        $this->assertSame(['server-error', 'missing', 'blocked', 'critical', 'database', 'maintenance', 'fatal', 'blank', 'slow', 'down'], $failures->keys()->all());

        $this->assertSame('Server error (HTTP 500)', $failures['server-error']['reason']);
        $this->assertSame(500, $failures['server-error']['status_code']);
        $this->assertSame('Page not found (HTTP 404)', $failures['missing']['reason']);
        $this->assertStringContainsString('firewall', $failures['blocked']['reason']);
        $this->assertStringContainsString('critical error', $failures['critical']['reason']);
        $this->assertSame(200, $failures['critical']['status_code']);
        $this->assertStringContainsString('database connection', $failures['database']['reason']);
        $this->assertStringContainsString('maintenance', $failures['maintenance']['reason']);
        $this->assertSame('Shows a PHP fatal error', $failures['fatal']['reason']);
        $this->assertSame('The page was blank', $failures['blank']['reason']);
        $this->assertSame('No response within 15 seconds', $failures['slow']['reason']);
        $this->assertNull($failures['slow']['status_code']);
        $this->assertSame('Could not connect', $failures['down']['reason']);
    }

    public function test_checks_say_who_they_are_in_plain_words(): void
    {
        app(SiteHealthService::class)->fullCheck($this->site());

        Http::assertSent(fn (Request $request) => $request->hasHeader('User-Agent', 'ACME Change site check'));
    }

    public function test_a_first_failure_makes_the_site_a_problem(): void
    {
        $site = $this->site();
        $this->page($site, 'https://example.test/news/story', 'news', 'Story');
        $this->pages['https://example.test/news/story'] = Http::response('There has been a critical error on this website.', 500);

        $check = app(SiteHealthService::class)->fullCheck($site);

        $site->refresh();
        $this->assertSame(Site::HEALTH_PROBLEM, $site->health_status);
        $this->assertSame(Site::HEALTH_PROBLEM, $check->status);
        $this->assertSame(SiteHealthCheck::KIND_FULL, $check->kind);
        $this->assertSame(2, $check->pages_checked);
        $this->assertNotNull($site->health_problem_since);
        $this->assertNotNull($site->health_full_checked_at);
        $this->assertSame('Story', $check->failures[0]['title']);
        $this->assertSame($check->checked_at->toIso8601String(), $check->failures[0]['first_seen']);
    }

    public function test_a_removed_sitemap_page_is_listed_as_not_found_not_failed(): void
    {
        $site = $this->site();
        $this->page($site, 'https://example.test/old-campaign', 'page', 'Old campaign');
        $this->pages['https://example.test/old-campaign'] = Http::response('Not found', 404);

        $check = app(SiteHealthService::class)->fullCheck($site);

        $site->refresh();
        $this->assertSame(Site::HEALTH_OK, $site->health_status);
        $this->assertSame([], $check->failures);
        $this->assertSame('missing_page', $check->warnings[0]['type']);
        $this->assertSame('Old campaign', $site->missingPages()[0]['title']);
    }

    public function test_the_homepage_returning_not_found_still_fails_the_site(): void
    {
        $site = $this->site();
        $this->pages[SiteHealthService::homepageUrl($site)] = Http::response('Not found', 404);

        app(SiteHealthService::class)->fullCheck($site);

        $site->refresh();
        $this->assertSame(Site::HEALTH_PROBLEM, $site->health_status);
        $this->assertSame([], $site->missingPages());
    }

    public function test_a_broken_page_that_is_later_removed_clears_the_site(): void
    {
        $site = $this->site();
        $this->page($site, 'https://example.test/news/story', 'news', 'Story');
        $this->pages['https://example.test/news/story'] = Http::response('There has been a critical error on this website.', 500);
        app(SiteHealthService::class)->fullCheck($site);

        $this->travel(61)->minutes();
        $this->pages['https://example.test/news/story'] = Http::response('Not found', 404);
        $check = app(SiteHealthService::class)->recheck($site->fresh());

        $this->assertSame(Site::HEALTH_OK, $site->fresh()->health_status);
        $this->assertSame('missing_page', $check->warnings[0]['type']);
    }

    public function test_pages_not_found_show_on_the_sites_list_and_health_page(): void
    {
        $site = $this->site();
        $this->page($site, 'https://example.test/old-campaign', 'page', 'Old campaign');
        $this->pages['https://example.test/old-campaign'] = Http::response('Not found', 404);
        app(SiteHealthService::class)->fullCheck($site);

        $this->loginAsAdmin();

        $this->get(route('admin.sites.index'))->assertOk()->assertSee('1 page not found');
        $this->get(route('admin.sites.health', $site))->assertOk()
            ->assertSee('Pages not found')
            ->assertSee('Old campaign')
            ->assertSee("They don't count against the site's health", false);
    }

    public function test_a_page_failing_again_on_the_hourly_recheck_makes_the_site_failing(): void
    {
        $site = $this->site();
        $this->page($site, 'https://example.test/news/story', 'news');
        $this->page($site, 'https://example.test/about', 'page');
        $this->pages['https://example.test/news/story'] = Http::response('Oops', 500);

        $this->artisan('sites:health-check')->assertSuccessful();
        $firstSeen = $site->fresh()->latestHealthCheck->failures[0]['first_seen'];
        $since = $site->fresh()->health_problem_since;

        $this->travel(56)->minutes();
        $before = count(Http::recorded());

        $this->artisan('sites:health-check')->assertSuccessful();

        $site->refresh();
        $check = $site->latestHealthCheck;
        $this->assertSame(SiteHealthCheck::KIND_RECHECK, $check->kind);
        $this->assertSame(Site::HEALTH_FAILING, $site->health_status);
        $this->assertSame(['https://example.test/news/story'], $this->requestedUrls($before), 'only the failed page is re-checked');
        $this->assertSame($firstSeen, $check->failures[0]['first_seen']);
        $this->assertTrue($since->equalTo($site->health_problem_since));
    }

    public function test_a_passing_recheck_puts_the_site_back_to_ok(): void
    {
        $site = $this->site();
        $this->page($site, 'https://example.test/news/story', 'news');
        $this->pages['https://example.test/news/story'] = Http::response('Oops', 500);
        $this->artisan('sites:health-check');

        $this->travel(2)->hours();
        $this->artisan('sites:health-check');
        $this->assertSame(Site::HEALTH_FAILING, $site->fresh()->health_status);

        unset($this->pages['https://example.test/news/story']);
        $this->travel(1)->hours();
        $this->artisan('sites:health-check');

        $site->refresh();
        $this->assertSame(Site::HEALTH_OK, $site->health_status);
        $this->assertNull($site->health_problem_since);
        $this->assertSame([], $site->latestHealthCheck->failures);
        $this->assertSame(3, $site->healthChecks()->count());
    }

    public function test_the_daily_sweep_only_takes_sites_not_fully_checked_in_the_last_day(): void
    {
        $recent = $this->site(['name' => 'Recent', 'domain' => 'recent.test']);
        $recent->forceFill(['health_status' => 'ok', 'health_checked_at' => now()->subHours(22), 'health_full_checked_at' => now()->subHours(22)])->save();
        $stale = $this->site(['name' => 'Stale', 'domain' => 'stale.test']);
        $stale->forceFill(['health_status' => 'ok', 'health_checked_at' => now()->subHours(24), 'health_full_checked_at' => now()->subHours(24)])->save();
        $never = $this->site(['name' => 'Never', 'domain' => 'never.test']);
        $inactive = $this->site(['name' => 'Off', 'domain' => 'off.test', 'is_active' => false]);

        $this->artisan('sites:health-check')->assertSuccessful();

        $this->assertSame(0, $recent->healthChecks()->count());
        $this->assertSame(1, $stale->healthChecks()->count());
        $this->assertSame(1, $never->healthChecks()->count());
        $this->assertSame(0, $inactive->healthChecks()->count());
        $this->assertEqualsCanonicalizing(['https://stale.test/', 'https://never.test/'], $this->requestedUrls());
    }

    public function test_failed_pages_wait_about_an_hour_before_their_recheck(): void
    {
        $site = $this->site();
        $this->page($site, 'https://example.test/news/story', 'news');
        $this->page($site, 'https://example.test/about');
        $this->pages['https://example.test/news/story'] = Http::response('Oops', 500);
        $this->artisan('sites:health-check');

        $this->travel(30)->minutes();
        $this->artisan('sites:health-check');
        $this->assertSame(1, $site->healthChecks()->count(), 'too soon to look again');

        $this->travel(25)->minutes();
        $this->artisan('sites:health-check');
        $this->assertSame(2, $site->healthChecks()->count());
        $this->assertSame(1, $site->fresh()->latestHealthCheck->pages_checked);
    }

    public function test_a_full_check_always_includes_the_pages_failing_now(): void
    {
        $site = $this->site();
        $broken = $this->page($site, 'https://example.test/news/broken', 'news');
        foreach (range(1, 5) as $i) {
            $this->page($site, "https://example.test/news/story-{$i}", 'news');
        }
        $this->pages['https://example.test/news/broken'] = Http::response('Oops', 500);

        app(SiteHealthService::class)->fullCheck($site);
        $this->assertSame(Site::HEALTH_PROBLEM, $site->fresh()->health_status);

        // Tomorrow's sample moves on to other news pages; the broken one must
        // still be looked at, or the site would be cleared without a fix.
        $this->travel(1)->days();
        $site = $site->fresh();
        $urls = array_column(app(SiteHealthService::class)->pagesForFullCheck($site), 'url');

        $this->assertContains($broken->url, $urls);
    }

    public function test_the_sample_takes_a_few_of_each_type_least_recently_checked_first(): void
    {
        $site = $this->site();
        $old = [];
        foreach (range(1, 5) as $i) {
            $page = $this->page($site, "https://example.test/news/story-{$i}", 'news');
            if ($i <= 2) {
                $page->forceFill(['health_checked_at' => now()->subDay()])->save();
                $old[] = $page->url;
            }
        }
        foreach (range(1, 4) as $i) {
            $this->page($site, "https://example.test/service-{$i}", 'page');
        }

        $urls = array_column(app(SiteHealthService::class)->pagesForFullCheck($site), 'url');

        $this->assertSame('https://example.test/', $urls[0]);
        $news = array_values(array_filter($urls, fn ($u) => str_contains($u, '/news/')));
        $this->assertSame(['https://example.test/news/story-3', 'https://example.test/news/story-4', 'https://example.test/news/story-5'], $news);
        $this->assertCount(3, array_filter($urls, fn ($u) => str_contains($u, '/service-')));

        // Checking marks the pages, so the next sample moves on.
        app(SiteHealthService::class)->fullCheck($site);
        $this->travel(1)->days();
        $next = array_column(app(SiteHealthService::class)->pagesForFullCheck($site->fresh()), 'url');
        $this->assertContains($old[0], $next);
        $this->assertContains($old[1], $next);
    }

    public function test_the_sample_is_capped_per_site(): void
    {
        $site = $this->site();
        foreach (range(1, 10) as $type) {
            foreach (range(1, 4) as $i) {
                $this->page($site, "https://example.test/type{$type}/page-{$i}", "type{$type}");
            }
        }

        $pages = app(SiteHealthService::class)->pagesForFullCheck($site);

        $this->assertCount(SiteHealthService::MAX_PAGES, $pages);
    }

    public function test_relative_sitemap_addresses_are_checked_on_the_sites_domain(): void
    {
        $site = $this->site();
        $this->page($site, '/news/relative-story', 'news');
        $this->page($site, 'about-us', 'page');

        app(SiteHealthService::class)->fullCheck($site);

        $this->assertEqualsCanonicalizing(
            ['https://example.test/', 'https://example.test/news/relative-story', 'https://example.test/about-us'],
            $this->requestedUrls(),
        );
    }

    public function test_the_homepage_is_not_checked_twice_when_the_sitemap_lists_it(): void
    {
        $site = $this->site();
        $this->page($site, 'https://example.test', 'page', 'Home');

        $this->assertCount(1, app(SiteHealthService::class)->pagesForFullCheck($site));
    }

    public function test_a_certificate_close_to_expiry_is_a_warning_not_a_failure(): void
    {
        $this->certificateExpiry = now()->addDays(5);
        $site = $this->site();

        $check = app(SiteHealthService::class)->fullCheck($site);

        $site->refresh();
        $this->assertSame(Site::HEALTH_OK, $site->health_status);
        $this->assertTrue($site->sslExpiresSoon());
        $this->assertSame('ssl', $check->warnings[0]['type']);
    }

    public function test_an_unreadable_certificate_is_skipped(): void
    {
        $this->certificateExpiry = null;
        $site = $this->site();

        $check = app(SiteHealthService::class)->fullCheck($site);

        $this->assertSame([], $check->warnings);
        $this->assertNull($site->fresh()->ssl_expires_at);
        $this->assertSame(Site::HEALTH_OK, $site->fresh()->health_status);
    }

    public function test_checks_older_than_ninety_days_are_pruned(): void
    {
        $site = $this->site();
        $site->forceFill(['health_status' => 'ok', 'health_checked_at' => now(), 'health_full_checked_at' => now()])->save();
        $old = $site->healthChecks()->create(['kind' => 'full', 'checked_at' => now()->subDays(91), 'status' => 'ok']);
        $kept = $site->healthChecks()->create(['kind' => 'full', 'checked_at' => now()->subDays(89), 'status' => 'ok']);

        $this->artisan('sites:health-check')->assertSuccessful();

        $this->assertModelMissing($old);
        $this->assertModelExists($kept);
    }

    public function test_one_site_can_be_checked_on_demand(): void
    {
        $site = $this->site();
        $site->forceFill(['health_status' => 'ok', 'health_checked_at' => now(), 'health_full_checked_at' => now()])->save();
        $this->site(['name' => 'Other', 'domain' => 'other.test']);

        $this->artisan('sites:health-check', ['--site' => 'example.test'])->assertSuccessful();

        $this->assertSame(1, $site->healthChecks()->count());
        $this->assertSame(['https://example.test/'], $this->requestedUrls());

        $this->artisan('sites:health-check', ['--site' => 'nowhere.test'])->assertFailed();
    }

    public function test_trouble_reads_as_spells_newest_first(): void
    {
        $site = $this->site();
        $at = Carbon::parse('2026-12-01 07:00', 'Europe/London');
        $row = fn (string $status, Carbon $when, array $urls = []) => $site->healthChecks()->create([
            'kind' => 'full', 'checked_at' => $when, 'status' => $status,
            'failures' => array_map(fn ($u) => ['url' => $u, 'title' => null, 'reason' => 'Server error (HTTP 500)', 'status_code' => 500], $urls),
        ]);

        $row('ok', $at->copy()->subDay());
        $row('problem', $at, ['https://example.test/a']);
        $row('failing', $at->copy()->addHour(), ['https://example.test/a', 'https://example.test/b']);
        $row('ok', $at->copy()->addDay()->addHours(2));
        $row('problem', $at->copy()->addDays(3), ['https://example.test/c']);

        $spells = SiteHealthService::spells($site->healthChecks()->orderBy('checked_at')->get());

        $this->assertCount(2, $spells);
        $this->assertSame('problem', $spells[0]['status']);
        $this->assertNull($spells[0]['ended_at']);
        $this->assertSame('failing', $spells[1]['status']);
        $this->assertSame(2, $spells[1]['pages']);
        $this->assertTrue($spells[1]['ended_at']->equalTo($at->copy()->addDay()->addHours(2)));
    }
}
