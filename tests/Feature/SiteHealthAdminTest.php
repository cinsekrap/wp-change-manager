<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Services\CertificateInspector;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SiteHealthAdminTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->app->instance(CertificateInspector::class, new class extends CertificateInspector {
            public function expiresAt(string $host): ?Carbon
            {
                return null;
            }
        });
    }

    private function site(string $name, ?string $status = null, array $extra = []): Site
    {
        $site = Site::create(['name' => $name, 'domain' => strtolower($name).'.test', 'is_active' => true]);
        $site->forceFill(array_merge([
            'health_status' => $status,
            'health_checked_at' => $status ? now()->subHours(3) : null,
            'health_full_checked_at' => $status ? now()->subHours(3) : null,
            'health_problem_since' => in_array($status, ['problem', 'failing'], true) ? now()->subHours(5) : null,
        ], $extra))->save();

        return $site;
    }

    private function failingCheck(Site $site, string $status = 'failing'): void
    {
        $site->healthChecks()->create([
            'kind' => 'full',
            'checked_at' => now()->subHours(5),
            'status' => 'problem',
            'pages_checked' => 8,
            'failures' => [['url' => "https://{$site->domain}/news/story", 'title' => 'Story', 'reason' => 'Server error (HTTP 500)', 'status_code' => 500, 'first_seen' => now()->subHours(5)->toIso8601String()]],
        ]);
        $site->healthChecks()->create([
            'kind' => 'recheck',
            'checked_at' => now()->subHours(3),
            'status' => $status,
            'pages_checked' => 1,
            'failures' => [['url' => "https://{$site->domain}/news/story", 'title' => 'Story', 'reason' => 'Shows the WordPress "critical error" message', 'status_code' => 500, 'first_seen' => now()->subHours(5)->toIso8601String()]],
        ]);
    }

    public function test_the_sites_list_shows_each_sites_health(): void
    {
        $this->loginAsAdmin(['role' => 'editor']);
        $this->site('Alpha', 'ok');
        $this->site('Bravo', 'problem');
        $this->site('Charlie', 'failing');
        $this->site('Delta');
        $this->site('Echo', 'ok', ['ssl_expires_at' => now()->addDays(6)]);

        $this->get(route('admin.sites.index'))
            ->assertOk()
            ->assertSeeInOrder(['Alpha', 'OK', 'checked 3 hours ago'])
            ->assertSeeInOrder(['Bravo', 'Problem'])
            ->assertSeeInOrder(['Charlie', 'Failing'])
            ->assertSeeInOrder(['Delta', 'Not checked yet'])
            ->assertSeeInOrder(['Echo', 'SSL expires'])
            ->assertSee(route('admin.sites.health', Site::where('name', 'Bravo')->first()));
    }

    public function test_the_health_page_shows_failing_pages_and_spells_of_trouble(): void
    {
        $this->loginAsAdmin(['role' => 'editor']);
        $site = $this->site('Bravo', 'failing', ['ssl_expires_at' => now()->addDays(60)]);
        $this->failingCheck($site);

        // An earlier spell that has ended.
        $start = Carbon::parse('2026-11-10 07:00', 'Europe/London');
        $site->healthChecks()->create(['kind' => 'full', 'checked_at' => $start, 'status' => 'problem', 'failures' => [['url' => 'https://bravo.test/a', 'title' => null, 'reason' => 'Page not found (HTTP 404)', 'status_code' => 404]]]);
        $site->healthChecks()->create(['kind' => 'recheck', 'checked_at' => $start->copy()->addHour(), 'status' => 'ok', 'failures' => []]);

        $this->get(route('admin.sites.health', $site))
            ->assertOk()
            ->assertSee('Bravo health')
            ->assertSee('Failing')
            ->assertSee('Story')
            ->assertSee('https://bravo.test/news/story')
            ->assertSee('Shows the WordPress &quot;critical error&quot; message', false)
            ->assertSee('(HTTP 500)')
            ->assertSee('first seen')
            ->assertSee('Expires')
            ->assertSee('Problem')
            ->assertSee('from Tue 10 Nov 07:00 to Tue 10 Nov 08:00')
            ->assertSee('still going')
            ->assertSee('Check now');
    }

    public function test_a_site_never_checked_says_so(): void
    {
        $this->loginAsAdmin();
        $site = $this->site('Delta');

        $this->get(route('admin.sites.health', $site))
            ->assertOk()
            ->assertSee('Not checked yet')
            ->assertSee('Not yet.');
    }

    public function test_check_now_runs_the_full_check_and_reports_back(): void
    {
        $this->loginAsAdmin(['role' => 'editor']);
        $site = $this->site('Bravo');
        Http::fake(['https://bravo.test/' => Http::response('There has been a critical error on this website.', 500)]);

        $this->post(route('admin.sites.health.check', $site))
            ->assertRedirect(route('admin.sites.health', $site))
            ->assertSessionHas('error', 'Checked 1 page on Bravo: 1 failed.');

        $this->assertSame(Site::HEALTH_PROBLEM, $site->fresh()->health_status);
        $this->assertSame(1, $site->healthChecks()->count());
    }

    public function test_check_now_reports_a_clean_check(): void
    {
        $this->loginAsAdmin();
        $site = $this->site('Alpha');
        Http::fake(['https://alpha.test/' => Http::response('<html>Hello</html>', 200)]);

        $this->post(route('admin.sites.health.check', $site))
            ->assertSessionHas('success', 'Checked 1 page on Alpha: all loaded.');

        $this->assertSame(Site::HEALTH_OK, $site->fresh()->health_status);
    }

    public function test_site_health_is_for_signed_in_admins_only(): void
    {
        $site = $this->site('Alpha', 'ok');

        $this->get(route('admin.sites.health', $site))->assertRedirect();
        $this->post(route('admin.sites.health.check', $site))->assertRedirect();
        $this->assertSame(0, $site->healthChecks()->count());
    }

    public function test_the_dashboard_lists_sites_in_trouble_at_the_top_of_needs_attention(): void
    {
        $this->loginAsAdmin();
        $this->site('Alpha', 'ok');
        $this->failingCheck($bravo = $this->site('Bravo', 'problem'), 'problem');
        $this->failingCheck($this->site('Charlie', 'failing'));
        $this->failingCheck($this->site('Off', 'failing', ['is_active' => false]));

        $html = $this->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Site health')
            // Failing first; each site's state sits after its name.
            ->assertSeeInOrder(['Needs attention', 'Site health', 'Charlie', 'Failing', 'Bravo', 'Problem'])
            ->assertSee(route('admin.sites.health', $bravo))
            ->assertDontSee('Nothing needs attention right now.')
            ->getContent();

        $this->assertStringNotContainsString('>Off<', $html, 'inactive sites are not checked, so they are not listed');
        $this->assertStringNotContainsString('>Alpha<', $html);
    }

    public function test_the_dashboard_adds_nothing_when_every_site_is_ok(): void
    {
        $this->loginAsAdmin();
        $this->site('Alpha', 'ok');
        $this->site('Delta');

        $this->get(route('admin.dashboard'))
            ->assertOk()
            ->assertDontSee('data-site-health', false)
            ->assertSee('Nothing needs attention right now.');
    }
}
