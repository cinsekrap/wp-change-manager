<?php

namespace Tests\Feature;

use App\Models\ChangeRequest;
use App\Models\ChangeRequestItemSite;
use App\Models\SharedPage;
use App\Models\Site;
use App\Models\SiteGroup;
use App\Models\WordpressPageValue;
use App\Services\SharedPageMatcher;
use App\Services\WordpressConnector;
use App\Support\ThemeContentTypes;
use Tests\TestCase;

/**
 * The ACME Change end of the WordPress connector. A website's plugin, with
 * its key, fetches the approved changes waiting for it and says how each
 * went. Nothing here ever connects to WordPress.
 */
class WordpressConnectorTest extends TestCase
{
    private Site $lancs;

    private Site $warks;

    protected function setUp(): void
    {
        parent::setUp();
        ThemeContentTypes::apply(['needs']);

        $group = SiteGroup::create(['name' => 'Child and family']);
        $this->lancs = Site::create(['name' => 'Lancashire', 'domain' => 'lancs.test', 'is_active' => true, 'site_group_id' => $group->id]);
        $this->warks = Site::create(['name' => 'Warwickshire', 'domain' => 'warks.test', 'is_active' => true, 'site_group_id' => $group->id]);
        $this->listPage($this->lancs->id, 'https://lancs.test/needs/sleep/', 'Sleep', 'needs');
        $this->listPage($this->warks->id, 'https://warks.test/needs/sleep/', 'Sleep', 'needs');
        app(SharedPageMatcher::class)->match($group);
    }

    private function key(Site $site): string
    {
        $code = app(WordpressConnector::class)->newKey($site);

        return json_decode(base64_decode(strtr($code, '-_', '+/')), true)['key'];
    }

    /** What the plugin sends just before reporting a change made: the page's fields now. */
    private function pageSays(string $key, array $fields, string $path = '/needs/sleep/'): void
    {
        $this->postJson('/connector/v1/pages', ['pages' => [[
            'path' => $path, 'post_id' => 12, 'post_type' => 'needs', 'fields' => $fields,
        ]]], ['Authorization' => 'Bearer '.$key])->assertOk();
    }

    private function approvedRequest(array $items, string $status = 'approved'): ChangeRequest
    {
        $request = ChangeRequest::create([
            'reference' => ChangeRequest::generateReference(), 'request_type' => 'change',
            'site_id' => $this->lancs->id, 'page_url' => 'https://lancs.test/needs/sleep/', 'page_title' => 'Sleep',
            'cpt_slug' => 'needs', 'status' => $status, 'priority' => 'normal',
            'requester_name' => 'Jane Doe', 'requester_email' => 'jane@example.com',
        ]);
        foreach ($items as $i => $item) {
            $request->items()->create($item + ['sort_order' => $i, 'action_type' => 'change']);
        }
        $request->additionalSites()->attach($this->warks->id, ['page_url' => 'https://warks.test/needs/sleep/']);

        return $request->fresh();
    }

    public function test_the_connection_code_carries_the_address_key_and_signing_key_and_only_a_hash_is_kept(): void
    {
        $code = app(WordpressConnector::class)->newKey($this->lancs);
        $data = json_decode(base64_decode(strtr($code, '-_', '+/')), true);

        $this->assertSame(1, $data['v']);
        $this->assertStringStartsWith('acme_', $data['key']);
        $this->assertSame(SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES, strlen(base64_decode($data['public_key'])));
        $this->assertSame(hash('sha256', $data['key']), $this->lancs->fresh()->plugin_key_hash);
        $this->assertStringNotContainsString($data['key'], json_encode($this->lancs->fresh()));
    }

    public function test_a_wrong_or_missing_key_is_refused(): void
    {
        $this->getJson('/connector/v1/changes')->assertUnauthorized();
        $this->getJson('/connector/v1/changes', ['Authorization' => 'Bearer acme_nope'])->assertUnauthorized();
    }

