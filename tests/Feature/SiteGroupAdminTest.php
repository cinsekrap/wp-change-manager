<?php

namespace Tests\Feature;

use App\Models\CptType;
use App\Models\SharedPage;
use App\Models\Site;
use App\Models\SiteGroup;
use App\Support\ThemeContentTypes;
use Tests\TestCase;

class SiteGroupAdminTest extends TestCase
{
    private Site $a;

    private Site $b;

    protected function setUp(): void
    {
        parent::setUp();
        ThemeContentTypes::apply(['needs']);
        $this->a = Site::create(['name' => 'Lancashire', 'domain' => 'lancs.test', 'is_active' => true]);
        $this->b = Site::create(['name' => 'Surrey', 'domain' => 'surrey.test', 'is_active' => true]);
        $this->listPage($this->a->id, 'https://lancs.test/needs/sleep/', 'Sleep', 'needs');
        $this->listPage($this->b->id, 'https://surrey.test/needs/sleep/', 'Sleep', 'needs');
    }

    public function test_the_needs_type_has_the_theme_links_as_separate_sections(): void
    {
        $names = collect(CptType::where('slug', 'needs')->first()->form_config['content_areas'])->pluck('name');

        $this->assertNotContains('Related services, events and guides', $names);
        foreach (['Self-help guides', 'Events', 'Related needs', 'Services that can help', 'Areas covered', 'Local useful links'] as $name) {
            $this->assertContains($name, $names);
        }
    }

    public function test_creating_a_group_links_needs_by_address_and_uses_nics_local_sections(): void
    {
        $this->loginAsAdmin(['role' => 'editor']);

        $this->post(route('admin.site-groups.store'), [
            'name' => 'Child and family',
            'site_ids' => [$this->a->id, $this->b->id],
            'local_sections' => SiteGroup::DEFAULT_LOCAL_SECTIONS,
            'default_approvers' => [['name' => 'Pat Lead', 'email' => 'pat@example.com', 'group' => '']],
        ])->assertRedirect();

        $group = SiteGroup::first();
        $this->assertSame(['Local useful links', 'Services that can help', 'Areas covered'], $group->localSections());
        $this->assertSame([['name' => 'Pat Lead', 'email' => 'pat@example.com', 'group' => null]], $group->default_approvers);
        $this->assertSame(2, SharedPage::first()->links()->count());
        $this->assertSame($group->id, $this->a->fresh()->site_group_id);

        $this->get(route('admin.site-groups.show', $group))
            ->assertOk()
            ->assertSee('Shared needs (1)')
            ->assertSee('/needs/sleep/');
    }

    public function test_needs_to_link_show_on_the_dashboard_until_they_are_linked(): void
    {
        config(['cache.default' => 'database']);
        $this->loginAsAdmin();
        $group = SiteGroup::create(['name' => 'Child and family']);
        Site::whereIn('id', [$this->a->id, $this->b->id])->update(['site_group_id' => $group->id]);
        $lancs = $this->listPage($this->a->id, 'https://lancs.test/needs/help-with-daytime-wetting/', 'Help With Daytime Wetting', 'needs');
        $surrey = $this->listPage($this->b->id, 'https://surrey.test/needs/daytime-wetting/', 'Daytime Wetting', 'needs');
        app(\App\Services\SharedPageMatcher::class)->match($group);  // links the Sleep pages, which share an address
        \App\Support\GroupTasks::forget();

        $this->get(route('admin.dashboard'))->assertOk()
            ->assertSee('data-group-task="link"', false)
            ->assertSee('Needs to link across Child and family websites')
            ->assertSee(route('admin.site-groups.show', $group).'#to-check', false);

        $this->post(route('admin.site-groups.link', $group), ['page_id' => $surrey->id, 'other_page_id' => $lancs->id])->assertRedirect();

        $this->get(route('admin.dashboard'))->assertOk()->assertDontSee('data-group-task="link"', false);
    }

    public function test_a_need_with_a_different_address_can_be_linked_and_unlinked(): void
    {
        $this->loginAsAdmin();
        $group = SiteGroup::create(['name' => 'G']);
        Site::whereIn('id', [$this->a->id, $this->b->id])->update(['site_group_id' => $group->id]);
        $lancs = $this->listPage($this->a->id, 'https://lancs.test/needs/help-with-daytime-wetting/', 'Help With Daytime Wetting', 'needs');
        $surrey = $this->listPage($this->b->id, 'https://surrey.test/needs/daytime-wetting/', 'Daytime Wetting', 'needs');

        $this->get(route('admin.site-groups.show', $group))
            ->assertOk()
            ->assertSee('Daytime Wetting')
            ->assertSee('Looks like');

        $this->post(route('admin.site-groups.link', $group), ['page_id' => $surrey->id, 'other_page_id' => $lancs->id])->assertRedirect();

        $shared = SharedPage::forPage($this->b->id, $surrey->url);
        $this->assertNotNull($shared);
        $this->assertSame($shared->id, SharedPage::forPage($this->a->id, $lancs->url)->id);

        $link = $shared->links()->where('site_id', $this->b->id)->first();
        $this->delete(route('admin.site-groups.unlink', [$group, $link]))->assertRedirect();
        $this->assertNull(SharedPage::forPage($this->a->id, $lancs->url)); // left on one website, so no longer shared
    }

    public function test_pages_outside_the_group_cannot_be_linked(): void
    {
        $this->loginAsAdmin();
        $group = SiteGroup::create(['name' => 'G']);
        $this->a->update(['site_group_id' => $group->id]);
        $outside = $this->listPage($this->b->id, 'https://surrey.test/needs/other/', 'Other', 'needs');
        $inside = $this->listPage($this->a->id, 'https://lancs.test/needs/other/', 'Other', 'needs');

        $this->post(route('admin.site-groups.link', $group), ['page_id' => $inside->id, 'other_page_id' => $outside->id])
            ->assertSessionHasErrors('other_page_id');
        $this->assertSame(0, SharedPage::count());
    }

    public function test_a_page_list_refresh_links_new_needs(): void
    {
        $group = SiteGroup::create(['name' => 'G']);
        Site::whereIn('id', [$this->a->id, $this->b->id])->update(['site_group_id' => $group->id]);
        \Illuminate\Support\Facades\Http::fake([
            'lancs.test/*' => \Illuminate\Support\Facades\Http::response('<?xml version="1.0"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><url><loc>https://lancs.test/needs/sleep/</loc></url></urlset>'),
        ]);
        $this->a->update(['sitemap_url' => 'https://lancs.test/sitemap.xml']);

        app(\App\Services\SitemapService::class)->refresh($this->a->fresh());

        $this->assertNotNull(SharedPage::forPage($this->b->id, 'https://surrey.test/needs/sleep/'));
    }

    public function test_deleting_a_group_frees_its_websites(): void
    {
        $this->loginAsAdmin();
        $group = SiteGroup::create(['name' => 'G']);
        $this->a->update(['site_group_id' => $group->id]);

        $this->delete(route('admin.site-groups.destroy', $group))->assertRedirect(route('admin.site-groups.index'));

        $this->assertNull($this->a->fresh()->site_group_id);
    }
}
