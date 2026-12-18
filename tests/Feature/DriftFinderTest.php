<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\SiteGroup;
use App\Models\WordpressPageValue;
use App\Services\DriftFinder;
use App\Services\SharedPageMatcher;
use App\Support\ThemeContentTypes;
use Tests\TestCase;

/**
 * Shared sections that say different things on different websites. A need
 * missing from a website isn't a difference.
 */
class DriftFinderTest extends TestCase
{
    private SiteGroup $group;

    /** @var array<string, Site> */
    private array $sites = [];

    protected function setUp(): void
    {
        parent::setUp();
        ThemeContentTypes::apply(['needs']);
        $this->group = SiteGroup::create(['name' => 'Child and family']);
        foreach (['lancs' => 'Lancashire', 'warks' => 'Warwickshire', 'surrey' => 'Surrey'] as $code => $name) {
            $this->sites[$code] = Site::create(['name' => $name, 'domain' => "$code.test", 'is_active' => true, 'site_group_id' => $this->group->id]);
            $this->listPage($this->sites[$code]->id, "https://$code.test/needs/sleep/", 'Sleep', 'needs');
        }
        $this->listPage($this->sites['lancs']->id, 'https://lancs.test/needs/biting/', 'Biting', 'needs');
        app(SharedPageMatcher::class)->match($this->group);
    }

    private function sent(string $code, array $fields): void
    {
        WordpressPageValue::create([
            'site_id' => $this->sites[$code]->id, 'path' => '/needs/sleep/', 'path_hash' => WordpressPageValue::hashOf('/needs/sleep/'),
            'post_id' => 1, 'post_type' => 'needs', 'fields' => $fields,
        ]);
    }

    private function intro(string $text, array $more = []): array
    {
        return ['field_6981dafec618c' => $text] + $more;
    }

    public function test_a_shared_section_that_differs_is_listed_with_who_says_what(): void
    {
        $this->sent('lancs', $this->intro('Sleep matters.'));
        $this->sent('warks', $this->intro("Sleep  matters.\n"));
        $this->sent('surrey', $this->intro('Sleep really matters.'));

        $drift = app(DriftFinder::class)->find($this->group);

        $this->assertSame(1, $drift['compared'], 'a need on one website is not compared');
        $this->assertCount(1, $drift['differences']);
        $difference = $drift['differences'][0];
        $this->assertSame('Introduction', $difference['section']);
        $this->assertSame(['Lancashire', 'Warwickshire'], $difference['versions'][0]['sites'], 'spacing is not a difference');
        $this->assertSame(['Surrey'], $difference['versions'][1]['sites']);
    }

    public function test_local_sections_and_websites_without_the_connector_are_left_out(): void
    {
        $local = ['field_69830f2e54db1' => ['field_6aad09c3c843d' => [['field_6aad09c3c843e' => 'Lancs only']]]];
        $this->sent('lancs', $this->intro('Same.', $local));
        $this->sent('warks', $this->intro('Same.'));

        $drift = app(DriftFinder::class)->find($this->group);

        $this->assertCount(0, $drift['differences']);
        $this->assertSame(['Surrey'], $drift['waiting']->all());
    }

    public function test_a_difference_marked_as_intended_stays_hidden_until_the_wording_changes(): void
    {
        $this->sent('lancs', $this->intro('Sleep matters.'));
        $this->sent('warks', $this->intro('Sleep really matters.'));
        $this->loginAsAdmin(['role' => 'editor']);
        $difference = app(DriftFinder::class)->find($this->group)['differences'][0];

        $this->post(route('admin.site-groups.intended', $this->group), [
            'shared_page_id' => $difference['shared']->id, 'section' => 'Introduction', 'fingerprint' => $difference['fingerprint'],
        ])->assertRedirect();

        $drift = app(DriftFinder::class)->find($this->group);
        $this->assertCount(0, $drift['differences']);
        $this->assertCount(1, $drift['intended']);

        WordpressPageValue::where('site_id', $this->sites['warks']->id)->update(['fields' => json_encode($this->intro('Sleep is important.'))]);
        $this->assertCount(1, app(DriftFinder::class)->find($this->group)['differences'], 'new wording shows again');
    }

    public function test_the_group_page_shows_the_differences(): void
    {
        $this->sent('lancs', $this->intro('Sleep matters.'));
        $this->sent('warks', $this->intro('Sleep really matters.'));
        $this->loginAsAdmin(['role' => 'editor']);

        $this->get(route('admin.site-groups.show', $this->group))->assertOk()
            ->assertSee('Differences between websites (1)')
            ->assertSee('Mark as intended')
            ->assertSee('Not sent any wording yet, so not compared: Surrey.');
    }
}
