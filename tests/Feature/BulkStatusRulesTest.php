<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\BulkActionController;
use App\Mail\ContentPublished;
use App\Mail\RequestStatusChanged;
use App\Models\ChangeRequest;
use App\Models\ChangeRequestApprover;
use App\Models\Site;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Changing several requests at once follows the same rules, and sends the same
 * emails, as changing one.
 */
class BulkStatusRulesTest extends TestCase
{
    private Site $site;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->site = Site::create(['name' => 'HCRG', 'domain' => 'hcrg.test', 'is_active' => true]);
    }

    private function request(string $type, string $status, array $overrides = []): ChangeRequest
    {
        return ChangeRequest::create(array_merge([
            'reference' => 'WCR-'.strtoupper(bin2hex(random_bytes(4))),
            'request_type' => $type,
            'site_id' => $this->site->id,
            'page_url' => $type === 'content' ? 'new-content' : 'https://hcrg.test/a-page',
            'page_title' => 'A page',
            'cpt_slug' => 'page',
            'status' => $status,
            'requester_name' => 'Jane Doe',
            'requester_email' => 'jane@example.com',
        ], $overrides));
    }

    private function bulk(array $ids, string $status)
    {
        $this->loginAsAdmin();

        return $this->postJson(route('admin.requests.bulk.status'), ['ids' => $ids, 'status' => $status]);
    }

    public function test_statuses_that_need_a_reason_or_a_date_are_refused(): void
    {
        $cr = $this->request('change', 'requested');

        foreach (['declined', 'cancelled', 'scheduled', 'on_hold', 'awaiting_user'] as $status) {
            $this->bulk([$cr->id], $status)->assertStatus(422)->assertJsonValidationErrors('status');
        }

        $this->assertSame('requested', $cr->fresh()->status);
    }

    public function test_the_bulk_list_is_every_status_except_those(): void
    {
        $this->assertEqualsCanonicalizing(
            array_values(array_diff(ChangeRequest::STATUSES, ChangeRequest::REASONED_CLOSING_STATUSES, ['scheduled', 'on_hold', 'awaiting_user'])),
            BulkActionController::STATUSES,
        );
    }

    public function test_a_bulk_change_emails_the_requester_as_a_single_change_does(): void
    {
        $a = $this->request('change', 'requested', ['requester_email' => 'a@example.com']);
        $b = $this->request('change', 'requested', ['requester_email' => 'b@example.com']);

        $this->bulk([$a->id, $b->id], 'referred')->assertOk()->assertJson(['updated' => 2, 'skipped' => 0]);

        Mail::assertSent(RequestStatusChanged::class, fn ($m) => $m->hasTo('a@example.com') && $m->newStatus === 'referred');
        Mail::assertSent(RequestStatusChanged::class, fn ($m) => $m->hasTo('b@example.com'));
    }

    public function test_bulk_publishing_content_sends_the_live_email(): void
    {
        $content = $this->request('content', 'approved', ['draft_content' => 'Signed-off copy.']);
        // Content only goes live with clinical sign-off on this exact copy.
        ChangeRequestApprover::create([
            'change_request_id' => $content->id, 'name' => 'Dr Ann', 'email' => 'ann@example.com',
            'status' => 'approved', 'responded_at' => now(),
            'approved_content_hash' => $content->draftContentHash(),
            'approved_content_snapshot' => $content->draft_content,
        ]);

        $this->bulk([$content->id], 'done')->assertOk()->assertJson(['updated' => 1]);

        Mail::assertSent(ContentPublished::class, fn ($m) => $m->hasTo('jane@example.com'));
        Mail::assertNotSent(RequestStatusChanged::class);
    }

    public function test_each_skip_gives_its_real_reason(): void
    {
        $already = $this->request('change', 'approved');
        $access = $this->request('access', 'requested', ['page_url' => 'access']);
        $gated = $this->request('change', 'referred');
        ChangeRequestApprover::create([
            'change_request_id' => $gated->id, 'name' => 'Ann', 'email' => 'ann@example.com',
            'status' => 'pending', 'token' => ChangeRequestApprover::generateToken(),
        ]);
        $ok = $this->request('change', 'requested');

        $response = $this->bulk([$already->id, $access->id, $gated->id, $ok->id], 'approved')->assertOk();
        $response->assertJson(['updated' => 2, 'skipped' => 2]);

        $reasons = collect($response->json('skips'))->pluck('reason', 'reference');
        $this->assertSame('waiting on 1 approver', $reasons[$gated->reference]);
        $this->assertSame('already Approved', $reasons[$already->reference]);

        // A lane mismatch is not reported as outstanding approvals.
        $response = $this->bulk([$access->id], 'in_progress')->assertOk();
        $this->assertSame('Being Written is not a step for access requests', $response->json('skips.0.reason'));
        $this->assertStringContainsString($access->reference, $response->json('message'));
    }

    public function test_moving_out_of_scheduled_in_bulk_clears_the_date(): void
    {
        $cr = $this->request('change', 'scheduled', ['scheduled_date' => now()->addWeek()]);

        $this->bulk([$cr->id], 'done')->assertOk();

        $this->assertNull($cr->fresh()->scheduled_date);
    }

    public function test_the_menu_knows_which_statuses_each_row_can_take(): void
    {
        $this->request('access', 'requested', ['page_url' => 'access']);
        $this->loginAsAdmin();

        $html = $this->get(route('admin.requests.index', ['scope' => 'all']))->getContent();

        $this->assertMatchesRegularExpression('/data-status-options="[^"]*\btrained\b[^"]*"/', $html);
        $this->assertStringContainsString('emails their requesters', $html);
    }
}
