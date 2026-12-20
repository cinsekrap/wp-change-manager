<?php

namespace Tests\Feature;

use App\Models\ChangeRequest;
use App\Models\CptType;
use App\Models\Site;
use App\Models\WordpressDraft;
use App\Services\WordpressConnector;
use App\Support\ThemeContentTypes;
use Tests\TestCase;

/**
 * New content made into a draft post by the WordPress plugin: signed off,
 * drafted with every section it can place, then published by an editor,
 * which puts it live. Nothing is published from ACME Change.
 */
class NewContentDraftTest extends TestCase
{
    private Site $lancs;

    private Site $warks;

    protected function setUp(): void
    {
        parent::setUp();
        ThemeContentTypes::apply(['needs', 'latest']);
        CptType::where('slug', 'needs')->update(['content_kinds' => json_encode(['situation_support'])]);
        CptType::where('slug', 'latest')->update(['content_kinds' => json_encode(['blog_post'])]);

        $this->lancs = Site::create(['name' => 'Lancashire', 'domain' => 'lancs.test', 'is_active' => true, 'has_content_designer' => true]);
        $this->warks = Site::create(['name' => 'Warwickshire', 'domain' => 'warks.test', 'is_active' => true, 'has_content_designer' => true]);
    }

    private function key(Site $site): string
    {
        $code = app(WordpressConnector::class)->newKey($site);

        return json_decode(base64_decode(strtr($code, '-_', '+/')), true)['key'];
    }

    private function feed(Site $site): array
    {
        return $this->getJson('/connector/v1/changes', ['Authorization' => 'Bearer '.$this->key($site)])->assertOk()->json('new_content');
    }

    private function report(Site $site, array $results)
    {
        return $this->postJson('/connector/v1/drafts', ['by' => 'Ed Itor', 'results' => $results], ['Authorization' => 'Bearer '.$this->key($site)]);
    }

    /** A new need, signed off by a clinician. */
    private function need(string $status = 'approved', bool $signedOff = true, array $also = []): ChangeRequest
    {
        $request = ChangeRequest::create([
            'reference' => ChangeRequest::generateReference(), 'request_type' => 'content', 'content_type' => 'situation_support',
            'site_id' => $this->lancs->id, 'page_url' => '', 'cpt_slug' => 'needs', 'page_title' => 'Night terrors',
            'status' => $status, 'priority' => 'normal', 'requester_name' => 'Jane Doe', 'requester_email' => 'jane@example.com',
        ]);
        $fields = [
            'Introduction' => 'Night terrors are common in young children.',
            'Summary box' => ['Heading' => 'In short', 'Content' => 'They pass.', 'Disclaimer' => ''],
            'Questions and answers' => [
                ['Question' => 'Are they harmful?', 'Answer' => 'No.'],
                ['Question' => 'Should I wake my child?', 'Answer' => 'Usually not.'],
            ],
            'Useful links' => [['Title' => 'NHS', 'Description' => 'NHS advice', 'Link' => 'https://www.nhs.uk/']],
            'Local useful links' => [['Title' => 'Lancashire sleep clinic', 'Link' => 'https://lancs.test/sleep/']],
            'Self-help guides' => 'Bedtime routines',
        ];
        $request->update(['draft_fields' => $fields, 'draft_content' => ChangeRequest::renderDraftFields($request->contentFields(), $fields)] + $also);
        if ($signedOff) {
            $request->approvers()->create(['name' => 'Dr Helen', 'email' => 'helen@example.com', 'status' => 'approved',
                'approved_content_hash' => $request->fresh()->draftContentHash(), 'responded_at' => now()]);
        }

        return $request->fresh();
    }

