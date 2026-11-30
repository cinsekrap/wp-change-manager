<?php

namespace Tests\Feature;

use App\Http\Controllers\PublicSite\SubmissionController;
use App\Models\ChangeRequest;
use App\Models\Setting;
use App\Models\Site;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * When the page isn't in the site's list, the requester pastes its address.
 * It must be on the chosen site, and has no title of its own.
 */
class WizardPageNotListedTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function site(string $domain = 'community.example'): Site
    {
        return Site::create(['name' => 'Community Health', 'domain' => $domain, 'is_active' => true]);
    }

    private function payload(Site $site, string $url, array $overrides = []): array
    {
        return array_merge([
            'site_id' => $site->id,
            'page_url' => $url,
            'page_title' => 'Something the browser made up',
            'page_entered' => true,
            'cpt_slug' => 'page',
            'requester_name' => 'Sam Carer',
            'requester_email' => 'sam@example.com',
            'items' => [['action_type' => 'add', 'description' => 'Add the Saturday clinic.']],
        ], $overrides);
    }

    public function test_a_pasted_address_on_the_site_is_stored_as_the_page_without_a_title(): void
    {
        $site = $this->site();

        $this->postJson('/submit', $this->payload($site, 'https://community.example/clinics/saturday'))->assertSuccessful();

        $request = ChangeRequest::firstOrFail();
        $this->assertSame('https://community.example/clinics/saturday', $request->page_url);
        $this->assertNull($request->page_title);
    }

    public function test_a_subdomain_of_the_site_is_accepted(): void
    {
        $site = $this->site();

        $this->postJson('/submit', $this->payload($site, 'http://www.community.example/a-page'))->assertSuccessful();
    }

    public function test_an_address_on_another_site_is_refused(): void
    {
        $site = $this->site();

        foreach ([
            'https://elsewhere.example/page',
            'https://community.example.evil.test/page',
            'https://notcommunity.example/page',
            'ftp://community.example/page',
        ] as $url) {
            $this->postJson('/submit', $this->payload($site, $url))
                ->assertStatus(422)
                ->assertJsonValidationErrors('page_url');
        }

        $this->assertSame(0, ChangeRequest::count());
    }

    public function test_the_domain_check_matches_how_sites_are_recorded(): void
    {
        $this->assertTrue(SubmissionController::isOnSite('https://example.org/x', 'www.example.org'));
        $this->assertTrue(SubmissionController::isOnSite('https://news.example.org/x', 'example.org'));
        $this->assertTrue(SubmissionController::isOnSite('HTTPS://EXAMPLE.ORG/x', 'example.org'));
        $this->assertFalse(SubmissionController::isOnSite('https://badexample.org/x', 'example.org'));
        $this->assertFalse(SubmissionController::isOnSite('/relative/path', 'example.org'));
        $this->assertFalse(SubmissionController::isOnSite('javascript:alert(1)', 'example.org'));
    }

    public function test_pages_chosen_from_the_list_are_unaffected(): void
    {
        $site = $this->site();

        $this->postJson('/submit', $this->payload($site, '/opening-times', ['page_entered' => false, 'page_title' => 'Opening times']))
            ->assertSuccessful();

        $this->assertSame('Opening times', ChangeRequest::firstOrFail()->page_title);
    }

    public function test_the_wizard_offers_the_paste_route_and_the_team_address(): void
    {
        $this->site();
        Setting::set('new_request_alert_email', 'webteam@example.org');

        $this->get('/')->assertSuccessful()
            ->assertSee("Can't find it? Paste the page address", false)
            ->assertSee('id="pageUrlInput"', false)
            ->assertSee('mailto:webteam@example.org', false);
    }

    public function test_without_a_team_address_the_wizard_still_says_who_to_contact(): void
    {
        $this->site();

        $this->get('/')->assertSuccessful()
            ->assertSee('Contact the web team.')
            ->assertDontSee('mailto:', false);
    }
}
