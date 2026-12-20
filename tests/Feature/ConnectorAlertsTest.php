<?php

namespace Tests\Feature;

use App\Models\ChangeRequestItemSite;
use App\Models\EmailLog;
use App\Models\Site;
use App\Models\User;
use App\Services\ConnectorAlerts;
use App\Services\WordpressConnector;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Super admins hear when something changes with a website's WordPress
 * connection, so a copied connection code being used gets noticed.
 */
class ConnectorAlertsTest extends TestCase
{
    private Site $site;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['cache.default' => 'database']);
        $this->site = Site::create(['name' => 'Lancashire', 'domain' => 'lancs.test', 'is_active' => true]);
        User::factory()->create(['role' => 'editor', 'email' => 'editor@example.com']);
    }

    private function alerts(): \Illuminate\Support\Collection
    {
        return EmailLog::where('mailable_class', 'ConnectorAlert')->get();
    }

    private function keyFor(Site $site): string
    {
        $code = app(WordpressConnector::class)->newKey($site);

        return json_decode(base64_decode(strtr($code, '-_', '+/')), true)['key'];
    }

    public function test_making_a_code_and_disconnecting_tell_the_super_admins_only(): void
    {
        $admin = $this->loginAsAdmin(['name' => 'Nina Admin', 'email' => 'nina@example.com']);

        $this->post(route('admin.sites.connector-key', $this->site))->assertRedirect();
        $made = $this->alerts();
        $this->assertSame(['nina@example.com'], $made->pluck('recipient_email')->all(), 'super admins, not editors');
        $this->assertStringContainsString('Lancashire: WordPress connection connection code made', $made->first()->subject);

        $this->delete(route('admin.sites.connector-disconnect', $this->site))->assertRedirect();
        $this->assertStringContainsString('disconnected', $this->alerts()->last()->subject);
        $this->assertDatabaseHas('audit_logs', ['description' => 'WordPress connection for Lancashire: disconnected. Its WordPress was disconnected by Nina Admin. The plugin there can no longer fetch changes.']);
    }

    public function test_calls_from_a_new_address_are_flagged_once_an_hour(): void
    {
        User::factory()->create(['role' => 'super_admin', 'email' => 'nina@example.com']);
        $key = $this->keyFor($this->site);
        $call = fn (string $ip) => $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->getJson('/connector/v1/changes', ['Authorization' => 'Bearer '.$key])->assertOk();

        $call('198.51.100.20');
        $call('198.51.100.20');
        $this->assertCount(0, $this->alerts(), 'the first address is just remembered');
        $this->assertSame('198.51.100.20', $this->site->fresh()->plugin_last_ip);

        $call('203.0.113.7');
        $this->assertCount(1, $this->alerts());
        $this->assertStringContainsString('used from a new address', $this->alerts()->first()->subject);

        $call('203.0.113.8');
        $this->assertCount(1, $this->alerts(), 'one an hour');

        // A new connection forgets the old address.
        $this->keyFor($this->site);
        $this->assertNull($this->site->fresh()->plugin_last_ip);
    }

    public function test_a_burst_of_results_is_flagged(): void
    {
        User::factory()->create(['role' => 'super_admin', 'email' => 'nina@example.com']);
        $request = \App\Models\ChangeRequest::create([
            'reference' => 'WCR-BURST', 'request_type' => 'change', 'site_id' => $this->site->id, 'page_url' => 'https://lancs.test/x/', 'cpt_slug' => 'needs',
            'status' => 'approved', 'priority' => 'normal', 'requester_name' => 'Jane', 'requester_email' => 'jane@example.com',
        ]);
        foreach (range(1, ConnectorAlerts::BURST + 1) as $i) {
            $item = $request->items()->create(['content_area' => "Part $i", 'action_type' => 'change', 'description' => 'x', 'sort_order' => $i]);
            ChangeRequestItemSite::create(['change_request_item_id' => $item->id, 'site_id' => $this->site->id, 'status' => 'by_hand']);
        }

        app(ConnectorAlerts::class)->checkBurst($this->site);
        app(ConnectorAlerts::class)->checkBurst($this->site);

        $this->assertCount(1, $this->alerts());
        $this->assertStringContainsString('reporting a lot of changes', $this->alerts()->first()->subject);
    }
}
