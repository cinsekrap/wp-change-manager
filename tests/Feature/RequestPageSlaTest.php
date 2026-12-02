<?php

namespace Tests\Feature;

use App\Models\ChangeRequest;
use App\Models\ChangeRequestItem;
use App\Models\ChangeRequestStatusLog;
use App\Models\Site;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * The SLA on the request page: a due date beside the status, in working days
 * rather than hours, and a stopped clock that says why it stopped instead of
 * counting down (or reading Overdue) while nobody can act.
 */
class RequestPageSlaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    /**
     * Raised Monday 30 November 2026 at 9am, normal priority: five working days,
     * so due by the end of Monday 7 December.
     */
    private function raised(string $type = 'change', array $overrides = []): ChangeRequest
    {
        $this->travelTo(Carbon::parse('2026-11-30 09:00'));

        $site = Site::firstOrCreate(['domain' => 'sla.test'], ['name' => 'Community Services', 'is_active' => true]);

        $request = ChangeRequest::create(array_merge([
            'reference' => 'CR-'.strtoupper(bin2hex(random_bytes(3))),
            'request_type' => $type,
            'site_id' => $site->id,
            'page_url' => $type === 'content' ? 'new-content' : '/opening-hours',
            'page_title' => $type === 'content' ? null : 'Opening hours',
            'public_title' => $type === 'content' ? 'Winter vaccinations for children' : null,
            'cpt_slug' => $type === 'content' ? 'content' : 'pages',
            'content_type' => $type === 'content' ? 'service_explainer' : null,
            'status' => $type === 'content' ? 'in_progress' : 'requested',
            'priority' => 'normal',
            'requester_name' => 'Jane Doe',
            'requester_email' => 'jane@example.com',
        ], $overrides));

        if ($type === 'change') {
            ChangeRequestItem::create([
                'change_request_id' => $request->id,
                'action_type' => 'add',
                'description' => 'Add a phone number.',
                'sort_order' => 0,
            ]);
        }

        return $request;
    }

    private function page(ChangeRequest $request, string $at): string
    {
        $this->travelTo(Carbon::parse($at));
        $this->loginAsAdmin();

        return $this->get(route('admin.requests.show', $request))->assertSuccessful()->getContent();
    }

    private function chip(string $html): ?string
    {
        return preg_match('/<span data-sla-chip[^>]*>\s*(.*?)\s*<\/span>/s', $html, $m) ? $m[1] : null;
    }

    public function test_the_due_date_sits_beside_the_status_in_working_days(): void
    {
        $request = $this->raised();
        $html = $this->page($request, '2026-11-30 10:00');

        $this->assertSame('Due Mon 7 Dec', $this->chip($html));
        preg_match('/data-sla-line>(.*?)<\/div>/s', $html, $line);
        $this->assertStringContainsString('Due Mon 7 Dec', $line[1]);
        $this->assertStringContainsString('5 working days left', $line[1]);
        $this->assertStringNotContainsString('hours', $line[1]);
    }

    public function test_on_the_day_it_is_due_today(): void
    {
        $html = $this->page($this->raised(), '2026-12-07 10:00');

        $this->assertSame('Due today', $this->chip($html));
    }

    public function test_overdue_counts_working_days_late_and_names_the_date(): void
    {
        $html = $this->page($this->raised(), '2026-12-09 10:00');

        $this->assertSame('Overdue by 2 working days', $this->chip($html));
        $this->assertStringContainsString('was due Mon 7 Dec', $html);
    }

    public function test_waiting_on_the_requester_is_paused_not_overdue(): void
    {
        $request = $this->raised('change', [
            'status' => 'awaiting_user',
            'clarification_message' => 'Which hours?',
            'clarification_requested_at' => Carbon::parse('2026-11-29 15:00'),
            'sla_paused_at' => Carbon::parse('2026-11-29 15:00'),
        ]);

        // Long past the deadline, but the clock is stopped.
        $html = $this->page($request, '2026-12-15 10:00');

        $this->assertSame('Paused: waiting on requester since 29 Nov', $this->chip($html));
        $this->assertStringNotContainsString('Overdue', $html);
    }

    public function test_on_hold_and_scheduled_say_why_the_clock_stopped(): void
    {
        $held = $this->raised('change', ['status' => 'on_hold', 'hold_reason' => 'Waiting on a new number.']);
        $this->assertSame('Paused: on hold', $this->chip($this->page($held, '2026-12-15 10:00')));

        $scheduled = $this->raised('change', ['status' => 'scheduled', 'scheduled_date' => '2026-12-05']);
        $this->assertSame('Paused: scheduled for 5 Dec', $this->chip($this->page($scheduled, '2026-12-01 10:00')));
    }

    public function test_access_awaiting_training_is_paused(): void
    {
        $request = $this->raised('access', [
            'status' => 'training',
            'access_recipient_name' => 'Lee Chan',
            'access_recipient_email' => 'lee@example.com',
        ]);

        $html = $this->page($request, '2026-12-15 10:00');

        $this->assertSame('Paused: waiting on training confirmation', $this->chip($html));
        $this->assertStringNotContainsString('Overdue', $html);
    }

    public function test_a_closed_request_has_no_sla_chip(): void
    {
        $html = $this->page($this->raised('change', ['status' => 'done']), '2026-12-15 10:00');

        $this->assertNull($this->chip($html));
        $this->assertStringNotContainsString('data-sla-line', $html);
    }

    public function test_the_sla_itself_is_unchanged_for_reporting(): void
    {
        $request = $this->raised();
        $this->travelTo(Carbon::parse('2026-12-09 10:00'));

        $this->assertSame('2026-12-07 17:00', $request->slaDeadline()->format('Y-m-d H:i'));
        $this->assertSame('overdue', $request->slaStatus());
        $this->assertSame(-16, $request->slaRemainingHours());
        $this->assertTrue($request->isOverSla());
    }

    // ---- Content ----

    public function test_content_has_no_sla_countdown(): void
    {
        $html = $this->page($this->raised('content'), '2026-12-15 10:00');

        $this->assertNull($this->chip($html));
        $this->assertStringNotContainsString('data-sla-line', $html);
        $this->assertStringNotContainsString('SLA:', $html);
        $this->assertStringNotContainsString('Overdue', $html);
    }

    public function test_content_shows_how_long_it_has_been_in_its_stage_and_when_it_is_needed(): void
    {
        $request = $this->raised('content', ['deadline_date' => '2026-12-18']);

        $this->travelTo(Carbon::parse('2026-12-02 11:00'));
        ChangeRequestStatusLog::create([
            'change_request_id' => $request->id,
            'old_status' => 'scoped',
            'new_status' => 'in_progress',
        ]);

        $html = $this->page($request, '2026-12-06 12:00');

        $this->assertStringContainsString('In this stage for 4 days', $html);
        $this->assertStringContainsString('<span class="fact-label">Needed by</span>', $html);
        $this->assertStringContainsString('Fri 18 Dec', $html);
    }

    public function test_content_summary_names_the_job_and_sites_not_a_type(): void
    {
        $request = $this->raised('content');
        $other = Site::create(['name' => 'Sexual Health', 'domain' => 'sh.test', 'is_active' => true]);
        $request->additionalSites()->attach($other->id);

        $html = $this->page($request, '2026-12-01 10:00');

        $this->assertStringContainsString('Explains a service and how it works', $html);
        $this->assertStringContainsString('Community Services, Sexual Health', $html);
        $this->assertStringNotContainsString('Type:', $html);
        // The title is the page heading; the summary doesn't say it again.
        $this->assertSame(1, substr_count($html, 'Winter vaccinations for children</h1>'));
        $this->assertStringNotContainsString('Content:</span>', $html);
    }

    public function test_content_that_is_done_reads_live(): void
    {
        $this->assertSame('Live', ChangeRequest::statusLabel('done', 'content'));
        $this->assertSame('Done', ChangeRequest::statusLabel('done', 'change'));
        $this->assertSame('Done', ChangeRequest::statusLabel('done', 'access'));
        $this->assertSame('Done', ChangeRequest::statusLabel('done'));
        $this->assertSame('Being Written', ChangeRequest::statusLabel('in_progress', 'content'));

        $html = $this->page($this->raised('content', ['status' => 'done']), '2026-12-01 10:00');

        $this->assertMatchesRegularExpression('/chip-dot[^>]*>\s*Live\s*<\/span>/', $html);
        $this->assertDoesNotMatchRegularExpression('/chip-dot[^>]*>\s*Done\s*<\/span>/', $html);
    }
}
