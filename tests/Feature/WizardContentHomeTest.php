<?php

namespace Tests\Feature;

use App\Models\ChangeRequest;
use App\Models\Site;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * New content's main home is a real choice, its promise on step 2 matches what
 * step 4 asks, and the public options carry none of the team's internal tags.
 */
class WizardContentHomeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    public function test_step_4_offers_the_main_home_as_a_choice_of_active_sites(): void
    {
        Site::create(['name' => 'Community Health', 'domain' => 'community.example', 'is_active' => true]);
        Site::create(['name' => 'Sexual Health', 'domain' => 'sexualhealth.example', 'is_active' => true]);
        Site::create(['name' => 'Retired Site', 'domain' => 'retired.example', 'is_active' => false]);

        $html = $this->get('/')->assertSuccessful()->getContent();

        $this->assertMatchesRegularExpression('/<select id="contentHomeSite"/', $html);
        $this->assertStringContainsString('<label for="contentHomeSite"', $html);
        preg_match('/<select id="contentHomeSite".*?<\/select>/s', $html, $select);
        $this->assertStringContainsString('Sexual Health', $select[0]);
        $this->assertStringNotContainsString('Retired Site', $select[0]);
    }

    public function test_step_4_knows_which_websites_share_needs_so_a_need_starts_on_all_of_them(): void
    {
        \App\Support\ThemeContentTypes::apply(['needs']);
        \App\Models\CptType::where('slug', 'needs')->update(['content_kinds' => json_encode(['situation_support'])]);
        $group = \App\Models\SiteGroup::create(['name' => 'Child and family']);
        Site::create(['name' => 'Lancashire', 'domain' => 'lancs.example', 'is_active' => true, 'site_group_id' => $group->id]);
        Site::create(['name' => 'Community Health', 'domain' => 'community.example', 'is_active' => true]);

        $html = $this->get('/')->assertSuccessful()->getContent();

        $this->assertStringContainsString('data-group-id="'.$group->id.'" data-group-name="Child and family" data-group-type="needs"', $html);
        $this->assertStringContainsString('const KIND_TYPES = {"situation_support":"needs"}', $html);
        $this->assertStringContainsString('websites share their needs, so this goes on each of them', $html);
    }

    public function test_the_public_options_have_no_internal_tags_and_no_contradiction(): void
    {
        Site::create(['name' => 'Community Health', 'domain' => 'community.example', 'is_active' => true]);

        $html = $this->get('/')->assertSuccessful()->getContent();

        foreach (config('content-types') as $type) {
            if (! empty($type['tag'])) {
                $this->assertStringNotContainsString('<strong class="font-bold text-gray-700">'.$type['tag'].'</strong>', $html);
            }
        }
        $this->assertStringNotContainsString('choose a content type', $html);
        $this->assertStringNotContainsString('This is a new page', $html);
        $this->assertStringContainsString('Request a website change', $html);
        $this->assertStringContainsString('Submit request', $html);
        $this->assertStringNotContainsString('Submit Request', $html);
    }

    public function test_the_main_home_is_never_also_an_extra_site(): void
    {
        $home = Site::create(['name' => 'Community Health', 'domain' => 'community.example', 'is_active' => true]);
        $other = Site::create(['name' => 'Sexual Health', 'domain' => 'sexualhealth.example', 'is_active' => true]);

        $this->postJson('/submit', [
            'site_id' => $home->id,
            'page_url' => 'new-content',
            'cpt_slug' => 'content',
            'is_new_page' => true,
            'request_type' => 'content',
            'content_type' => array_key_first(config('content-types')),
            'content_brief' => [
                'achieve' => 'Fewer calls.',
                'audience' => ['patients'],
                'know_or_do' => 'What to bring.',
                'already_exists' => 'no',
            ],
            'additional_site_ids' => [$home->id, $other->id],
            'requester_name' => 'Jo Parent',
            'requester_email' => 'jo@example.com',
            'items' => [],
        ])->assertSuccessful();

        $this->assertSame([$other->id], ChangeRequest::firstOrFail()->additionalSites()->pluck('sites.id')->all());
    }
}
