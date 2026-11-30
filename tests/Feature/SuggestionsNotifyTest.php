<?php

namespace Tests\Feature;

use App\Models\ChangeRequest;
use App\Models\Site;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * The public suggestions list: one "Notify me" per card, errors that stay on the
 * card they belong to, a labelled search, and live content findable by search.
 */
class SuggestionsNotifyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function suggestion(array $overrides = []): ChangeRequest
    {
        $site = Site::firstOrCreate(['domain' => 'hcrgcaregroup.com'], ['name' => 'HCRG Care Group', 'is_active' => true]);

        return ChangeRequest::create(array_merge([
            'reference' => 'CR-'.strtoupper(bin2hex(random_bytes(3))),
            'request_type' => 'content',
            'site_id' => $site->id,
            'page_url' => 'new-content',
            'cpt_slug' => 'content',
            'status' => 'scoped',
            'requester_name' => 'Priya Sharma',
            'requester_email' => 'priya@example.com',
            'content_type' => 'service_explainer',
            'public_title' => 'What happens at your first appointment',
            'published_url' => 'https://hcrgcaregroup.com/secret-address',
        ], $overrides));
    }

    public function test_each_card_has_one_notify_button_and_the_search_is_labelled(): void
    {
        $this->suggestion(['reference' => 'CR-ONE']);
        $this->suggestion(['reference' => 'CR-TWO']);

        $html = $this->get(route('suggestions'))->assertSuccessful()->getContent();

        $this->assertSame(2, substr_count($html, '>Notify me</summary>'));
        $this->assertStringContainsString('<label for="suggestions-search"', $html);
        $this->assertStringContainsString('id="suggestions-search"', $html);
        $this->assertMatchesRegularExpression('/<button type="submit" class="btn btn-secondary">Search<\/button>/', $html);
    }

    public function test_a_bad_address_is_reported_only_on_the_card_it_was_typed_into(): void
    {
        $this->suggestion(['reference' => 'CR-FIRST', 'public_title' => 'First suggestion']);
        $this->suggestion(['reference' => 'CR-SECOND', 'public_title' => 'Second suggestion']);

        $this->from(route('suggestions'))
            ->post(route('suggestions.watch', 'CR-SECOND'), ['email' => 'not-an-email'])
            ->assertRedirect(route('suggestions').'#suggestion-CR-SECOND')
            ->assertSessionHasErrors('email', null, 'watch');

        $html = $this->from(route('suggestions'))
            ->followingRedirects()
            ->post(route('suggestions.watch', 'CR-SECOND'), ['email' => 'not-an-email'])
            ->getContent();

        // One error message, and it sits inside the second card.
        $this->assertSame(1, substr_count($html, 'class="field-error"'));
        $second = substr($html, strpos($html, 'id="suggestion-CR-SECOND"'));
        $this->assertStringContainsString('class="field-error"', $second);
        // That card is left open with what they typed, so they can fix it.
        $this->assertMatchesRegularExpression('/id="suggestion-CR-SECOND".*?<details class="mt-4 group"\s+open/s', $html);
        $this->assertStringContainsString('value="not-an-email"', $second);
    }

    public function test_the_confirmation_is_shown_on_the_card_that_was_followed(): void
    {
        $this->suggestion(['reference' => 'CR-FOLLOWED']);
        $this->suggestion(['reference' => 'CR-OTHER']);

        $this->from(route('suggestions'))
            ->post(route('suggestions.watch', 'CR-FOLLOWED'), ['email' => 'someone@example.com'])
            ->assertRedirect();

        $html = $this->get(route('suggestions'))->getContent();
        $card = substr($html, strpos($html, 'id="suggestion-CR-FOLLOWED"'), 2500);

        $this->assertStringContainsString('check your email', $card);
        $this->assertSame(1, substr_count($html, 'check your email'));
    }

    public function test_live_content_is_left_off_the_list_but_found_by_search(): void
    {
        $this->suggestion(['reference' => 'CR-LIVEONE', 'status' => 'done', 'public_title' => 'Getting tested for STIs']);
        $this->suggestion(['reference' => 'CR-INFLIGHT', 'public_title' => 'Contraception choices']);

        $this->get(route('suggestions'))
            ->assertSee('CR-INFLIGHT')
            ->assertDontSee('CR-LIVEONE');

        $this->get(route('suggestions', ['q' => 'Getting tested for STIs']))
            ->assertSuccessful()
            ->assertSee('CR-LIVEONE')
            ->assertSee('Getting tested for STIs')
            // Published addresses stay off the public page.
            ->assertDontSee('secret-address')
            // Nothing left to follow on something already published.
            ->assertDontSee('>Notify me</summary>', false);
    }

    public function test_a_search_with_no_match_says_so(): void
    {
        $this->suggestion();

        $this->get(route('suggestions', ['q' => 'zzz-nothing']))
            ->assertSuccessful()
            ->assertSee('Nothing matches')
            ->assertDontSee('Nothing here yet');
    }
}
