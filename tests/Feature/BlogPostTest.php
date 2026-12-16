<?php

namespace Tests\Feature;

use App\Mail\ContentSuggestionReceived;
use App\Models\ChangeRequest;
use App\Models\CptType;
use App\Models\Site;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * "Submit a blog post": offered only for a site with a blog. With a content
 * designer it is content that arrives finished, straight into the content
 * design queue with no approval; without one the wizard sends it as a new page.
 */
class BlogPostTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function site(bool $blog = true, bool $designer = true): Site
    {
        return Site::create([
            'name' => 'Demo Health',
            'domain' => 'demo-health.example',
            'is_active' => true,
            'has_content_designer' => $designer,
            'has_blog' => $blog,
        ]);
    }

    private function blogPost(Site $site, array $overrides = []): array
    {
        return array_merge([
            'site_id' => $site->id,
            'request_type' => 'content',
            'content_type' => 'blog_post',
            'is_new_page' => true,
            'page_url' => 'new-content',
            'page_title' => 'Our new podiatry clinic opens in March',
            'cpt_slug' => 'content',
            'content_brief' => ['existing_wording' => "We're opening a podiatry clinic in March.\n\nIt runs every Tuesday."],
            'brief_files' => [],
            'requester_name' => 'Jane Doe',
            'requester_email' => 'jane@example.com',
            'check_answers' => [],
            'items' => [],
        ], $overrides);
    }

    public function test_the_site_form_turns_the_blog_on_and_off(): void
    {
        $this->loginAsAdmin();
        $this->post(route('admin.sites.store'), ['name' => 'New', 'domain' => 'new.example', 'is_active' => true]);
        $this->assertFalse(Site::where('domain', 'new.example')->first()->has_blog);

        $site = $this->site(blog: false);
        $form = ['name' => $site->name, 'domain' => $site->domain, 'is_active' => true];

        $this->put(route('admin.sites.update', $site), $form + ['has_blog' => '1']);
        $this->assertTrue($site->fresh()->has_blog);

        // A save that doesn't mention it leaves it as it is.
        $this->put(route('admin.sites.update', $site), $form);
        $this->assertTrue($site->fresh()->has_blog);

        $this->put(route('admin.sites.update', $site), $form + ['has_blog' => '0']);
        $this->assertFalse($site->fresh()->has_blog);

        $this->get(route('admin.sites.edit', $site))->assertSee('Has a blog');
    }

    public function test_the_request_form_knows_which_sites_have_a_blog(): void
    {
        $with = $this->site();
        $without = Site::create(['name' => 'No blog', 'domain' => 'no-blog.example', 'is_active' => true]);

        $html = $this->get('/')->assertOk()->assertSee('Submit a blog post')->getContent();
        $this->assertMatchesRegularExpression('/id="site-option-'.$with->id.'"[^>]*data-blog="1"/s', $html);
        $this->assertMatchesRegularExpression('/id="site-option-'.$without->id.'"[^>]*data-blog="0"/s', $html);
    }

    public function test_a_blog_post_is_not_one_of_the_jobs_offered_for_new_content(): void
    {
        $this->site();

        $this->get('/')->assertOk()
            ->assertDontSee('value="blog_post"', false)
            ->assertSee('value="service_explainer"', false);
    }

    public function test_the_form_is_told_the_blog_page_type(): void
    {
        $this->site();
        CptType::create(['slug' => 'news', 'name' => 'News', 'is_active' => true, 'content_kinds' => ['blog_post']]);

        $this->get('/')->assertOk()->assertSee('const blogCptSlug = "news";', false);
    }

    public function test_a_blog_post_goes_into_the_content_queue_with_no_approval(): void
    {
        $site = $this->site();

        $this->postJson('/submit', $this->blogPost($site))->assertSuccessful();

        $request = ChangeRequest::first();
        $this->assertSame('content', $request->request_type);
        $this->assertTrue($request->isBlogPost());
        $this->assertSame('suggested', $request->status);
        $this->assertSame('Our new podiatry clinic opens in March', $request->subjectDescription());
        $this->assertSame(['existing_wording' => "We're opening a podiatry clinic in March.\n\nIt runs every Tuesday."], $request->content_brief);
        $this->assertCount(0, $request->approvers);

        Mail::assertSent(ContentSuggestionReceived::class, function ($mail) {
            $html = $mail->render();

            return $mail->envelope()->subject === 'Blog post received: Our new podiatry clinic opens in March'
                && str_contains($html, 'We have your blog post')
                && str_contains($html, 'for the Demo Health blog');
        });
    }

    public function test_a_blog_post_keeps_only_the_post_not_brief_answers(): void
    {
        $site = $this->site();

        $this->postJson('/submit', $this->blogPost($site, [
            'content_brief' => ['existing_wording' => 'The post.', 'achieve' => 'Something else'],
        ]))->assertSuccessful();

        $this->assertSame(['existing_wording' => 'The post.'], ChangeRequest::first()->content_brief);
    }

    public function test_a_blog_post_needs_a_title_and_the_post(): void
    {
        $site = $this->site();

        $this->postJson('/submit', $this->blogPost($site, ['page_title' => '', 'content_brief' => ['existing_wording' => '']]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['page_title', 'content_brief.existing_wording']);
        $this->assertDatabaseCount('change_requests', 0);
    }

    public function test_a_blog_post_can_be_sent_as_a_document(): void
    {
        $site = $this->site();

        $this->postJson('/submit', $this->blogPost($site, [
            'content_brief' => ['existing_wording' => null],
            'brief_files' => [[
                'filename' => '00000000-0000-4000-8000-000000000001.docx',
                'original_name' => 'post.docx',
                'mime_type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'file_size' => 1200,
            ]],
        ]))->assertSuccessful();
    }

    public function test_only_a_site_with_a_blog_and_a_content_designer_takes_one(): void
    {
        $this->postJson('/submit', $this->blogPost($this->site(blog: false)))
            ->assertStatus(422)->assertJsonValidationErrors('site_id');

        Site::query()->delete();
        $this->postJson('/submit', $this->blogPost($this->site(designer: false)))
            ->assertStatus(422)->assertJsonValidationErrors('site_id');

        $this->assertDatabaseCount('change_requests', 0);
    }

    public function test_the_requester_is_thanked_for_a_blog_post(): void
    {
        $site = $this->site();
        $this->postJson('/submit', $this->blogPost($site))->assertSuccessful();
        $request = ChangeRequest::first();

        $this->get(\App\Http\Controllers\PublicSite\TrackingController::signedUrl($request))
            ->assertOk()
            ->assertSee('We have your blog post')
            ->assertSee('Our new podiatry clinic opens in March');
    }

    public function test_the_admin_sees_the_post_as_sent(): void
    {
        $site = $this->site();
        $this->postJson('/submit', $this->blogPost($site))->assertSuccessful();
        $request = ChangeRequest::first();

        $this->loginAsAdmin();
        $this->get(route('admin.requests.show', $request))
            ->assertOk()
            ->assertSee('The post as sent')
            ->assertSee('It runs every Tuesday.')
            ->assertDontSee('What it&#039;s trying to achieve', false);
    }

    public function test_a_blog_post_goes_live_without_clinical_sign_off(): void
    {
        $site = $this->site();
        $this->postJson('/submit', $this->blogPost($site))->assertSuccessful();
        $request = ChangeRequest::first();
        $request->update(['status' => 'in_progress', 'draft_content' => 'The post, tidied up.']);

        $this->loginAsAdmin();
        $this->get(route('admin.requests.show', $request))
            ->assertOk()
            ->assertSee('Not needed')
            ->assertDontSee('Awaiting Clinical Approval');

        $this->patch(route('admin.requests.status', $request), ['status' => 'done'])->assertSessionHas('success');
        $this->assertSame('done', $request->fresh()->status);
    }

    public function test_a_blog_post_sent_to_a_clinician_waits_for_their_answer(): void
    {
        $site = $this->site();
        $this->postJson('/submit', $this->blogPost($site))->assertSuccessful();
        $request = ChangeRequest::first();
        $request->update(['status' => 'in_progress', 'draft_content' => 'The post, tidied up.']);
        $request->approvers()->create([
            'name' => 'Dr Helen Johal',
            'email' => 'h.johal@example.com',
            'token' => \App\Models\ChangeRequestApprover::generateToken(),
            'requested_at' => now(),
        ]);

        $this->loginAsAdmin();
        $this->patch(route('admin.requests.status', $request), ['status' => 'done'])->assertSessionHas('error');
        $this->assertSame('in_progress', $request->fresh()->status);
    }

    public function test_other_content_still_needs_clinical_sign_off(): void
    {
        $site = $this->site();
        $request = ChangeRequest::create([
            'reference' => ChangeRequest::generateReference(),
            'request_type' => 'content',
            'content_type' => 'service_explainer',
            'site_id' => $site->id,
            'page_url' => 'new-content',
            'cpt_slug' => 'content',
            'status' => 'in_progress',
            'draft_content' => 'Copy.',
            'requester_name' => 'Jane Doe',
            'requester_email' => 'jane@example.com',
        ]);

        $this->loginAsAdmin();
        $this->patch(route('admin.requests.status', $request), ['status' => 'done'])->assertSessionHas('error');
        $this->assertSame('in_progress', $request->fresh()->status);
    }

    public function test_the_blog_post_email_has_a_preview(): void
    {
        $this->loginAsAdmin();

        $this->get(route('admin.settings.mail.preview', 'blog-post-received'))
            ->assertSuccessful()
            ->assertSee('We have your blog post');
    }
}
