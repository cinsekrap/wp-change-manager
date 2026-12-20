<?php

namespace Tests\Feature;

use App\Models\ChangeRequest;
use App\Models\Site;
use App\Models\SiteGroup;
use App\Models\User;
use App\Models\WordpressPageValue;
use App\Services\DriftTickets;
use App\Services\SharedPageMatcher;
use App\Support\ThemeContentTypes;
use Tests\TestCase;

/**
 * A shared section that starts to say different things on different
 * websites opens a request, which waits at Requested for the team.
 */
class DriftTicketsTest extends TestCase
{
    private SiteGroup $group;

    /** @var array<string, Site> */
    private array $sites = [];

    protected function setUp(): void
    {
        parent::setUp();
        ThemeContentTypes::apply(['needs']);
        $owner = User::factory()->create(['role' => 'editor']);
        $this->group = SiteGroup::create(['name' => 'Child and family', 'default_assignee_id' => $owner->id,
            'default_approvers' => [['name' => 'Pat Lead', 'email' => 'pat@example.com']]]);
        foreach (['lancs' => 'Lancashire', 'warks' => 'Warwickshire', 'surrey' => 'Surrey'] as $code => $name) {
            $this->sites[$code] = Site::create(['name' => $name, 'domain' => "$code.test", 'is_active' => true, 'site_group_id' => $this->group->id]);
            $this->listPage($this->sites[$code]->id, "https://$code.test/needs/sleep/", 'Sleep', 'needs');
        }
        app(SharedPageMatcher::class)->match($this->group);
    }

    private function says(string $code, string $intro, string $summary = 'Same.'): void
    {
        WordpressPageValue::updateOrCreate(
            ['site_id' => $this->sites[$code]->id, 'path_hash' => WordpressPageValue::hashOf('/needs/sleep/')],
            ['path' => '/needs/sleep/', 'post_id' => 1, 'post_type' => 'needs',
                'fields' => ['field_6981dafec618c' => $intro, 'field_699ebe8ece97c' => $summary]],
        );
    }

    private function check(): int
    {
        return app(DriftTickets::class)->check($this->group->fresh());
    }

    public function test_the_first_check_only_records_the_differences_already_there(): void
    {
        $this->says('lancs', 'Sleep matters.');
        $this->says('warks', 'Sleep matters.');
        $this->says('surrey', 'Sleep really matters.');

        $this->assertSame(0, $this->check());
        $this->assertSame(0, ChangeRequest::count());
        $this->assertNotNull($this->group->fresh()->drift_checked_at);
        $this->assertSame(0, $this->check(), 'still nothing new');
    }

    public function test_a_new_difference_opens_one_request_waiting_for_the_team(): void
    {
        foreach (['lancs', 'warks', 'surrey'] as $code) {
            $this->says($code, 'Sleep matters.');
        }
        $this->check();

        $this->says('surrey', 'Sleep really matters.');
        $this->assertSame(1, $this->check());
        $this->assertSame(0, $this->check(), 'once');

        $request = ChangeRequest::sole();
        $this->assertSame('approved', $request->status, 'it copies wording already live and approved elsewhere');
        $this->assertTrue($request->isPreApprovedByDriftCheck());
        $this->assertSame(0, $request->approvers()->count());
        $this->assertSame('approved', $request->statusLogs()->sole()->new_status);
        $this->assertSame($this->sites['surrey']->id, $request->site_id, 'made on the website that differs');
        $this->assertSame(0, $request->additionalSites()->count());
        $this->assertSame($this->group->default_assignee_id, $request->assigned_to);
        $item = $request->items()->sole();
        $this->assertSame(['Introduction', 'Sleep really matters.', 'Sleep matters.'], [$item->content_area, $item->current_content, $item->description]);
        $this->assertStringContainsString('Lancashire, Warwickshire: Sleep matters.', $request->notes()->first()->note);
        $this->assertDatabaseCount('email_logs', 0);
    }

