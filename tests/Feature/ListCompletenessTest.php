<?php

namespace Tests\Feature;

use App\Models\ChangeRequest;
use App\Models\Setting;
use App\Models\Site;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Guards against the failure this codebase keeps repeating: a list written out by
 * hand that silently falls behind the source of truth it duplicates.
 *
 * Every assertion here corresponds to a bug that actually shipped — raw
 * "Awaiting_funding" labels, a preview panel twelve templates behind, a tracking
 * page whose explainer card vanished for the whole content lane.
 */
class ListCompletenessTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    public function test_every_status_has_a_label_and_a_colour(): void
    {
        foreach (ChangeRequest::STATUSES as $status) {
            $this->assertArrayHasKey($status, ChangeRequest::STATUS_COLORS, "No badge colour for '{$status}'");
            // A slug reaching the UI is the bug; a single-word status like "Done"
            // is legitimately its own label.
            $this->assertStringNotContainsString('_', ChangeRequest::statusLabel($status),
                "'{$status}' renders with an underscore");
        }
    }

    public function test_the_dashboard_buckets_account_for_every_live_status(): void
    {
        // Statuses the tiles deliberately exclude.
        $terminal = ChangeRequest::TERMINAL_STATUSES;

        $counted = array_merge(
            ['requested', 'requires_referral', 'suggested'],
            ['referred', 'approved', 'training', 'trained', 'scheduled',
             'scoped', 'in_progress', 'awaiting_approval',
             'on_hold', 'awaiting_user'],
            // Bugs and ideas: open, so counted wherever open work is.
            ['investigating', 'confirmed', 'planned', 'in_development'],
        );

        $uncounted = array_diff(ChangeRequest::STATUSES, $counted, $terminal);

        $this->assertSame([], array_values($uncounted),
            'These statuses appear in no dashboard tile, so live work is invisible: '.implode(', ', $uncounted));
    }

    public function test_the_public_tracking_page_explains_every_status(): void
    {
        $site = Site::create(['name' => 'HCRG', 'domain' => 'hcrg.test', 'is_active' => true]);
        $missing = [];

        foreach (ChangeRequest::STATUSES as $status) {
            $request = ChangeRequest::create([
                'reference' => 'CR-'.strtoupper(bin2hex(random_bytes(4))),
                'request_type' => match (true) {
                    in_array($status, ChangeRequest::CONTENT_ONLY_STATUSES) => 'content',
                    in_array($status, ChangeRequest::ISSUE_ONLY_STATUSES) => 'bug',
                    default => 'change',
                },
                'site_id' => $site->id,
                'page_url' => '/a-page',
                'page_title' => 'A page',
                'cpt_slug' => 'pages',
                'status' => $status,
                'requester_name' => 'Jane Doe',
                'requester_email' => 'jane@example.com',
            ]);

            $html = $this->get(\App\Http\Controllers\PublicSite\TrackingController::signedUrl($request))
                ->assertSuccessful()
                ->getContent();

            // The explainer card is behind @if($explainer); with no entry it vanishes
            // and the requester gets a bare badge with no explanation.
            if (!str_contains($html, 'data-status-explainer')) {
                $missing[] = $status;
            }
        }

        $this->assertSame([], $missing, 'No tracking explainer for: '.implode(', ', $missing));
    }

    public function test_the_bulk_menu_offers_only_statuses_the_endpoint_accepts(): void
    {
        $this->loginAsAdmin();

        $html = $this->get(route('admin.requests.index'))->assertSuccessful()->getContent();

        foreach (array_merge(ChangeRequest::SLA_PAUSED_STATUSES, ['declined', 'cancelled', 'scheduled']) as $status) {
            // These need a reason or a date a bulk action cannot carry, so the
            // controller 422s them — offering them in the menu is a dead end.
            $this->assertStringNotContainsString(
                "bulkChangeStatus('{$status}'",
                $html,
                "The bulk menu offers '{$status}', which BulkActionController rejects"
            );
        }
    }

    public function test_the_bulk_menu_renders_canonical_labels(): void
    {
        $this->loginAsAdmin();

        $html = $this->get(route('admin.requests.index'))->assertSuccessful()->getContent();

        foreach (\App\Http\Controllers\Admin\BulkActionController::STATUSES as $status) {
            $this->assertStringContainsString(
                'data-bulk-status="'.$status.'" data-label="'.e(ChangeRequest::statusLabel($status)).'" data-label-content="'.e(ChangeRequest::statusLabel($status, 'content')).'"',
                $html,
                "The bulk menu does not render the canonical label for '{$status}'"
            );
        }
    }

    public function test_every_upload_type_offers_only_extensions_the_server_accepts(): void
    {
        // Extension → MIME, as the server detects them.
        $map = [
            'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif',
            'pdf' => 'application/pdf', 'doc' => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'xls' => 'application/vnd.ms-excel',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            'mp4' => 'video/mp4', 'mov' => 'video/quicktime', 'webm' => 'video/webm', 'avi' => 'video/x-msvideo',
        ];

        // Offering an extension the server rejects means the picker accepts the
        // file and the upload then dies with a raw validator message.
        foreach (\App\Support\UploadRules::CATEGORIES as $key => $category) {
            foreach ($category['extensions'] as $ext) {
                $ext = ltrim($ext, '.');
                $this->assertArrayHasKey($ext, $map, "{$key} offers .{$ext}, which has no known type");
                $this->assertContains($map[$ext], $category['mimes'], "{$key} offers .{$ext} but doesn't accept {$map[$ext]}");
            }
        }
    }

    public function test_no_uploader_hard_codes_its_own_file_list(): void
    {
        // Every accept list comes from the upload settings, so switching a type
        // off reaches every picker.
        foreach (glob(resource_path('views/public/partials/wizard/*.blade.php')) as $file) {
            preg_match_all('/accept="([^"]+)"/', file_get_contents($file), $matches);
            foreach ($matches[1] as $accept) {
                $this->assertStringContainsStringIgnoringCase('uploadRules', $accept, basename($file).' hard-codes accept="'.$accept.'"');
            }
            $this->assertStringNotContainsString('128 * 1024 * 1024', file_get_contents($file), basename($file).' hard-codes the 128MB limit');
        }
    }

    public function test_the_sensitive_key_list_has_exactly_one_definition(): void
    {
        $config = file_get_contents(app_path('Http/Controllers/Admin/ConfigController.php'));

        // The config export decrypts on read, so a hand-copy that misses a secret
        // writes it in plaintext into a downloadable file.
        $this->assertStringNotContainsString("'mail_password',", $config,
            'ConfigController hand-copies the encrypted-key list instead of deriving it from Setting.');
        $this->assertContains('mail_password', Setting::encryptedKeys());
    }
}
