<?php

namespace Tests\Feature;

use App\Models\SharedPage;
use App\Models\SharedPageLink;
use App\Models\Site;
use App\Models\SiteGroup;
use App\Models\SitemapPage;
use App\Services\SharedPageMatcher;
use Tests\TestCase;

/**
 * Which page on each website in a group is the same need. Built on the child
 * and family websites as they are: Lancashire and Warwickshire use the same
 * addresses, Surrey sometimes uses its own.
 */
class SharedPageMatcherTest extends TestCase
{
    private SiteGroup $group;

    private Site $surrey;

    private Site $lancs;

    private Site $warks;

    protected function setUp(): void
    {
        parent::setUp();

        $this->group = SiteGroup::create(['name' => 'Child and family']);
        $this->surrey = Site::create(['name' => 'Surrey', 'domain' => 'surrey.test', 'is_active' => true, 'site_group_id' => $this->group->id]);
        $this->lancs = Site::create(['name' => 'Lancashire', 'domain' => 'lancs.test', 'is_active' => true, 'site_group_id' => $this->group->id]);
        $this->warks = Site::create(['name' => 'Warwickshire', 'domain' => 'warks.test', 'is_active' => true, 'site_group_id' => $this->group->id]);
    }

    private function need(Site $site, string $slug, string $title): SitemapPage
    {
        return $this->listPage($site->id, "https://{$site->domain}/needs/{$slug}/", $title, 'needs');
    }

    public function test_the_same_address_on_two_websites_is_linked_as_one_need(): void
    {
        $this->need($this->surrey, 'sleep', 'Sleep');
        $this->need($this->lancs, 'sleep', 'Sleep');
        $this->need($this->warks, 'sleep', 'Sleep');
        $this->need($this->lancs, 'only-in-lancs', 'Only in Lancashire');

        $linked = app(SharedPageMatcher::class)->match($this->group);

        $this->assertSame(3, $linked);
        $this->assertSame(1, SharedPage::count());
        $this->assertSame(['/needs/sleep/'], SharedPageLink::pluck('path')->unique()->values()->all());
        // A need on one website only isn't shared, and that's fine.
        $this->assertNull(SharedPage::forPage($this->lancs->id, 'https://lancs.test/needs/only-in-lancs/'));
    }

    public function test_matching_again_links_a_website_that_gains_the_need(): void
    {
        $this->need($this->lancs, 'sleep', 'Sleep');
        $this->need($this->warks, 'sleep', 'Sleep');
        app(SharedPageMatcher::class)->match($this->group);

        $this->need($this->surrey, 'sleep', 'Sleep');
        $this->assertSame(1, app(SharedPageMatcher::class)->match($this->group));

        $this->assertSame(3, SharedPage::first()->links()->count());
    }

    public function test_a_different_address_is_suggested_by_title_and_linked_once_confirmed(): void
    {
        $this->need($this->lancs, 'help-with-daytime-wetting', 'Help with daytime wetting');
        $this->need($this->warks, 'help-with-daytime-wetting', 'Help with daytime wetting');
        $surreyPage = $this->need($this->surrey, 'daytime-wetting', 'Daytime wetting');
        $this->need($this->surrey, 'fussy-eating', 'Fussy eating');

        $matcher = app(SharedPageMatcher::class);
        $matcher->match($this->group);

        $unmatched = $matcher->unmatched($this->group);
        $row = $unmatched->firstWhere(fn ($r) => $r['page']->id === $surreyPage->id);
        $this->assertNotNull($row['suggestion']);
        $this->assertSame('Help with daytime wetting', $row['suggestion']['shared_page']->title);
        $this->assertNull($unmatched->firstWhere(fn ($r) => $r['page']->page_title === 'Fussy eating')['suggestion']);

        $matcher->linkToShared($row['suggestion']['shared_page'], $surreyPage);

        $shared = SharedPage::forPage($this->surrey->id, 'https://surrey.test/needs/daytime-wetting/');
        $this->assertSame(3, $shared->links()->count());
        $this->assertSame('person', $shared->links()->where('site_id', $this->surrey->id)->value('matched_by'));
        // And it stays linked when matching runs again.
        $matcher->match($this->group);
        $this->assertSame(3, $shared->fresh()->links()->count());
    }

    public function test_two_unlinked_pages_can_be_linked_to_each_other(): void
    {
        $a = $this->need($this->surrey, 'your-2-year-health-visitor-review', 'Your 2 year health visitor review');
        $b = $this->need($this->lancs, 'your-childs-2-year-development-review', "Your child's 2 year development review");

        $matcher = app(SharedPageMatcher::class);
        $row = $matcher->unmatched($this->group)->firstWhere(fn ($r) => $r['page']->id === $a->id);
        $this->assertSame($b->id, $row['suggestion']['page']->id);

        $shared = $matcher->linkPages($this->group, $a, $b);
        $this->assertSame(2, $shared->links()->count());
    }

    public function test_a_page_a_website_no_longer_lists_is_unlinked(): void
    {
        $this->need($this->lancs, 'sleep', 'Sleep');
        $this->need($this->warks, 'sleep', 'Sleep');
        $keep = $this->need($this->warks, 'other', 'Other');
        $gone = $this->need($this->surrey, 'sleep', 'Sleep');
        $this->need($this->surrey, 'something-else', 'Something else');
        app(SharedPageMatcher::class)->match($this->group);

        $gone->delete();
        app(SharedPageMatcher::class)->match($this->group);

        $this->assertSame([$this->lancs->id, $this->warks->id], SharedPage::first()->links()->orderBy('site_id')->pluck('site_id')->all());
    }

    public function test_a_website_whose_list_is_empty_keeps_its_links(): void
    {
        $this->need($this->lancs, 'sleep', 'Sleep');
        $warks = $this->need($this->warks, 'sleep', 'Sleep');
        app(SharedPageMatcher::class)->match($this->group);

        // A failed refresh, not a website with no needs.
        $warks->delete();
        app(SharedPageMatcher::class)->match($this->group);

        $this->assertSame(2, SharedPage::first()->links()->count());
    }

    public function test_a_website_leaving_the_group_takes_its_links_and_a_need_left_on_one_website_stops_being_shared(): void
    {
        $this->need($this->lancs, 'sleep', 'Sleep');
        $this->need($this->warks, 'sleep', 'Sleep');
        app(SharedPageMatcher::class)->match($this->group);

        $this->warks->update(['site_group_id' => null]);
        app(SharedPageMatcher::class)->match($this->group->fresh());

        $this->assertSame(0, SharedPage::count());
    }

    public function test_addresses_are_compared_however_they_were_written(): void
    {
        $this->assertSame('/needs/back-pain/', SharedPageLink::pathOf('https://x.test/needs/Back-Pain'));
        $this->assertSame('/needs/back-pain/', SharedPageLink::pathOf('/needs/back-pain/'));
        $this->assertSame('/', SharedPageLink::pathOf('https://x.test'));
    }
}
