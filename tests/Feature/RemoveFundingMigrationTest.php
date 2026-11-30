<?php

namespace Tests\Feature;

use App\Models\ChangeRequest;
use App\Models\Setting;
use App\Models\Site;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Funding approval was removed. Content that was waiting on it must not be left
 * in a status the tool no longer offers.
 */
class RemoveFundingMigrationTest extends TestCase
{
    private function runMigration(): void
    {
        (require database_path('migrations/2026_11_30_000001_remove_funding.php'))->up();
    }

    private function content(array $overrides = []): ChangeRequest
    {
        $site = Site::firstOrCreate(['domain' => 'hcrg.test'], ['name' => 'HCRG', 'is_active' => true]);

        $request = ChangeRequest::create(array_merge([
            'reference' => 'CR-'.strtoupper(bin2hex(random_bytes(3))),
            'request_type' => 'content',
            'site_id' => $site->id,
            'page_url' => 'new-content',
            'cpt_slug' => 'content',
            'status' => 'scoped',
            'requester_name' => 'Jane Doe',
            'requester_email' => 'jane@example.com',
        ], $overrides));

        // Written straight to the table: the app no longer sets these statuses.
        DB::table('change_requests')->where('id', $request->id)->update(array_intersect_key(
            $overrides, array_flip(['status', 'previous_status'])
        ) ?: ['id' => $request->id]);

        return $request;
    }

    public function test_content_awaiting_funding_goes_back_to_sized_up_and_says_so(): void
    {
        $waiting = $this->content(['status' => 'awaiting_funding']);
        $writing = $this->content(['status' => 'in_progress']);

        $this->runMigration();

        $this->assertSame('scoped', $waiting->fresh()->status);
        $this->assertSame('in_progress', $writing->fresh()->status);

        $this->assertDatabaseHas('change_request_status_log', [
            'change_request_id' => $waiting->id,
            'old_status' => 'awaiting_funding',
            'new_status' => 'scoped',
        ]);
        $this->assertDatabaseMissing('change_request_status_log', ['change_request_id' => $writing->id]);
    }

    public function test_paused_requests_resume_to_sized_up(): void
    {
        $paused = $this->content(['status' => 'on_hold', 'previous_status' => 'awaiting_funding']);

        $this->runMigration();

        $this->assertSame('on_hold', $paused->fresh()->status);
        $this->assertSame('scoped', $paused->fresh()->previous_status);
    }

    public function test_funding_email_wording_and_storage_are_gone(): void
    {
        Setting::set('email_content_awaiting_funding_body', 'Custom wording.');
        Setting::set('email_content_published_body', 'Kept.');

        $this->runMigration();

        $this->assertNull(Setting::get('email_content_awaiting_funding_body'));
        $this->assertSame('Kept.', Setting::get('email_content_published_body'));

        foreach (['funding_round_items', 'funding_rounds', 'funding_approvers'] as $table) {
            $this->assertFalse(Schema::hasTable($table), "{$table} still exists");
        }
        $this->assertFalse(Schema::hasColumn('change_requests', 'estimated_hours'));
    }
}
