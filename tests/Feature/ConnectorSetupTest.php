<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\WordpressPageValue;
use App\Services\WordpressConnector;
use App\Support\ConnectorPlugin;
use App\Support\ConnectorSetup;
use App\Support\ThemeContentTypes;
use Tests\TestCase;

/**
 * Setting up the plugin without copying codes: the plugin's Connect button
 * sends a super admin here to approve the website, and the browser carries a
 * one-time pass back, which the plugin swaps for the website's key. A
 * checklist ticks each setup step off as ACME Change sees it work.
 */
class ConnectorSetupTest extends TestCase
{
    private Site $site;

    private const RETURN = 'https://www.lancs.test/wp-admin/admin-post.php?action=acme_connector_finish';

    private const STATE = 'abcdefghijklmnopqrstuvwxyz123456';

    protected function setUp(): void
    {
        parent::setUp();
        ThemeContentTypes::apply(['needs']);
        $this->site = Site::create(['name' => 'Lancashire', 'domain' => 'lancs.test', 'is_active' => true]);
    }

    private function approve(): string
    {
        $this->post(route('admin.connector.approve'), ['site_id' => $this->site->id, 'return' => self::RETURN, 'state' => self::STATE])
            ->assertRedirect(route('admin.connector.returning'));
        $page = $this->get(route('admin.connector.returning'))->assertOk();
        preg_match('/id="back-to-wordpress" href="([^"]+)"/', $page->getContent(), $m);
        $back = html_entity_decode($m[1]);
        $this->assertStringStartsWith(self::RETURN.'&', $back, 'back to the same WordPress page');
        parse_str(parse_url($back, PHP_URL_QUERY), $query);
        $this->assertSame(self::STATE, $query['state']);

        return $query['acme_grant'];
    }

    public function test_only_super_admins_approve_a_connection(): void
    {
        $this->loginAsAdmin(['role' => 'editor']);
        $this->get(route('admin.connector.connect', ['return' => self::RETURN, 'state' => self::STATE]))->assertForbidden();
        $this->post(route('admin.connector.approve'), ['site_id' => $this->site->id, 'return' => self::RETURN, 'state' => self::STATE])->assertForbidden();
    }

    public function test_the_connect_page_finds_the_website_by_its_address(): void
    {
        $this->loginAsAdmin();

        $this->get(route('admin.connector.connect', ['return' => self::RETURN, 'state' => self::STATE]))
            ->assertOk()->assertSee('Connect <strong>www.lancs.test</strong> to ACME Change as <strong>Lancashire</strong>?', false);

        $this->get(route('admin.connector.connect', ['return' => 'https://elsewhere.test/wp-admin/admin-post.php', 'state' => self::STATE]))
            ->assertOk()->assertSee('No website in ACME Change has the address')->assertDontSee('Connect Lancashire');
    }

    public function test_a_connection_only_goes_back_to_that_websites_own_address(): void
    {
        $this->loginAsAdmin();

        $this->post(route('admin.connector.approve'), ['site_id' => $this->site->id, 'return' => 'https://evil.test/steal', 'state' => self::STATE])
            ->assertStatus(422);
        $this->post(route('admin.connector.approve'), ['site_id' => $this->site->id, 'return' => 'http://lancs.test/wp-admin/x', 'state' => 'short'])
            ->assertSessionHasErrors('state');
    }

    public function test_the_one_time_pass_becomes_a_working_connection_once(): void
    {
        $this->loginAsAdmin();
        $grant = $this->approve();

        $claim = $this->postJson('/connector/v1/claim', ['grant' => $grant])->assertOk();
        $code = json_decode(base64_decode(strtr($claim->json('code'), '-_', '+/')), true);
        $this->assertSame(rtrim(config('app.url'), '/'), $code['url']);
        $this->assertSame('Lancashire', $code['site']);
        $this->assertTrue(sodium_crypto_sign_verify_detached(
            base64_decode($claim->headers->get('X-Acme-Signature')), $claim->getContent(), base64_decode($code['public_key']),
        ), 'signed, so the plugin can check it');

        $this->getJson('/connector/v1/changes', ['Authorization' => 'Bearer '.$code['key']])->assertOk();
        $this->postJson('/connector/v1/claim', ['grant' => $grant])->assertNotFound();
        $this->postJson('/connector/v1/claim', ['grant' => 'acmeg_made-up'])->assertNotFound();
        $this->assertDatabaseHas('audit_logs', ['description' => "Approved connecting Lancashire's WordPress"]);
    }