    public function test_signed_off_content_is_listed_with_each_section_mapped_to_the_themes_fields(): void
    {
        $request = $this->need();
        $this->need('in_progress');
        $this->need('approved', signedOff: false);

        $new = $this->feed($this->lancs);
        $this->assertCount(1, $new);
        $this->assertSame($request->id, $new[0]['id']);
        $this->assertSame('Night terrors', $new[0]['title']);
        $this->assertSame('needs', $new[0]['post_type']);

        $fields = collect($new[0]['fields'])->keyBy('section');
        $this->assertSame(['type' => 'text', 'key' => 'field_6981dafec618c', 'parent' => null, 'value' => 'Night terrors are common in young children.'],
            collect($fields['Introduction'])->except('section')->all());
        $this->assertSame(['field_6992df365de34' => 'In short', 'field_6981e74009dd3' => 'They pass.'], $fields['Summary box']['value']);

        $qa = $fields['Questions and answers'];
        $this->assertSame('repeater', $qa['type']);
        $this->assertSame([
            ['field_6989b0b2bb356' => 'Are they harmful?', 'field_6989b0c0bb357' => 'No.'],
            ['field_6989b0b2bb356' => 'Should I wake my child?', 'field_6989b0c0bb357' => 'Usually not.'],
        ], $qa['rows']);

        // Links sit inside the theme's resources group, with the link as a link field.
        $this->assertSame('field_69830f2e54db1', $fields['Useful links']['parent']);
        $this->assertSame(['url' => 'https://www.nhs.uk/', 'title' => 'NHS', 'target' => ''], $fields['Useful links']['rows'][0]['field_69831a7981c67']);
        $this->assertSame('field_6aad09c3c843d', $fields['Local useful links']['key']);

        // Links to other pages can't be placed: an editor adds them.
        $this->assertSame([['section' => 'Self-help guides', 'text' => 'Bedtime routines']], $new[0]['by_hand']);
    }

    public function test_content_is_listed_on_every_website_it_goes_live_on(): void
    {
        $request = $this->need();
        $request->additionalSites()->attach($this->warks->id);
        $other = Site::create(['name' => 'Surrey', 'domain' => 'surrey.test', 'is_active' => true]);

        $this->assertCount(1, $this->feed($this->warks));
        $this->assertCount(0, $this->feed($other));
    }

    public function test_once_drafted_it_leaves_the_list_and_publishing_puts_it_live(): void
    {
        $request = $this->need();

        $this->report($this->lancs, [['id' => $request->id, 'status' => 'drafted', 'post_id' => 812]])->assertOk()->assertJson(['recorded' => 1]);
        $this->assertSame([], $this->feed($this->lancs));
        $this->assertDatabaseHas('wordpress_drafts', ['change_request_id' => $request->id, 'site_id' => $this->lancs->id, 'post_id' => 812, 'status' => 'drafted', 'by_name' => 'Ed Itor']);
        $this->assertSame('approved', $request->fresh()->status);

        $this->loginAsAdmin();
        $this->get(route('admin.requests.show', $request))->assertOk()->assertSee('Drafted in WordPress by Ed Itor');

        $this->report($this->lancs, [['id' => $request->id, 'status' => 'published', 'url' => 'https://lancs.test/needs/night-terrors/', 'title' => 'Night terrors']])->assertOk();

        $request->refresh();
        $this->assertSame('done', $request->status);
        $this->assertSame('https://lancs.test/needs/night-terrors/', $request->published_url);
        $this->assertSame('Night terrors', $request->published_title);
        $this->assertTrue($request->notes()->where('note', 'like', 'Live:%')->exists());
        $this->assertDatabaseHas('email_logs', ['change_request_id' => $request->id, 'recipient_email' => 'jane@example.com', 'mailable_class' => 'ContentPublished']);
    }

    public function test_it_goes_live_only_once_published_on_every_website(): void
    {
        $request = $this->need();
        $request->additionalSites()->attach($this->warks->id);

        foreach ([$this->lancs, $this->warks] as $i => $site) {
            $this->report($site, [['id' => $request->id, 'status' => 'drafted', 'post_id' => 100 + $i]]);
        }
        $this->report($this->lancs, [['id' => $request->id, 'status' => 'published', 'url' => 'https://lancs.test/needs/night-terrors/']]);
        $this->assertSame('approved', $request->fresh()->status);

        $this->report($this->warks, [['id' => $request->id, 'status' => 'published', 'url' => 'https://warks.test/needs/night-terrors/']]);
        $request->refresh()->load('additionalSites');
        $this->assertSame('done', $request->status);
        $this->assertSame('https://warks.test/needs/night-terrors/', $request->publishedFor($this->warks->id)['published_url']);
    }

    public function test_a_deleted_draft_can_be_drafted_again(): void
    {
        $request = $this->need();
        $this->report($this->lancs, [['id' => $request->id, 'status' => 'drafted', 'post_id' => 812]]);
        $this->report($this->lancs, [['id' => $request->id, 'status' => 'discarded']])->assertJson(['recorded' => 1]);

        $this->assertCount(1, $this->feed($this->lancs));
        $this->assertSame(0, WordpressDraft::count());
    }

