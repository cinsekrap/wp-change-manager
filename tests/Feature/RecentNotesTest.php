<?php

namespace Tests\Feature;

use App\Models\ChangeRequest;
use App\Models\ChangeRequestNote;
use App\Models\Site;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Colleagues' notes were only on the History tab, so a handover note was easy
 * to miss while working. The latest few now sit under the note box, and the
 * History tab says how many there are.
 */
class RecentNotesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function request(): ChangeRequest
    {
        $site = Site::create(['name' => 'Community Services', 'domain' => 'notes.test', 'is_active' => true]);

        return ChangeRequest::create([
            'reference' => 'CR-NOTES1',
            'request_type' => 'change',
            'site_id' => $site->id,
            'page_url' => '/opening-hours',
            'page_title' => 'Opening hours',
            'cpt_slug' => 'pages',
            'status' => 'requested',
            'requester_name' => 'Jane Doe',
            'requester_email' => 'jane@example.com',
        ]);
    }

    private function note(ChangeRequest $request, ?int $userId, string $text, int $minutesAgo): void
    {
        $note = ChangeRequestNote::create(['change_request_id' => $request->id, 'user_id' => $userId, 'note' => $text]);
        $note->forceFill(['created_at' => now()->subMinutes($minutesAgo)])->save();
    }

    private function workTab(string $html): string
    {
        preg_match('/data-tab-panel="work"[^>]*>(.*?)data-tab-panel="history"/s', $html, $m);

        return $m[1] ?? '';
    }

    public function test_the_latest_notes_and_questions_show_under_the_note_box(): void
    {
        $request = $this->request();
        $admin = $this->loginAsAdmin(['name' => 'Sam Patel']);

        $this->note($request, $admin->id, 'Oldest handover note.', 50);
        $this->note($request, $admin->id, 'Checked with the service lead.', 40);
        $this->note($request, $admin->id, 'Clarification requested: Which hours are wrong?', 30);
        $this->note($request, null, 'Requester response to clarification request: Weekends only.', 20);
        // The app's own notes don't crowd out what people wrote.
        $this->note($request, $admin->id, 'Priority changed from normal to high', 10);
        $this->note($request, $admin->id, 'Item #1 (Main content) marked as done', 5);

        $work = $this->workTab($this->get(route('admin.requests.show', $request))->assertSuccessful()->getContent());

        $this->assertStringContainsString('data-recent-notes', $work);
        $this->assertStringContainsString('Weekends only.', $work);
        $this->assertStringContainsString('Which hours are wrong?', $work);
        $this->assertStringContainsString('Checked with the service lead.', $work);
        $this->assertStringNotContainsString('Oldest handover note.', $work);
        $this->assertStringNotContainsString('Priority changed', $work);
        $this->assertStringNotContainsString('marked as done', $work);
        // Newest first.
        $this->assertLessThan(strpos($work, 'Which hours are wrong?'), strpos($work, 'Weekends only.'));
        $this->assertStringContainsString('See all 4 notes and questions in History', $work);
    }

    public function test_the_history_tab_counts_notes_and_questions(): void
    {
        $request = $this->request();
        $admin = $this->loginAsAdmin();

        $this->note($request, $admin->id, 'A handover note.', 20);
        $this->note($request, $admin->id, 'Clarification requested: Which hours?', 10);
        $this->note($request, $admin->id, 'Assigned to Sam Patel', 5);
        $this->note($request, null, 'Automated chase reminder sent', 1);

        $this->get(route('admin.requests.show', $request))
            ->assertSee('History <span class="seg-count">2</span>', false)
            ->assertSee('See all in History');
    }

    public function test_with_no_notes_there_is_no_list_and_no_count(): void
    {
        $request = $this->request();
        $this->loginAsAdmin();

        $html = $this->get(route('admin.requests.show', $request))->assertSuccessful()->getContent();

        $this->assertStringNotContainsString('data-recent-notes', $html);
        $this->assertStringNotContainsString('History (', $html);
    }
}
