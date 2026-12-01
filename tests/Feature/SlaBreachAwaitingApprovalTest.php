<?php

namespace Tests\Feature;

use App\Mail\RequestSlaBreachAwaitingApproval;
use App\Models\ChangeRequest;
use App\Models\ChangeRequestApprover;
use App\Models\Site;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * A request held up by approval looks to the requester like the team sitting
 * on it. Once it passes its SLA for that reason, they are told — once.
 */
class SlaBreachAwaitingApprovalTest extends TestCase
{
    private Site $site;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->site = Site::create(['name' => 'Community Health', 'domain' => 'community.test', 'is_active' => true]);
    }

    private function request(array $overrides = [], bool $asked = true): ChangeRequest
    {
        $request = ChangeRequest::create(array_merge([
            'reference' => 'WCR-'.strtoupper(bin2hex(random_bytes(3))),
            'request_type' => 'change',
            'site_id' => $this->site->id,
            'page_url' => 'https://community.test/podiatry',
            'page_title' => 'Podiatry',
            'cpt_slug' => 'page',
            'status' => 'referred',
            'priority' => 'normal',
            'requester_name' => 'Pauline Bigwood',
            'requester_email' => 'pauline@example.com',
        ], $overrides));

        // Raised a month ago, so well past any SLA.
        $request->forceFill(['created_at' => now()->subDays(30)])->saveQuietly();

        ChangeRequestApprover::create([
            'change_request_id' => $request->id,
            'name' => 'Caroline Hornby',
            'email' => 'caroline@example.com',
            'status' => 'pending',
            'token' => ChangeRequestApprover::generateToken(),
            'requested_at' => $asked ? now()->subDays(29) : null,
        ]);

        return $request->fresh();
    }

    private function run_(): void
    {
        $this->artisan('requests:notify-sla-breach')->assertSuccessful();
    }

    public function test_the_requester_is_told_once_when_approval_holds_it_past_its_sla(): void
    {
        $request = $this->request();

        $this->run_();
        $this->run_();

        Mail::assertSent(RequestSlaBreachAwaitingApproval::class, 1);
        Mail::assertSent(RequestSlaBreachAwaitingApproval::class, fn ($m) => $m->hasTo('pauline@example.com'));

        $request->refresh();
        $this->assertNotNull($request->sla_breach_notified_at);
        $this->assertTrue($request->notes()->where('note', 'like', ChangeRequest::SLA_BREACH_NOTE.'%')->exists());
    }

    public function test_access_requests_waiting_on_approval_count_too(): void
    {
        $this->request(['request_type' => 'access', 'page_url' => 'access', 'cpt_slug' => 'vacancies', 'access_recipient_name' => 'Lee Chan']);

        $this->run_();

        Mail::assertSent(RequestSlaBreachAwaitingApproval::class, 1);
    }

    public function test_nothing_is_sent_while_the_request_is_within_its_sla(): void
    {
        $request = $this->request();
        $request->forceFill(['created_at' => now()])->saveQuietly();

        $this->run_();

        Mail::assertNotSent(RequestSlaBreachAwaitingApproval::class);
    }

    public function test_nothing_is_sent_when_no_approver_has_actually_been_asked(): void
    {
        // Waiting on the team to send it for approval is not waiting on approval.
        $this->request(['status' => 'requires_referral'], asked: false);

        $this->run_();

        Mail::assertNotSent(RequestSlaBreachAwaitingApproval::class);
    }

    public function test_nothing_is_sent_once_it_has_moved_on_from_approval(): void
    {
        $this->request(['status' => 'approved']);

        $this->run_();

        Mail::assertNotSent(RequestSlaBreachAwaitingApproval::class);
    }

    public function test_content_overridden_and_requesterless_requests_are_left_alone(): void
    {
        $this->request(['request_type' => 'content', 'status' => 'awaiting_approval', 'page_url' => 'new-content', 'cpt_slug' => 'content']);
        $this->request(['approval_overridden' => true]);
        $this->request(['requester_email' => null, 'requester_name' => null]);

        $this->run_();

        Mail::assertNotSent(RequestSlaBreachAwaitingApproval::class);
    }

    public function test_the_email_explains_the_wait_without_naming_the_approver(): void
    {
        $request = $this->request();

        $html = (new RequestSlaBreachAwaitingApproval($request))->render();
        $subject = (new RequestSlaBreachAwaitingApproval($request))->envelope()->subject;

        $this->assertSame('Waiting for approval: Podiatry', $subject);
        $this->assertStringContainsString('still waiting for approval', $html);
        $this->assertStringContainsString('1 approver since', $html);
        $this->assertStringNotContainsString('Caroline', $html);
    }

    public function test_the_template_can_be_previewed_and_edited(): void
    {
        $this->request();
        $this->loginAsAdmin();

        $this->get(route('admin.settings.mail.preview', 'sla-breach-awaiting-approval'))->assertOk()
            ->assertSee('Still waiting for approval');
        $this->get(route('admin.settings.email-templates'))->assertOk()
            ->assertSee('Past SLA: Waiting for Approval');
    }
}