    public function test_a_website_can_only_report_its_own_content_and_addresses_on_it(): void
    {
        $request = $this->need();

        // Not for Warwickshire.
        $this->report($this->warks, [['id' => $request->id, 'status' => 'drafted', 'post_id' => 5]])->assertJson(['recorded' => 0]);
        // Not published before it's drafted.
        $this->report($this->lancs, [['id' => $request->id, 'status' => 'published', 'url' => 'https://lancs.test/x/']])->assertJson(['recorded' => 0]);

        $this->report($this->lancs, [['id' => $request->id, 'status' => 'drafted', 'post_id' => 5]]);
        $this->report($this->lancs, [['id' => $request->id, 'status' => 'published', 'url' => 'https://evil.example/phish']]);
        $this->assertNull($request->fresh()->published_url);
    }

    public function test_a_blog_post_goes_into_the_latest_posts_text_block_without_sign_off(): void
    {
        $request = ChangeRequest::create([
            'reference' => ChangeRequest::generateReference(), 'request_type' => 'content', 'content_type' => 'blog_post',
            'site_id' => $this->lancs->id, 'page_url' => '', 'cpt_slug' => 'latest', 'page_title' => 'Our new clinic',
            'status' => 'approved', 'priority' => 'normal', 'requester_name' => 'Jane Doe', 'requester_email' => 'jane@example.com',
        ]);
        $request->update(['draft_fields' => ['Main content' => '<p>We have opened a clinic.</p>', 'Summary' => 'A new clinic.']]);

        $new = $this->feed($this->lancs);
        $this->assertCount(1, $new);
        $this->assertSame('latest', $new[0]['post_type']);
        $main = collect($new[0]['fields'])->firstWhere('section', 'Main content');
        $this->assertSame(['type' => 'flexible', 'key' => 'field_68a3422d7789f', 'layout' => 'wysiwyg_editor', 'sub' => 'field_68a3430e778a1'], collect($main)->only(['type', 'key', 'layout', 'sub'])->all());
        $this->assertSame('<p>We have opened a clinic.</p>', $main['value']);
    }

    public function test_an_approved_new_page_from_a_website_without_a_content_designer_is_drafted_from_its_changes(): void
    {
        $this->lancs->update(['has_content_designer' => false]);
        $request = ChangeRequest::create([
            'reference' => ChangeRequest::generateReference(), 'request_type' => 'change', 'is_new_page' => true,
            'site_id' => $this->lancs->id, 'page_url' => '', 'cpt_slug' => 'needs', 'page_title' => 'Bedwetting',
            'status' => 'approved', 'priority' => 'normal', 'requester_name' => 'Jane Doe', 'requester_email' => 'jane@example.com',
        ]);
        $request->items()->create(['content_area' => 'Introduction', 'action_type' => 'add', 'description' => 'Bedwetting is common.', 'sort_order' => 0]);
        $request->items()->create(['content_area' => 'Questions and answers', 'action_type' => 'add', 'description' => "**Question:** Is it my fault?\n**Answer:** No.", 'sort_order' => 1]);
        $request->items()->create(['content_area' => 'Questions and answers #2', 'action_type' => 'add', 'description' => "**Question:** Will it stop?\n**Answer:** Yes.", 'sort_order' => 2]);

        $new = $this->feed($this->lancs);
        $this->assertCount(1, $new);
        $this->assertSame('Bedwetting', $new[0]['title']);
        $qa = collect($new[0]['fields'])->firstWhere('section', 'Questions and answers');
        $this->assertCount(2, $qa['rows']);
        $this->assertSame('Will it stop?', $qa['rows'][1]['field_6989b0b2bb356']);
        // Not in the list of changes to existing pages.
        $this->assertSame([], $this->getJson('/connector/v1/changes', ['Authorization' => 'Bearer '.$this->key($this->lancs)])->json('changes'));

        $this->report($this->lancs, [['id' => $request->id, 'status' => 'drafted', 'post_id' => 9]]);
        $this->report($this->lancs, [['id' => $request->id, 'status' => 'published', 'url' => 'https://lancs.test/needs/bedwetting/']]);
        $request->refresh();
        $this->assertSame('done', $request->status);
        $this->assertSame('https://lancs.test/needs/bedwetting/', $request->page_url);
    }
}