    public function test_the_list_is_signed_and_maps_sections_to_the_themes_fields(): void
    {
        $this->approvedRequest([
            ['content_area' => 'Introduction', 'description' => 'New intro.', 'current_content' => 'Old intro.'],
            ['content_area' => 'Questions and answers #2', 'action_type' => 'add', 'description' => "**Question:** Is it normal?\n**Answer:** Yes.\nIt often is."],
            ['content_area' => 'Useful links', 'action_type' => 'add', 'description' => "**Title:** NHS\n**Link:** https://www.nhs.uk/"],
            ['content_area' => 'Downloads', 'description' => 'leaflet.pdf'],
        ]);
        $this->approvedRequest([['content_area' => 'Introduction', 'description' => 'x', 'current_content' => 'y']], 'referred');

        $response = $this->getJson('/connector/v1/changes', ['Authorization' => 'Bearer '.$this->key($this->lancs)])->assertOk();

        $body = $response->getContent();
        $public = app(WordpressConnector::class)->publicKey();
        $this->assertTrue(sodium_crypto_sign_verify_detached(base64_decode($response->headers->get('X-Acme-Signature')), $body, $public));

        $changes = collect($response->json('changes'))->keyBy('section');
        $this->assertCount(4, $changes, 'only approved requests');
        $this->assertSame('/needs/sleep/', $changes['Introduction']['page']['path']);
        $this->assertSame(['type' => 'text', 'key' => 'field_6981dafec618c', 'parent' => null, 'value' => 'New intro.', 'was' => 'Old intro.'], $changes['Introduction']['operation']);

        $qa = $changes['Questions and answers #2']['operation'];
        $this->assertSame('field_6989b008bb354', $qa['key']);
        $this->assertSame(['field_6989b0b2bb356' => 'Is it normal?', 'field_6989b0c0bb357' => "Yes.\nIt often is."], $qa['value']);

        $link = $changes['Useful links']['operation'];
        $this->assertSame('field_69830f2e54db1', $link['parent']);
        $this->assertSame(['url' => 'https://www.nhs.uk/', 'title' => 'NHS', 'target' => ''], $link['value']['field_69831a7981c67']);

        $this->assertNull($changes['Downloads']['operation'], 'files are made by hand');
        $this->assertContains('field_69830f2e54db1', $response->json('read_fields.needs'));
    }

    public function test_a_website_in_the_group_gets_only_the_shared_sections(): void
    {
        $this->approvedRequest([
            ['content_area' => 'Introduction', 'description' => 'New intro.', 'current_content' => 'Old.'],
            ['content_area' => 'Local useful links #1', 'action_type' => 'add', 'description' => '**Title:** Lancs only'],
        ]);

        $changes = $this->getJson('/connector/v1/changes', ['Authorization' => 'Bearer '.$this->key($this->warks)])->json('changes');

        $this->assertSame(['Introduction'], array_column($changes, 'section'));
        $this->assertSame('/needs/sleep/', $changes[0]['page']['path']);
    }

    public function test_results_tick_off_each_website_and_each_change(): void
    {
        $request = $this->approvedRequest([
            ['content_area' => 'Introduction', 'description' => 'New intro.', 'current_content' => 'Old.'],
            ['content_area' => 'Local useful links #1', 'action_type' => 'add', 'description' => '**Title:** Lancs only'],
        ]);
        [$intro, $local] = $request->items;
        $lancsKey = $this->key($this->lancs);
        $warksKey = $this->key($this->warks);
        $this->pageSays($lancsKey, ['field_6981dafec618c' => '<p>New intro.</p>']);
        $this->pageSays($warksKey, ['field_6981dafec618c' => '<p>New intro.</p>']);

        $this->postJson('/connector/v1/results', ['by' => 'Sam Editor', 'results' => [
            ['id' => $intro->id, 'status' => 'applied'],
            ['id' => $local->id, 'status' => 'skipped', 'note' => 'Link is broken'],
        ]], ['Authorization' => 'Bearer '.$lancsKey])->assertOk()->assertJson(['recorded' => 2]);

        $request->refresh();
        $this->assertNull($request->applied_at, 'a skip leaves the website open');
        $this->assertStringContainsString('Link is broken', $request->notes()->latest('id')->value('note'));

        // Warwickshire only has the shared change, and a change for Lancashire can't be reported by it.
        $this->postJson('/connector/v1/results', ['results' => [
            ['id' => $intro->id, 'status' => 'applied'],
            ['id' => $local->id, 'status' => 'applied'],
        ]], ['Authorization' => 'Bearer '.$warksKey])->assertOk()->assertJson(['recorded' => 1]);

        $this->assertNotNull($request->additionalSites()->first()->pivot->applied_at);
        $this->assertSame('done', $intro->fresh()->status, 'made on both websites');

        // The skipped one is made by hand on Lancashire after all.
        $this->postJson('/connector/v1/results', ['results' => [['id' => $local->id, 'status' => 'by_hand']]], ['Authorization' => 'Bearer '.$lancsKey]);
        $this->assertNotNull($request->fresh()->applied_at);
        $this->assertSame(3, ChangeRequestItemSite::count());
        $this->assertSame('done', $request->fresh()->status, 'made on every website, so done');

        // Nothing left waiting for either.
        $this->assertSame([], $this->getJson('/connector/v1/changes', ['Authorization' => 'Bearer '.$lancsKey])->json('changes'));
    }

