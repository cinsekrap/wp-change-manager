<?php

namespace Tests\Feature;

use App\Models\ChangeRequest;
use App\Models\ChangeRequestNote;
use App\Models\Site;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * One click writes notes, status changes, emails and approval decisions in the
 * same second. The history has to show them in the order they happened, not
 * grouped by kind.
 */
class HistoryOrderTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function request(): ChangeRequest
    {
        $site = Site::create([
            'name' => 'Surrey Child and Family',
            'domain' => 'surrey.test',
            'is_active' => true,
            'default_approvers' => [['name' => 'Jo Alexander', 'email' => 'jo@example.com']],
        ]);

        return ChangeRequest::create([
            'reference' => 'WCR-20261130-001',
            'request_type' => 'change',
            'site_id' => $site->id,
            'page_url' => '/occupational-therapy',
            'page_title' => 'Occupational Therapy',
            'cpt_slug' => 'pages',
            'status' => 'requested',
            'requester_name' => 'Tom Wright',
            'requester_email' => 'tom@example.com',
        ]);
    }

    private function sendAndApprove(ChangeRequest $request): void
    {
        $this->loginAsAdmin();
        $this->post(route('admin.requests.send-approval', $request))->assertRedirect();

        $token = $request->approvers()->first()->token;
        $this->post(route('approval.respond', $token), ['status' => 'approved'])->assertOk();
    }

    public function test_history_is_in_the_order_things_happened(): void
    {
        $request = $this->request();
        $this->sendAndApprove($request);

        $this->get(route('admin.requests.show', $request))->assertSeeInOrder([
            'Added default approvers from site: Jo Alexander',
            'Please review: Occupational Therapy',
            'changed status',
            'Sent for approval to Jo Alexander.',
            'approved this request',
            'changed status',
        ]);
    }

    public function test_history_times_are_kept_to_the_microsecond(): void
    {
        $note = $this->request()->notes()->create(['note' => 'A note.']);

        $this->assertMatchesRegularExpression('/\.\d{6}$/', $note->getRawOriginal('created_at'));
        $this->assertSame($note->created_at->format('u'), ChangeRequestNote::find($note->id)->created_at->format('u'));
    }

    public function test_older_entries_in_the_same_second_put_the_answer_before_what_it_caused(): void
    {
        // Entries written before times were kept to the microsecond all tie.
        Carbon::setTestNow('2026-11-30 23:19:00');

        $request = $this->request();
        $this->sendAndApprove($request);

        $html = $this->get(route('admin.requests.show', $request))->getContent();
        $activity = substr($html, strpos($html, '>Activity</h2>'));

        // The approval moved it from Referred to Approved, the last status change.
        $this->assertLessThan(strrpos($activity, 'changed status'), strpos($activity, 'approved this request'));
    }
}
