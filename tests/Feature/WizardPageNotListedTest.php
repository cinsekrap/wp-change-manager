<?php

namespace Tests\Feature;

use App\Http\Controllers\PublicSite\SubmissionController;
use App\Models\ChangeRequest;
use App\Models\Setting;
use App\Models\Site;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * A change is to a page in the site's list, and nothing else. Pasting an
 * address for a page the list missed was removed: people used it to send the
 * wrong page, or a document of changes in place of the request.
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
            'cpt_slug' => 'page',
            'requester_name' => 'Sam Carer',
            'requester_email' => 'sam@example.com',
            'items' => [['action_type' => 'add', 'description' => 'Add the Saturday clinic.']],
        ], $overrides);
    }

    public function test_a_page_that_is_not_in_the_list_is_refused(): void
    {
        $site = $this->site();

        foreach ([
            'https://community.example/clinics/saturday',
            'https://elsewhere.example/page',
        ] as $url) {
            $this->postJson('/submit', $this->payload($site, $url))
                ->assertStatus(422)
                ->assertJsonValidationErrors('page_url');
        }

        $this->assertSame(0, ChangeRequest::count());
    }

    public function test_the_old_pasted_flag_gets_nothing_through(): void
    {
        $site = $this->site();

        $this->postJson('/submit', $this->payload($site, 'https://community.example/clinics/saturday', ['page_entered' => true]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('page_url');
    }

    public function test_a_page_listed_for_another_site_is_refused(): void
    {
        $site = $this->site();
        $other = $this->site('other.example');
        $this->listPage($other->id, 'https://other.example/page', 'Other page');

        $this->postJson('/submit', $this->payload($site, 'https://other.example/page'))
            ->assertStatus(422)
            ->assertJsonValidationErrors('page_url');
    }

    public function test_a_listed_page_takes_its_title_and_type_from_the_list(): void
    {
        $site = $this->site();
        $this->listPage($site->id, 'https://community.example/opening-times', 'Opening times', 'services');

        $this->postJson('/submit', $this->payload($site, 'https://community.example/opening-times'))->assertSuccessful();

        $request = ChangeRequest::firstOrFail();
        $this->assertSame('Opening times', $request->page_title);
        $this->assertSame('services', $request->cpt_slug);
    }

    /** Still how a fault report or idea checks the page it names. */
    public function test_the_domain_check_matches_how_sites_are_recorded(): void
    {
        $this->assertTrue(SubmissionController::isOnSite('https://example.org/x', 'www.example.org'));
        $this->assertTrue(SubmissionController::isOnSite('https://news.example.org/x', 'example.org'));
        $this->assertTrue(SubmissionController::isOnSite('HTTPS://EXAMPLE.ORG/x', 'example.org'));
        $this->assertFalse(SubmissionController::isOnSite('https://badexample.org/x', 'example.org'));
        $this->assertFalse(SubmissionController::isOnSite('/relative/path', 'example.org'));
        $this->assertFalse(SubmissionController::isOnSite('javascript:alert(1)', 'example.org'));
    }

    public function test_the_wizard_has_no_paste_route(): void
    {
        $this->site();

        $this->get('/')->assertSuccessful()
            ->assertDontSee('Paste the page address')
            ->assertDontSee('id="pageUrlInput"', false);
    }

    public function test_the_internal_alert_inbox_is_never_published(): void
    {
        $this->site();
        Setting::set('new_request_alert_email', 'webteam@example.org');

        $this->get('/')->assertSuccessful()
            ->assertDontSee('webteam@example.org', false);
    }
}
