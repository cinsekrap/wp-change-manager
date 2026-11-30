<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\ChangeRequest;
use App\Models\ChangeRequestApprover;
use App\Models\Site;
use Tests\TestCase;

/**
 * Decisions given before they were logged must not vanish from History the
 * first time the copy changes after updating.
 */
class BackfillApprovalDecisionsTest extends TestCase
{
    private function migration()
    {
        return require database_path('migrations/2026_12_01_000003_backfill_approval_decisions.php');
    }

    private function contentApprovedTheOldWay(): array
    {
        $site = Site::create(['name' => 'HCRG', 'domain' => 'hcrg.test', 'is_active' => true]);
        $request = ChangeRequest::create([
            'reference' => 'CR-OLD1', 'request_type' => 'content', 'site_id' => $site->id,
            'page_url' => 'new-content', 'cpt_slug' => 'content', 'status' => 'approved',
            'requester_name' => 'Jane', 'requester_email' => 'jane@example.com',
            'draft_content' => 'Version one.',
        ]);
        $approver = ChangeRequestApprover::create([
            'change_request_id' => $request->id, 'name' => 'Dr Helen Johal — Consultant Podiatrist',
            'email' => 'h.johal@example.com', 'status' => 'approved',
            'responded_at' => now()->subDays(3), 'requested_at' => now()->subDays(5),
            'approved_content_hash' => $request->draftContentHash(),
            'approved_content_snapshot' => $request->draft_content,
        ]);

        return [$request, $approver];
    }

    public function test_an_old_decision_survives_the_first_copy_edit(): void
    {
        [$request, $approver] = $this->contentApprovedTheOldWay();

        $this->migration()->up();
        $request->update(['draft_content' => 'Version two.']);

        $this->assertSame('pending', $approver->fresh()->status);

        $decisions = $request->fresh()->approvalDecisions();
        $this->assertCount(1, $decisions);
        $this->assertSame('approved', $decisions->first()->status);
        $this->assertNotSame($request->fresh()->draftContentHash(), $decisions->first()->content_hash);
        $this->assertSame(now()->subDays(3)->toDateString(), $decisions->first()->responded_at->toDateString());
    }

    public function test_running_it_twice_records_each_decision_once(): void
    {
        [$request] = $this->contentApprovedTheOldWay();

        $this->migration()->up();
        $this->migration()->up();

        $this->assertSame(1, AuditLog::where('action', ChangeRequest::DECISION_ACTION)->count());
        $this->assertCount(1, $request->fresh()->approvalDecisions());
    }

    public function test_pending_approvers_are_not_recorded_as_decisions(): void
    {
        [$request, $approver] = $this->contentApprovedTheOldWay();
        $approver->update(['status' => 'pending', 'responded_at' => null]);

        $this->migration()->up();

        $this->assertSame(0, AuditLog::where('action', ChangeRequest::DECISION_ACTION)->count());
    }

    public function test_rolling_back_removes_only_what_it_copied(): void
    {
        [$request] = $this->contentApprovedTheOldWay();
        AuditLog::create([
            'action' => ChangeRequest::DECISION_ACTION, 'auditable_type' => ChangeRequest::class,
            'auditable_id' => $request->id, 'description' => 'A live decision',
            'new_values' => ['approver_id' => 999, 'decision' => 'approved'],
        ]);

        $this->migration()->up();
        $this->assertSame(2, AuditLog::where('action', ChangeRequest::DECISION_ACTION)->count());

        $this->migration()->down();
        $this->assertSame(1, AuditLog::where('action', ChangeRequest::DECISION_ACTION)->count());
        $this->assertSame('A live decision', AuditLog::where('action', ChangeRequest::DECISION_ACTION)->value('description'));
    }
}