    public function test_a_change_reported_made_only_counts_once_the_page_shows_it(): void
    {
        $request = $this->approvedRequest([['content_area' => 'Introduction', 'description' => 'New intro.', 'current_content' => 'Old.']]);
        $request->additionalSites()->detach();
        $intro = $request->items->first();
        $key = $this->key($this->lancs);
        $this->pageSays($key, ['field_6981dafec618c' => '<p>Old.</p>']);

        $this->postJson('/connector/v1/results', ['by' => 'Sam Editor', 'results' => [['id' => $intro->id, 'status' => 'applied']]],
            ['Authorization' => 'Bearer '.$key])->assertOk()->assertJson(['recorded' => 1]);

        $this->assertSame('unconfirmed', ChangeRequestItemSite::sole()->status);
        $request->refresh();
        $this->assertNull($request->applied_at, 'not ticked off');
        $this->assertNotSame('done', $request->status);
        $this->assertStringContainsString("the page doesn't show it yet", $request->notes()->latest('id')->value('note'));
        $waiting = $this->getJson('/connector/v1/changes', ['Authorization' => 'Bearer '.$key])->json('changes');
        $this->assertCount(1, $waiting, 'still on the WordPress list');
        $this->assertTrue($waiting[0]['unconfirmed']);

        // The page's new wording arrives: now it counts.
        $this->pageSays($key, ['field_6981dafec618c' => '<p>New   intro.</p>']);
        $this->assertSame('applied', ChangeRequestItemSite::sole()->status);
        $this->assertNotNull($request->fresh()->applied_at);
        $this->assertSame('done', $request->fresh()->status);
        $this->assertSame([], $this->getJson('/connector/v1/changes', ['Authorization' => 'Bearer '.$key])->json('changes'));
    }

    public function test_an_added_entry_counts_when_the_page_has_it_and_a_removed_one_when_it_has_gone(): void
    {
        $request = $this->approvedRequest([
            ['content_area' => 'Questions and answers', 'action_type' => 'add', 'description' => "**Question:** Is it normal?\n**Answer:** Yes, very."],
            ['content_area' => 'Questions and answers', 'action_type' => 'delete', 'description' => "**Question:** Old question?\n**Answer:** Old answer."],
        ]);
        $request->additionalSites()->detach();
        [$add, $remove] = $request->items;
        $key = $this->key($this->lancs);
        $this->pageSays($key, ['field_6989b008bb354' => [
            ['field_6989b0b2bb356' => 'Is it normal?', 'field_6989b0c0bb357' => '<p>Yes, very.</p>'],
            ['field_6989b0b2bb356' => 'Old question?', 'field_6989b0c0bb357' => 'Old answer.'],
        ]]);

        $this->postJson('/connector/v1/results', ['results' => [
            ['id' => $add->id, 'status' => 'applied'], ['id' => $remove->id, 'status' => 'applied'],
        ]], ['Authorization' => 'Bearer '.$key])->assertOk();

        $this->assertSame('applied', $add->siteResults()->sole()->status);
        $this->assertSame('unconfirmed', $remove->siteResults()->sole()->status, 'the old entry is still there');
    }

