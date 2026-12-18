<?php

namespace Tests\Feature;

use App\Models\ChangeRequest;
use App\Models\Site;
use App\Models\SiteGroup;
use App\Services\SharedPageMatcher;
use App\Support\ThemeContentTypes;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * A change to a need several websites in a group share is made on all of
 * them, approved once by the group. Local sections stay with their website.
 */
class SharedNeedRequestTest extends TestCase
{
    private SiteGroup $group;

    private Site $lancs;

    private Site $surrey;

    private Site $warks;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        ThemeContentTypes::apply(['needs']);

        $this->group = SiteGroup::create([
            'name' => 'Child and family',
            'default_approvers' => [['name' => 'Pat Lead', 'email' => 'pat@example.com', 'group' => null]],
        ]);
        $site = fn ($name, $domain) => Site::create([
            'name' => $name, 'domain' => $domain, 'is_active' => true, 'site_group_id' => $this->group->id,
            'default_approvers' => [['name' => "{$name} approver", 'email' => strtolower($name).'@example.com', 'group' => null]],
        ]);
        $this->lancs = $site('Lancashire', 'lancs.test');
        $this->surrey = $site('Surrey', 'surrey.test');
        $this->warks = $site('Warwickshire', 'warks.test');

        $this->listPage($this->lancs->id, 'https://lancs.test/needs/help-with-daytime-wetting/', 'Help With Daytime Wetting', 'needs');
        $this->listPage($this->warks->id, 'https://warks.test/needs/help-with-daytime-wetting/', 'Help With Daytime Wetting', 'needs');
        $surreyPage = $this->listPage($this->surrey->id, 'https://surrey.test/needs/daytime-wetting/', 'Daytime Wetting', 'needs');
        $matcher = app(SharedPageMatcher::class);
        $matcher->match($this->group);
        $matcher->linkToShared(\App\Models\SharedPage::first(), $surreyPage);
    }

    private function submit(string $section, ?Site $site = null): ChangeRequest
    {
        $site ??= $this->lancs;
        $url = $site->is($this->surrey) ? 'https://surrey.test/needs/daytime-wetting/' : "https://{$site->domain}/needs/help-with-daytime-wetting/";

        $this->postJson('/submit', [
            'site_id' => $site->id,
            'page_url' => $url,
            'cpt_slug' => 'needs',
            'request_type' => 'change',
            'requester_name' => 'Jane Doe',
            'requester_email' => 'jane@example.com',
            'priority' => 'normal',
            'check_answers' => [],
            'items' => [[
                'action_type' => 'change',
                'content_area' => $section,
                'description' => 'Say to try a reward chart.',
                'current_content' => 'Old words.',
            ]],
        ])->assertSuccessful();

        return ChangeRequest::latest('id')->first()->load(['approvers', 'additionalSites']);
    }

    public function test_a_change_to_a_shared_section_goes_to_every_website_with_the_need_and_the_groups_approvers(): void
    {
        $request = $this->submit('Questions and answers');

        $this->assertTrue($request->isAcrossGroup());
        $this->assertEqualsCanonicalizing(
            ['https://surrey.test/needs/daytime-wetting/', 'https://warks.test/needs/help-with-daytime-wetting/'],
            $request->additionalSites->pluck('pivot.page_url')->all(),
        );
        $this->assertSame(['Pat Lead'], $request->approvers->pluck('name')->all());
    }

    public function test_a_change_to_a_local_section_stays_with_its_website_and_its_approvers(): void
    {
        $request = $this->submit('Local useful links', $this->surrey);

        $this->assertFalse($request->isAcrossGroup());
        $this->assertCount(0, $request->additionalSites);
        $this->assertSame(['Surrey approver'], $request->approvers->pluck('name')->all());
    }

    public function test_an_entry_in_a_repeating_local_section_is_still_local(): void
    {
        $request = $this->submit('Local useful links #2', $this->surrey);

        $this->assertFalse($request->isAcrossGroup());
        $this->assertSame(['Surrey approver'], $request->approvers->pluck('name')->all());
    }

    public function test_a_need_only_one_website_has_is_its_own(): void
    {
        $this->listPage($this->lancs->id, 'https://lancs.test/needs/only-here/', 'Only here', 'needs');

        $this->postJson('/submit', [
            'site_id' => $this->lancs->id, 'page_url' => 'https://lancs.test/needs/only-here/', 'cpt_slug' => 'needs',
            'request_type' => 'change', 'requester_name' => 'Jane', 'requester_email' => 'jane@example.com', 'priority' => 'normal',
            'check_answers' => [], 'items' => [['action_type' => 'change', 'content_area' => 'Introduction', 'description' => 'New words.', 'current_content' => 'Old words.']],
        ])->assertSuccessful();

        $request = ChangeRequest::latest('id')->first();
        $this->assertFalse($request->isAcrossGroup());
        $this->assertSame(['Lancashire approver'], $request->approvers->pluck('name')->all());
    }

    public function test_the_page_list_says_which_websites_share_a_need_and_which_sections_are_local(): void
    {
        $json = $this->getJson(route('api.pages', $this->surrey))->assertOk()->json();

        $page = collect($json['pages'])->firstWhere('url', 'https://surrey.test/needs/daytime-wetting/');
        $this->assertSame(['Lancashire', 'Warwickshire'], $page['shared_with']);
        $this->assertSame('Child and family', $json['group']['name']);
        $this->assertSame(SiteGroup::DEFAULT_LOCAL_SECTIONS, $json['group']['local_sections']);
    }

    public function test_it_cannot_be_marked_done_until_made_on_every_website(): void
    {
        $request = $this->submit('Introduction');
        $request->approvers()->update(['status' => 'approved', 'responded_at' => now()]);
        $request->update(['status' => 'approved']);
        $this->loginAsAdmin();

        $this->get(route('admin.requests.show', $request))->assertOk()->assertSee('Mark done')->assertSee('Warwickshire');

        $this->patch(route('admin.requests.status', $request), ['status' => 'done'])->assertSessionHas('error');
        $this->assertSame('approved', $request->fresh()->status);

        foreach ([$this->lancs, $this->surrey] as $site) {
            $this->patch(route('admin.requests.group-websites', $request), ['site_id' => $site->id, 'action' => 'applied'])->assertRedirect();
        }
        $this->assertSame('approved', $request->fresh()->status, 'Warwickshire still to do');

        // Warwickshire doesn't need it after all: that was the last one.
        $this->patch(route('admin.requests.group-websites', $request), ['site_id' => $this->warks->id, 'action' => 'remove'])
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'the request is done'));

        $request->refresh();
        $this->assertSame('done', $request->status, 'done without anyone saying so');
        $this->assertSame('done', $request->items()->first()->status);
        $this->assertTrue($request->notes()->where('note', 'like', '%made on all 2 websites%')->exists());
        $this->assertDatabaseHas('email_logs', ['change_request_id' => $request->id, 'recipient_email' => $request->requester_email]);
    }

    public function test_the_approver_is_told_every_website_it_covers(): void
    {
        $request = $this->submit('Introduction');
        $approver = $request->approvers->first();

        $this->get(route('approval.show', $approver->token))
            ->assertOk()
            ->assertSee('Lancashire, Surrey and Warwickshire');
    }
}
