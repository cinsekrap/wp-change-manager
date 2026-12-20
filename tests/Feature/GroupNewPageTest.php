<?php

namespace Tests\Feature;

use App\Models\ChangeRequest;
use App\Models\Site;
use App\Models\SiteGroup;
use App\Services\WordpressConnector;
use App\Support\ThemeContentTypes;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * A new need written on a group website without a content designer goes
 * on the group's other websites too, as a new need from a designer does.
 */
class GroupNewPageTest extends TestCase
{
    private SiteGroup $group;

    private Site $lancs;

    private Site $warks;

    private Site $other;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        ThemeContentTypes::apply(['needs']);
        $this->group = SiteGroup::create(['name' => 'Child and family', 'local_sections' => ['Local useful links'],
            'default_approvers' => [['name' => 'Group Approver', 'email' => 'group@example.com']]]);
        $site = fn ($name, $domain, $group) => Site::create(['name' => $name, 'domain' => $domain, 'is_active' => true,
            'site_group_id' => $group, 'default_approvers' => [['name' => 'Site Approver', 'email' => 'site@example.com']]]);
        $this->lancs = $site('Lancashire', 'lancs.test', $this->group->id);
        $this->warks = $site('Warwickshire', 'warks.test', $this->group->id);
        $this->other = $site('MSK', 'msk.test', null);
    }

    private function submit(array $overrides = [])
    {
        return $this->postJson('/submit', array_merge([
            'site_id' => $this->lancs->id, 'request_type' => 'change', 'is_new_page' => true, 'page_url' => 'new-page',
            'page_title' => 'Bedwetting', 'cpt_slug' => 'needs',
            'requester_name' => 'Jane Doe', 'requester_email' => 'jane@example.com', 'check_answers' => [],
            'additional_site_ids' => [$this->warks->id, $this->other->id],
            'items' => [
                ['action_type' => 'add', 'content_area' => 'Introduction', 'description' => 'Bedwetting is common.'],
                ['action_type' => 'add', 'content_area' => 'Local useful links', 'description' => "**Title:** Lancashire clinic\n**Link:** https://lancs.test/clinic/"],
            ],
        ], $overrides));
    }

    private function key(Site $site): string
    {
        $code = app(WordpressConnector::class)->newKey($site);

        return json_decode(base64_decode(strtr($code, '-_', '+/')), true)['key'];
    }

    public function test_a_new_need_goes_on_the_groups_other_websites_only_with_the_groups_approvers(): void
    {
        $this->submit()->assertSuccessful();

        $request = ChangeRequest::latest('id')->first();
        $this->assertSame([$this->warks->id], $request->additionalSites->pluck('id')->all(), 'not the website outside the group');
        $this->assertSame('new-page', $request->additionalSites->first()->pivot->page_url);
        $this->assertSame(['group@example.com'], $request->approvers->pluck('email')->all());
        $this->assertCount(2, $request->groupWebsites());
    }

    public function test_other_kinds_of_new_page_stay_on_their_own_website(): void
    {
        ThemeContentTypes::apply(['services']);
        $this->submit(['cpt_slug' => 'services', 'items' => [['action_type' => 'add', 'content_area' => 'Introduction', 'description' => 'A clinic.']]])
            ->assertSuccessful();

        $request = ChangeRequest::latest('id')->first();
        $this->assertCount(0, $request->additionalSites);
        $this->assertSame(['site@example.com'], $request->approvers->pluck('email')->all());
    }

    public function test_each_website_drafts_it_without_the_local_sections_and_it_is_done_once_published_on_both(): void
    {
        $this->submit();
        $request = ChangeRequest::latest('id')->first();
        $request->update(['status' => 'approved']);
        $feed = fn (Site $site) => $this->getJson('/connector/v1/changes', ['Authorization' => 'Bearer '.$this->key($site)])->json('new_content');

        $this->assertSame(['Introduction', 'Local useful links'], collect($feed($this->lancs)[0]['fields'])->pluck('section')->all());
        $this->assertSame(['Introduction'], collect($feed($this->warks)[0]['fields'])->pluck('section')->all(), 'local sections stay on the home website');

        $publish = fn (Site $site, string $url) => $this->postJson('/connector/v1/drafts', ['results' => [
            ['id' => $request->id, 'status' => 'drafted', 'post_id' => 5],
        ]], ['Authorization' => 'Bearer '.$this->key($site)])->assertOk()
            && $this->postJson('/connector/v1/drafts', ['results' => [
                ['id' => $request->id, 'status' => 'published', 'url' => $url],
            ]], ['Authorization' => 'Bearer '.$this->key($site)])->assertOk();

        $publish($this->lancs, 'https://lancs.test/needs/bedwetting/');
        $this->assertSame('approved', $request->fresh()->status, 'Warwickshire still to go');

        $publish($this->warks, 'https://warks.test/needs/bedwetting/');
        $request->refresh();
        $this->assertSame('done', $request->status);
        $this->assertSame('https://warks.test/needs/bedwetting/', $request->additionalSites->first()->pivot->page_url);
    }
}