    public function test_page_values_are_stored_for_known_fields_only(): void
    {
        $this->postJson('/connector/v1/pages', ['pages' => [[
            'path' => '/needs/Sleep', 'post_id' => 12, 'post_type' => 'needs', 'modified' => '2026-12-18T09:00:00+00:00',
            'fields' => ['field_6981dafec618c' => 'Intro now.', 'field_secret' => 'not wanted'],
        ]]], ['Authorization' => 'Bearer '.$this->key($this->lancs)])->assertOk()->assertJson(['stored' => 1]);

        $stored = WordpressPageValue::first();
        $this->assertSame('/needs/sleep/', $stored->path);
        $this->assertSame(['field_6981dafec618c' => 'Intro now.'], $stored->fields);

        $this->postJson('/connector/v1/pages', ['pages' => [[
            'path' => '/x/', 'post_id' => 1, 'post_type' => 'post', 'fields' => [],
        ]]], ['Authorization' => 'Bearer '.$this->key($this->lancs)])->assertUnprocessable();
    }

    public function test_only_super_admins_make_connection_codes_and_the_code_is_shown_once(): void
    {
        $this->loginAsAdmin(['role' => 'editor']);
        $this->post(route('admin.sites.connector-key', $this->lancs))->assertForbidden();

        $this->loginAsAdmin();
        $this->post(route('admin.sites.connector-key', $this->lancs))->assertSessionHas('connection_code');
        $this->get(route('admin.sites.edit', $this->lancs))->assertOk()->assertSee('Connected.');
        $this->get(route('admin.connector.plugin'))->assertOk()->assertDownload('acme-change-connector.zip');
    }

    public function test_websites_are_told_the_plugin_version_and_can_download_it_with_their_key(): void
    {
        $key = $this->key($this->lancs);
        $info = $this->getJson('/connector/v1/plugin', ['Authorization' => 'Bearer '.$key])->assertOk();

        $this->assertSame(\App\Support\ConnectorPlugin::version(), $info->json('version'));
        $this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/', $info->json('version'));
        $this->assertTrue(sodium_crypto_sign_verify_detached(
            base64_decode($info->headers->get('X-Acme-Signature')), $info->getContent(), app(WordpressConnector::class)->publicKey(),
        ), 'the checksum is signed');

        $this->get($info->json('package'))->assertUnauthorized();
        $download = $this->get($info->json('package'), ['Authorization' => 'Bearer '.$key])->assertOk();
        $file = $download->baseResponse->getFile()->getPathname();
        $this->assertSame($info->json('sha256'), hash_file('sha256', $file), 'the download is the file the checksum is for');

        $zip = new \ZipArchive;
        $zip->open($file);
        $this->assertNotFalse($zip->locateName('acme-change-connector/acme-change-connector.php'));
        $this->assertNotFalse($zip->locateName('acme-change-connector/includes/class-updater.php'));
        $zip->close();
    }

    public function test_the_plugin_header_and_constant_agree_and_updates_come_from_acme_change(): void
    {
        $main = file_get_contents(base_path('wordpress/acme-change-connector/acme-change-connector.php'));

        $this->assertStringContainsString("define( 'ACME_CONNECTOR_VERSION', '".\App\Support\ConnectorPlugin::version()."' );", $main);
        $this->assertStringContainsString('Update URI:        https://acme-change-connector', $main, 'never updated from WordPress.org');
    }

    public function test_the_signing_key_is_kept_encrypted_and_never_exported(): void
    {
        app(WordpressConnector::class)->publicKey();

        $raw = \Illuminate\Support\Facades\DB::table('settings')->where('key', 'connector_signing_key')->value('value');
        $this->assertNotNull($raw);
        $pair = base64_decode(\Illuminate\Support\Facades\Crypt::decryptString($raw));
        $this->assertSame(SODIUM_CRYPTO_SIGN_KEYPAIRBYTES, strlen($pair), 'stored encrypted');
        $this->assertNotContains('connector_signing_key', \App\Models\Setting::portableKeys());
    }
}
