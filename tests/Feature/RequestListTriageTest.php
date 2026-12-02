<?php

namespace Tests\Feature;

use App\Models\ChangeRequest;
use App\Models\ChangeRequestApprover;
use App\Models\ChangeRequestStatusLog;
use App\Models\CptType;
use App\Models\Site;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * The requests list as a place to triage from: what each row is, open work
 * first, quick filters that switch both ways, and filters that come back only
 * when you come back.
 */
class RequestListTriageTest extends TestCase
{
    private Site $site;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->travelTo(now()->parse('2026-11-30 10:00'));
        $this->site = Site::create(['name' => 'HCRG', 'domain' => 'hcrg.test', 'is_active' => true]);
    }

    private function request(array $overrides = []): ChangeRequest
    {
        return ChangeRequest::create(array_merge([
            'reference' => 'WCR-20261130-'.str_pad((string) random_int(1, 999), 3, '0', STR_PAD_LEFT).bin2hex(random_bytes(2)),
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

    /** References on the page, in order. */
    private function listed(array $query = []): array
    {
        return collect($this->get(route('admin.requests.index', $query))->assertSuccessful()->viewData('requests')->items())
            ->pluck('reference')->sort()->values()->all();
    }

    private function ago(ChangeRequest $cr, string $when): ChangeRequest
    {
        $cr->forceFill(['created_at' => now()->parse($when)])->saveQuietly();

        return $cr;
    }

    // ---- #2 filters that stick only when you come back ----

    public function test_all_requests_is_never_a_bare_address(): void
    {
        $this->loginAsAdmin();

        $html = $this->get(route('admin.requests.index', ['my_requests' => 1]))->getContent();

        // All, and turning Mine back off, both name scope=all rather than
        // dropping to the bare address that brings the saved view back.
        $this->assertStringContainsString(e(route('admin.requests.index', ['scope' => 'all'])), $html);
        $this->assertStringNotContainsString('href="'.route('admin.requests.index').'"', preg_replace('#<nav [^>]*aria-label="Main".*?</nav>#s', '', $html, 1));
    }

    public function test_coming_back_bare_restores_the_last_filters_and_says_so(): void
    {
        $this->loginAsAdmin();

        $this->get(route('admin.requests.index', ['my_requests' => 1, 'search' => 'leaflet']))->assertSuccessful();

        $this->get(route('admin.requests.index'))
            ->assertRedirect(route('admin.requests.index', ['search' => 'leaflet', 'my_requests' => 1, 'restored' => 1]));

        $this->get(route('admin.requests.index', ['my_requests' => 1, 'search' => 'leaflet', 'restored' => 1]))
            ->assertSee('Filters restored')
            ->assertSee(route('admin.requests.index', ['scope' => 'all']), false);
    }

    public function test_choosing_all_forgets_the_saved_filters(): void
    {
        $this->loginAsAdmin();

        $this->get(route('admin.requests.index', ['my_requests' => 1]))->assertSuccessful();
        $this->get(route('admin.requests.index', ['scope' => 'all']))
            ->assertSuccessful()
            ->assertDontSee('Filters restored');

        // Nothing left to bring back, so the menu link just shows the list.
        $this->get(route('admin.requests.index'))->assertSuccessful();
    }

    public function test_mine_switches_off_as_well_as_on(): void
    {
        $user = $this->loginAsAdmin();
        $mine = $this->request(['assigned_to' => $user->id]);
        $theirs = $this->request();

        $this->assertSame([$mine->reference], $this->listed(['my_requests' => 1]));

        $html = $this->get(route('admin.requests.index', ['my_requests' => 1, 'search' => 'WCR']))->getContent();
        // The active Mine chip links to the same view without it.
        $this->assertStringContainsString(e(route('admin.requests.index', ['search' => 'WCR'])), $html);

        $this->assertEqualsCanonicalizing([$mine->reference, $theirs->reference], $this->listed(['search' => 'WCR']));
    }

    // ---- #23 open work by default ----

    public function test_the_list_shows_open_requests_unless_asked_for_closed(): void
    {
        $this->loginAsAdmin();
        $open = $this->request(['status' => 'requested']);
        $done = $this->request(['status' => 'done']);
        $declined = $this->request(['status' => 'declined']);

        $this->assertSame([$open->reference], $this->listed(['scope' => 'all']));
        $this->assertEqualsCanonicalizing(
            [$open->reference, $done->reference, $declined->reference],
            $this->listed(['closed' => 1]),
        );
        // Asking for a closed status by name shows it without the toggle.
        $this->assertSame([$done->reference], $this->listed(['status' => ['done']]));
    }

    public function test_the_subtitle_describes_the_real_order(): void
    {
        $this->loginAsAdmin();

        $this->get(route('admin.requests.index', ['scope' => 'all']))
            ->assertSee('Open requests across all sites, most urgent first, then newest.')
            ->assertSee('Show closed');
        $this->get(route('admin.requests.index', ['closed' => 1]))
            ->assertSee('Open and closed requests across all sites');
    }

    public function test_quick_filters_for_unassigned_overdue_and_approvers(): void
    {
        $user = $this->loginAsAdmin();

        $unassigned = $this->request();
        $assigned = $this->request(['assigned_to' => $user->id]);
        $overdue = $this->ago($this->request(['assigned_to' => $user->id, 'priority' => 'urgent']), '2026-10-01');
        $withApprover = $this->request(['assigned_to' => $user->id, 'status' => 'referred']);
        ChangeRequestApprover::create([
            'change_request_id' => $withApprover->id, 'name' => 'Ann', 'email' => 'ann@example.com',
            'status' => 'pending', 'token' => ChangeRequestApprover::generateToken(), 'requested_at' => now(),
        ]);

        $this->assertSame([$unassigned->reference], $this->listed(['assigned_to' => 'unassigned']));
        $this->assertSame([$overdue->reference], $this->listed(['overdue' => 1]));
        $this->assertSame([$withApprover->reference], $this->listed(['approvers' => 'waiting']));

        $this->get(route('admin.requests.index', ['scope' => 'all']))
            ->assertSee('Unassigned')
            ->assertSee('Overdue')
            ->assertSee('With approvers')
            ->assertSee('Mine');
    }

    public function test_the_overdue_filter_leaves_content_out(): void
    {
        $this->loginAsAdmin();
        $change = $this->ago($this->request(['priority' => 'urgent']), '2026-10-01');
        $this->ago($this->request(['request_type' => 'content', 'page_url' => 'new-content', 'status' => 'in_progress']), '2026-10-01');

        $this->assertSame([$change->reference], $this->listed(['overdue' => 1]));
    }

    public function test_slow_approvers_and_replies_filter_the_list(): void
    {
        $this->loginAsAdmin();

        // Asked on Tuesday: four working days ago by Monday.
        $slow = $this->request(['status' => 'referred']);
        $fresh = $this->request(['status' => 'referred']);
        foreach ([$slow, $fresh] as $cr) {
            ChangeRequestApprover::create([
                'change_request_id' => $cr->id, 'name' => 'Ann', 'email' => 'ann@example.com',
                'status' => 'pending', 'token' => ChangeRequestApprover::generateToken(), 'requested_at' => now(),
            ]);
        }
        ChangeRequestApprover::where('change_request_id', $slow->id)->update(['created_at' => '2026-11-24 09:00', 'requested_at' => '2026-11-24 09:00']);

        $replied = $this->request(['status' => 'requested']);
        ChangeRequestStatusLog::create([
            'change_request_id' => $replied->id, 'user_id' => null,
            'old_status' => 'awaiting_user', 'new_status' => 'requested',
        ]);

        $this->assertSame([$slow->reference], $this->listed(['approvers' => 'slow']));
        $this->assertSame([$replied->reference], $this->listed(['replied' => 1]));
    }

    // ---- #12 what each row is ----

    public function test_each_row_says_what_it_is_about(): void
    {
        $this->loginAsAdmin();
        CptType::create(['site_id' => $this->site->id, 'name' => 'Vacancies', 'slug' => 'vacancies']);

        $this->request(['page_title' => 'Podiatry clinic times']);
        $this->request(['request_type' => 'content', 'page_url' => 'new-content', 'page_title' => null,
            'public_title' => 'Living well with diabetes', 'status' => 'suggested']);
        $access = $this->request(['request_type' => 'access', 'cpt_slug' => 'vacancies', 'page_url' => 'access', 'status' => 'requested']);

        $html = $this->get(route('admin.requests.index', ['scope' => 'all']))->getContent();

        $this->assertStringContainsString('Podiatry clinic times', $html);
        $this->assertStringContainsString('Living well with diabetes', $html);
        $this->assertStringContainsString('Access: Vacancies', $html);
        $this->assertStringContainsString('title="Access request"', $html);

        // Content and access have no line items, so no "0" either.
        $row = preg_match('#<tr[^>]*>(?:(?!</tr>).)*'.preg_quote($access->reference).'(?:(?!</tr>).)*</tr>#s', $html, $m) ? $m[0] : '';
        $this->assertStringContainsString('—', $row);
        $this->assertStringNotContainsString('>0<', $row);
    }

    public function test_search_finds_content_by_its_title(): void
    {
        $this->loginAsAdmin();
        $content = $this->request(['request_type' => 'content', 'page_url' => 'new-content', 'page_title' => 'Working title',
            'public_title' => 'Living well with diabetes', 'status' => 'suggested']);
        $page = $this->request(['page_title' => 'Podiatry clinic times']);

        $this->assertSame([$content->reference], $this->listed(['search' => 'diabetes']));
        $this->assertSame([$content->reference], $this->listed(['search' => 'Working title']));
        $this->assertSame([$page->reference], $this->listed(['search' => 'Podiatry']));
    }

    public function test_the_type_filter(): void
    {
        $this->loginAsAdmin();
        $change = $this->request();
        $content = $this->request(['request_type' => 'content', 'page_url' => 'new-content', 'status' => 'suggested']);
        $access = $this->request(['request_type' => 'access', 'page_url' => 'access']);

        $this->assertSame([$change->reference], $this->listed(['type' => 'change']));
        $this->assertSame([$content->reference], $this->listed(['type' => 'content']));
        $this->assertSame([$access->reference], $this->listed(['type' => 'access']));
    }

    // ---- #22 paused dot ----

    public function test_the_paused_dot_names_the_status_it_is_paused_in(): void
    {
        $this->loginAsAdmin();
        $this->request(['status' => 'on_hold', 'hold_reason' => 'Waiting on legal']);

        $html = $this->get(route('admin.requests.index', ['scope' => 'all']))->getContent();

        $this->assertStringContainsString('title="Paused: on hold"', $html);
        $this->assertStringNotContainsString('title="Scheduled', $html);
    }

    // ---- export ----

    public function test_exporting_ticked_rows_includes_closed_ones(): void
    {
        $this->loginAsAdmin();
        $done = $this->request(['status' => 'done']);

        $csv = $this->get(route('admin.requests.export', ['ids' => (string) $done->id]))->streamedContent();
        $this->assertStringContainsString($done->reference, $csv);

        // Unticked, the export is what the list shows: open only by default.
        $csv = $this->get(route('admin.requests.export', ['scope' => 'all']))->streamedContent();
        $this->assertStringNotContainsString($done->reference, $csv);
    }
}
