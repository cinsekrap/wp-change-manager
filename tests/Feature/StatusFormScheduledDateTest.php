<?php

namespace Tests\Feature;

use App\Models\ChangeRequest;
use App\Models\Site;
use Tests\TestCase;

/**
 * A request once scheduled keeps its date. A past date in the hidden
 * "Scheduled for" field failed the browser's min check, so the status form
 * silently refused to submit any other change, such as cancelling.
 */
class StatusFormScheduledDateTest extends TestCase
{
    private function request(array $overrides): ChangeRequest
    {
        $site = Site::create(['name' => 'S', 'domain' => 's.test', 'is_active' => true]);

        $request = ChangeRequest::create(array_merge([
            'reference' => 'WCR-20260803-003', 'request_type' => 'change', 'site_id' => $site->id,
            'page_url' => '/a-page', 'cpt_slug' => 'page', 'status' => 'requested',
            'requester_name' => 'Pauline', 'requester_email' => 'pauline@example.com',
        ], $overrides));

        // Written directly, as the question flow leaves it: still carrying the
        // date from when it was scheduled.
        $request->forceFill(['scheduled_date' => $overrides['scheduled_date'] ?? null])->saveQuietly();

        return $request->fresh();
    }

    private function dateInput(ChangeRequest $request): string
    {
        $this->loginAsAdmin();
        $html = $this->get(route('admin.requests.show', $request))->assertOk()->getContent();
        preg_match('/<input type="date" name="scheduled_date"[^>]*>/s', $html, $m);

        return $m[0] ?? '';
    }

    public function test_a_past_scheduled_date_cannot_block_another_status_change(): void
    {
        $input = $this->dateInput($this->request(['status' => 'awaiting_user', 'scheduled_date' => '2026-09-10']));

        $this->assertNotSame('', $input);
        $this->assertStringContainsString('disabled', $input);
        $this->assertStringNotContainsString('2026-09-10', $input);
    }

    public function test_a_scheduled_request_keeps_its_upcoming_date_editable(): void
    {
        $date = now()->addDays(5)->format('Y-m-d');
        $input = $this->dateInput($this->request(['status' => 'scheduled', 'scheduled_date' => $date]));

        $this->assertStringNotContainsString('disabled', $input);
        $this->assertStringContainsString('value="'.$date.'"', $input);
    }

    public function test_cancelling_a_request_that_was_once_scheduled_works(): void
    {
        $request = $this->request(['status' => 'awaiting_user', 'scheduled_date' => '2026-09-10']);
        $this->loginAsAdmin();

        // What the browser now sends: the disabled date field is left out.
        $this->patch(route('admin.requests.status', $request), [
            'status' => 'cancelled',
            'rejection_reason' => 'Duplicates new content request.',
        ])->assertRedirect();

        $request->refresh();
        $this->assertSame('cancelled', $request->status);
        $this->assertNull($request->scheduled_date);
    }
}