    public function test_the_plugin_reports_how_it_is_set_up(): void
    {
        $code = app(WordpressConnector::class)->newKey($this->site);
        $key = json_decode(base64_decode(strtr($code, '-_', '+/')), true)['key'];
        $status = [
            'version' => '1.2.0', 'wordpress' => '7.2', 'php' => '8.5.1', 'auto_update' => true,
            'permissions' => [['post_type' => 'locations', 'label' => 'Locations', 'missing' => ['administrator']]],
        ];

        $this->postJson('/connector/v1/status', $status)->assertUnauthorized();
        $this->postJson('/connector/v1/status', $status, ['Authorization' => 'Bearer '.$key])->assertOk();

        $this->assertSame('8.5.1', $this->site->fresh()->connector_status['php']);
        $this->assertNotNull($this->site->fresh()->connector_status_at);
    }

    public function test_the_checklist_ticks_itself_off(): void
    {
        $this->loginAsAdmin();
        $page = $this->get(route('admin.sites.wordpress-setup', $this->site))->assertOk()->assertSee('Download the plugin')
            ->assertSee('https://lancs.test/wp-admin/plugin-install.php?tab=upload', false);
        $this->assertFalse(collect(ConnectorSetup::steps($this->site))->firstWhere('key', 'connect')['done']);

        app(WordpressConnector::class)->newKey($this->site);
        $this->site->forceFill([
            'plugin_seen_at' => now(),
            'connector_status' => ['version' => ConnectorPlugin::version(), 'auto_update' => true, 'permissions' => [
                ['post_type' => 'locations', 'label' => 'Locations', 'missing' => ['administrator', 'editor']],
            ]],
        ])->save();
        WordpressPageValue::create(['site_id' => $this->site->id, 'path' => '/needs/sleep/', 'path_hash' => WordpressPageValue::hashOf('/needs/sleep/'), 'post_id' => 1, 'post_type' => 'needs', 'fields' => []]);

        $steps = collect(ConnectorSetup::steps($this->site->fresh()))->keyBy('key');
        $this->assertTrue($steps['connect']['done']);
        $this->assertTrue($steps['pages']['done']);
        $this->assertTrue($steps['updates']['done']);
        $this->assertFalse($steps['permissions']['done'], 'administrators would be refused');
        $this->assertSame(["Locations: Administrators and Editors can't edit these"], $steps['permissions']['problems']);

        $json = $this->getJson(route('admin.sites.wordpress-setup.status', $this->site))->assertOk();
        $this->assertFalse($json->json('done'));
        $this->assertStringContainsString('Give administrators these permissions', $json->json('html'));

        $this->site->forceFill(['connector_status' => ['version' => ConnectorPlugin::version(), 'auto_update' => true, 'permissions' => [
            ['post_type' => 'events', 'label' => 'Events', 'missing' => ['editor']],
        ]]])->save();
        $this->assertTrue(collect(ConnectorSetup::steps($this->site->fresh()))->firstWhere('key', 'permissions')['done'], 'editors kept off on purpose is fine');
        $this->assertTrue(ConnectorSetup::allDone($this->site->fresh()));
        $this->get(route('admin.sites.wordpress-setup', $this->site))->assertSee('Lancashire is set up.');
    }

    public function test_the_download_knows_where_to_connect(): void
    {
        $zip = new \ZipArchive;
        $zip->open(ConnectorPlugin::zip());
        $this->assertSame(rtrim(config('app.url'), '/')."\n", $zip->getFromName('acme-change-connector/'.ConnectorPlugin::ADDRESS_FILE));
        $this->assertNotFalse($zip->locateName('acme-change-connector/includes/class-status.php'));
        $zip->close();
    }
}
