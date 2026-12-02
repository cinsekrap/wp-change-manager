<?php

namespace Tests\Feature;

use App\Models\ChangeRequest;
use App\Models\ChangeRequestApprover;
use App\Models\ChangeRequestStatusLog;
use App\Models\Site;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * The dashboard as a to-do list: what needs someone now, where content stands,
 * and figures that cannot go wrong in the ways they used to.
 */
class DashboardAttentionTest extends TestCase
{
    private Site $site;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        // A Monday, so "three working days ago" is the Wednesday before.
        $this->travelTo(now()->parse('2026-11-30 10:00'));
        $this->site = Site::create(['name' => 'HCRG', 'domain' => 'hcrg.test', 'is_active' => true]);
    }

    private function request(array $overrides = []): ChangeRequest
    {
        return ChangeRequest::create(array_merge([
            'reference' => 'WCR-'.strtoupper(bin2hex(random_bytes(4))),
            'request_type' => 'change',
            'site_id' => $this->site->id,
            'page_url' => 'https://hcrg.test/a-page',
            'page_title' => 'A page',
            'cpt_slug' => 'page',
            'status' => 'requested',
            'requester_name' => 'Jane Doe',
            'requester_email' => 'jane@example.com',
        ], $overrides));
    }

    private function content(string $status, array $overrides = []): ChangeRequest
    {
        return $this->request(array_merge([
            'request_type' => 'content', 'page_url' => 'new-content', 'cpt_slug' => 'content', 'status' => $status,
        ], $overrides));
    }

    private function approver(ChangeRequest $cr, string $askedAt, array $overrides = []): ChangeRequestApprover
    {
        $approver = ChangeRequestApprover::create(array_merge([
            'change_request_id' => $cr->id, 'name' => 'Ann', 'email' => 'ann@example.com',
            'status' => 'pending', 'token' => ChangeRequestApprover::generateToken(),
        ], $overrides));
        // Emailed when added, as the add-approver form does.
        ChangeRequestApprover::whereKey($approver->id)->update(['created_at' => $askedAt, 'requested_at' => $askedAt]);

        return $approver->fresh();
    }

    private function attention(): array
    {
        return collect($this->get(route('admin.dashboard'))->assertSuccessful()->viewData('attention'))
            ->mapWithKeys(fn ($g) => [$g['label'] => $g])
            ->all();
    }

    public function test_the_overdue_chip_opens_the_overdue_list(): void
    {
        $this->loginAsAdmin();

        $this->get(route('admin.dashboard'))
            ->assertSee(route('admin.requests.index', ['overdue' => 1]), false);
    }

    public function test_content_is_not_counted_overdue(): void
    {
        $this->loginAsAdmin();
        $old = now()->parse('2026-09-01');
        $this->request(['priority' => 'urgent'])->forceFill(['created_at' => $old])->saveQuietly();
        $this->content('in_progress')->forceFill(['created_at' => $old])->saveQuietly();

        $this->assertSame(1, $this->get(route('admin.dashboard'))->viewData('overdue'));
    }

    public function test_needs_attention_groups_link_to_the_matching_list(): void
    {
        $this->loginAsAdmin();

        $unassigned = $this->request(['page_title' => 'Podiatry clinic times']);

        $slow = $this->request(['status' => 'referred', 'assigned_to' => 1]);
        $this->approver($slow, '2026-11-24 09:00');
        // Asked on Thursday: two working days, not yet worth chasing.
        $this->approver($this->request(['status' => 'referred', 'assigned_to' => 1]), '2026-11-26 09:00');

        $replied = $this->request(['assigned_to' => 1]);
        ChangeRequestStatusLog::create([
            'change_request_id' => $replied->id, 'user_id' => null,
            'old_status' => 'awaiting_user', 'new_status' => 'requested',
        ]);

        $groups = $this->attention();

        $this->assertSame(1, $groups['Unassigned']['count']);
        $this->assertSame(route('admin.requests.index', ['assigned_to' => 'unassigned']), $groups['Unassigned']['url']);
        $this->assertSame($unassigned->reference, $groups['Unassigned']['examples']->first()->reference);

        $this->assertSame(1, $groups['Waiting on an approver']['count']);
        $this->assertSame($slow->reference, $groups['Waiting on an approver']['examples']->first()->reference);
        $this->assertSame(route('admin.requests.index', ['approvers' => 'slow']), $groups['Waiting on an approver']['url']);

        $this->assertSame(1, $groups['Requester replied']['count']);
        $this->assertSame(route('admin.requests.index', ['replied' => 1]), $groups['Requester replied']['url']);

        // Nothing is overdue, so that group is left out rather than shown as 0.
        $this->assertArrayNotHasKey('Overdue', $groups);

        $this->get(route('admin.dashboard'))
            ->assertSee('Needs attention')
            ->assertSee('Podiatry clinic times');
    }

    public function test_the_asked_time_is_used_when_it_has_been_recorded(): void
    {
        if (!\Illuminate\Support\Facades\Schema::hasColumn('change_request_approvers', 'requested_at')) {
            $this->markTestSkipped('Approvers do not record when they were asked yet.');
        }

        $this->loginAsAdmin();
        // Added a fortnight ago, but only asked this morning.
        $approver = $this->approver($this->request(['status' => 'referred', 'assigned_to' => 1]), '2026-11-16 09:00');
        ChangeRequestApprover::whereKey($approver->id)->update(['requested_at' => '2026-11-30 09:00']);

        $this->assertArrayNotHasKey('Waiting on an approver', $this->attention());
    }

    public function test_a_grouped_approver_stops_counting_once_the_group_has_answered(): void
    {
        $this->loginAsAdmin();
        $cr = $this->request(['status' => 'referred', 'assigned_to' => 1]);
        $this->approver($cr, '2026-11-20 09:00', ['group' => 'Clinical']);
        $this->approver($cr, '2026-11-20 09:00', ['group' => 'Clinical', 'status' => 'approved', 'token' => null]);

        $this->assertArrayNotHasKey('Waiting on an approver', $this->attention());
    }

    public function test_nothing_to_do_says_so(): void
    {
        $this->loginAsAdmin();

        $this->get(route('admin.dashboard'))->assertSee('Nothing needs attention right now.');
    }

    public function test_the_content_pipeline_counts_each_stage_and_what_is_with_clinicians(): void
    {
        $this->loginAsAdmin();
        $this->content('suggested');
        $this->content('suggested');
        $this->content('in_progress');
        $this->content('done');
        $waiting = $this->content('awaiting_approval');
        $this->approver($waiting, '2026-11-25 10:00');
        $this->request(['status' => 'approved']); // a change, not content

        $pipeline = $this->get(route('admin.dashboard'))->viewData('pipeline');
        $stages = collect($pipeline['stages'])->pluck('count', 'label');

        $this->assertSame(2, $stages['Suggested']);
        $this->assertSame(0, $stages['Sized Up']);
        $this->assertSame(1, $stages['Being Written']);
        $this->assertSame(1, $stages['Awaiting Clinical Approval']);
        $this->assertSame(0, $stages['Approved']);
        $this->assertSame(1, $stages['Live']);
        $this->assertSame(1, $pipeline['with_clinicians']);
        $this->assertSame(5, $pipeline['oldest_days']);

        $this->get(route('admin.dashboard'))
            ->assertSee('Content pipeline')
            ->assertSee('With clinicians:')
            ->assertSee('oldest 5 days')
            ->assertSee(e(route('admin.requests.index', ['type' => 'content', 'status' => ['suggested']])), false)
            ->assertSee(e(route('admin.requests.index', ['type' => 'content', 'approvers' => 'waiting'])), false);
    }

    public function test_content_is_not_a_page_type_in_the_breakdown(): void
    {
        $this->loginAsAdmin();
        $this->content('suggested');
        $this->request();

        $byCpt = $this->get(route('admin.dashboard'))->viewData('byCpt');

        $this->assertSame(1, $byCpt->sum());
        $this->assertArrayNotHasKey('Content', $byCpt->all());
    }

    public function test_a_backdated_response_cannot_make_the_average_negative(): void
    {
        $this->loginAsAdmin();
        $cr = $this->request(['status' => 'approved']);
        // Recorded by hand as answered the day before the approver was added.
        $this->approver($cr, '2026-11-20 09:00', ['status' => 'approved', 'responded_at' => '2026-11-19 09:00', 'token' => null]);

        $this->assertSame(0.0, (float) $this->get(route('admin.dashboard'))->viewData('approvals')['avg_response_days']);
    }

    public function test_a_bug_needing_attention_is_named_by_its_summary_with_its_site(): void
    {
        $this->loginAsAdmin();
        $this->request([
            'request_type' => 'bug', 'page_url' => 'whole-site', 'cpt_slug' => 'issue',
            'issue_details' => ['summary' => 'The referral form goes blank'],
        ]);

        $this->get(route('admin.dashboard'))
            ->assertSee('The referral form goes blank')
            ->assertSee('· HCRG', false);
    }
}