    public function test_the_request_page_says_plainly_that_the_drift_check_opened_it(): void
    {
        foreach (['lancs', 'warks', 'surrey'] as $code) {
            $this->says($code, 'Sleep matters.');
        }
        $this->check();
        $this->says('surrey', 'Sleep really matters.');
        $this->check();

        $request = ChangeRequest::sole();
        $this->assertTrue($request->isFromDriftCheck());
        $this->loginAsAdmin(['role' => 'editor']);

        $this->get(route('admin.requests.show', $request))->assertSuccessful()
            ->assertSee('Opened by the drift check: this need says different things on different websites')
            ->assertSee('<strong>Introduction</strong>', false)
            ->assertSee("isn't the same on every Child and family website", false)
            ->assertSee(route('admin.site-groups.show', $this->group).'#differences', false)
            ->assertSee('Opened automatically &middot; nobody to reply to', false)
            ->assertSee('No approval needed:', false)
            ->assertSee('data-drift-preapproved', false);
    }

    public function test_differences_with_no_request_show_on_the_dashboard(): void
    {
        config(['cache.default' => 'database']);
        $this->says('lancs', 'Sleep matters.');
        $this->says('warks', 'Sleep matters.');
        $this->says('surrey', 'Sleep really matters.');
        $this->check();
        \App\Support\GroupTasks::forget();
        $this->loginAsAdmin(['role' => 'editor']);

        $this->get(route('admin.dashboard'))->assertOk()
            ->assertSee('data-group-task="differences"', false)
            ->assertSee('Needs that differ across Child and family websites')
            ->assertSee(route('admin.site-groups.show', $this->group).'#differences', false);

        $sharedId = $this->group->sharedPages()->value('id');
        $this->post(route('admin.site-groups.drift-request', $this->group), ['shared_page_id' => $sharedId]);

        $this->get(route('admin.dashboard'))->assertOk()->assertDontSee('data-group-task="differences"', false);
    }

    public function test_editing_the_wording_sends_it_back_for_approval(): void
    {
        foreach (['lancs', 'warks', 'surrey'] as $code) {
            $this->says($code, 'Sleep matters.');
        }
        $this->check();
        $this->says('surrey', 'Sleep really matters.');
        $this->check();
        $request = ChangeRequest::sole();

        $request->items()->sole()->update(['status' => 'done']);
        $this->assertSame('approved', $request->fresh()->status, 'ticking it off is not an edit');

        $request->items()->sole()->update(['description' => 'Sleep matters a great deal.']);
        $request->refresh();
        $this->assertSame('requested', $request->status);
        $this->assertFalse($request->isPreApprovedByDriftCheck());
        $this->assertStringContainsString('needs approval like any other change', $request->notes()->latest('id')->first()->note);
    }

    public function test_more_differences_on_a_need_with_an_open_request_are_added_to_it(): void
    {
        foreach (['lancs', 'warks', 'surrey'] as $code) {
            $this->says($code, 'Sleep matters.');
        }
        $this->check();
        $this->says('surrey', 'Sleep really matters.');
        $this->check();

        $this->says('warks', 'Sleep matters.', 'Different summary.');
        $this->assertSame(0, $this->check());
        $this->assertSame(1, ChangeRequest::count());
        $this->assertTrue(ChangeRequest::sole()->notes()->where('note', 'like', '%more differences on this need: Summary%')->exists());

        // Once that request is closed, a further change opens a new one.
        ChangeRequest::sole()->update(['status' => 'done']);
        $this->says('lancs', 'Sleep matters a lot.');
        $this->assertSame(1, $this->check());
    }

    public function test_the_team_can_open_a_request_for_a_difference_already_there(): void
    {
        $this->says('lancs', 'Sleep matters.');
        $this->says('warks', 'Sleep really matters.');
        $this->check();
        $this->loginAsAdmin(['role' => 'editor']);
        $sharedId = $this->group->sharedPages()->value('id');

        $this->get(route('admin.site-groups.show', $this->group))->assertSee('Open a request');
        $response = $this->post(route('admin.site-groups.drift-request', $this->group), ['shared_page_id' => $sharedId]);

        $request = ChangeRequest::sole();
        $response->assertRedirect(route('admin.requests.show', $request));
        $this->get(route('admin.requests.show', $request))->assertOk()->assertSee('Drift check')->assertSee('so it needs no approval');
        $this->get(route('admin.site-groups.show', $this->group))->assertSee($request->reference)->assertDontSee('Open a request');
        $this->post(route('admin.site-groups.drift-request', $this->group), ['shared_page_id' => $sharedId]);
        $this->assertSame(1, ChangeRequest::count(), 'one open request per need');
    }

    public function test_the_weekly_command_checks_every_group(): void
    {
        $this->artisan('sites:drift-check')->expectsOutput('Child and family: 0 requests opened.')->assertSuccessful();
    }
}
