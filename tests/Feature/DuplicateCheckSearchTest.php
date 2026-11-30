<?php

namespace Tests\Feature;

use App\Models\ChangeRequest;
use App\Models\Site;
use Tests\TestCase;

/**
 * The brief's "does something like this already exist?" check. It is given
 * the requester's whole sentence, so it matches on meaningful words.
 */
class DuplicateCheckSearchTest extends TestCase
{
    private ?Site $site = null;

    private function suggestion(string $publicTitle, array $overrides = []): ChangeRequest
    {
        $this->site ??= Site::create(['name' => 'Community Health', 'domain' => 'community.example', 'is_active' => true]);

        return ChangeRequest::create(array_merge([
            'reference' => 'CR-'.strtoupper(bin2hex(random_bytes(3))),
            'request_type' => 'content',
            'site_id' => $this->site->id,
            'page_url' => 'new-content',
            'cpt_slug' => 'content',
            'status' => 'scoped',
            'requester_name' => 'Priya Sharma',
            'requester_email' => 'priya@example.com',
            'content_type' => 'service_explainer',
            'public_title' => $publicTitle,
        ], $overrides));
    }

    private function search(string $q): array
    {
        return $this->getJson(route('suggestions.search', ['q' => $q]))->assertSuccessful()->json('results');
    }

    public function test_a_whole_sentence_finds_a_title_sharing_two_meaningful_words(): void
    {
        $this->suggestion('Winter vaccinations for children');

        $results = $this->search('Parents keep ringing to ask when the winter vaccinations start for their children.');

        $this->assertCount(1, $results);
        $this->assertSame('Winter vaccinations for children', $results[0]['title']);
    }

    public function test_one_shared_word_is_not_a_match_unless_it_is_the_whole_title(): void
    {
        $this->suggestion('Winter parking at the hospital');
        $this->suggestion('Podiatry');

        $this->assertSame([], $this->search('We want people to know about winter flu jabs.'));

        $results = $this->search('People keep asking how to get a podiatry appointment.');
        $this->assertSame(['Podiatry'], array_column($results, 'title'));
    }

    public function test_plurals_and_stop_words_do_not_get_in_the_way(): void
    {
        $this->suggestion('Making a referral to physiotherapy');

        $results = $this->search('GPs should know how referrals to the physiotherapy team work.');

        $this->assertSame(['Making a referral to physiotherapy'], array_column($results, 'title'));
        $this->assertSame([], $this->search('What do you want people to know about this?'));
    }

    public function test_the_working_title_is_matched_but_never_returned(): void
    {
        $this->suggestion('Help after a fall', ['page_title' => 'Falls prevention leaflet for carers']);

        $results = $this->search('Carers need the falls prevention advice.');

        $this->assertCount(1, $results);
        $this->assertSame('Help after a fall', $results[0]['title']);
        $this->assertStringNotContainsString('leaflet', json_encode($results));
    }

    public function test_live_content_is_found_and_links_to_the_search(): void
    {
        $this->suggestion('Winter vaccinations for children', ['status' => 'done']);
        $this->suggestion('Winter vaccinations for adults', ['status' => 'declined']);

        $results = $this->search('When do the winter vaccinations start for children?');

        $this->assertCount(1, $results);
        $this->assertTrue($results[0]['live']);
        $this->assertSame('Live', $results[0]['status']);
        $this->assertSame(route('suggestions', ['q' => 'Winter vaccinations for children']), $results[0]['url']);
    }

    public function test_short_acronyms_and_their_plurals_match(): void
    {
        $this->suggestion('Getting tested for STIs');

        $results = $this->search('Where can I get an STI test?');

        $this->assertSame(['Getting tested for STIs'], array_column($results, 'title'));
    }

    public function test_common_endings_are_trimmed_to_the_same_word(): void
    {
        $this->suggestion('Booking therapies for nurses');
        $this->suggestion('Clinic matches');

        $this->assertSame(['Booking therapies for nurses'], array_column($this->search('A nurse booked a therapy session'), 'title'));
        $this->assertSame(['Clinic matches'], array_column($this->search('Which clinic match is right?'), 'title'));
    }

    public function test_words_that_only_look_like_plurals_are_left_alone(): void
    {
        $this->suggestion('Diagnosis of a virus');
        $this->suggestion('Diagnose a viru');

        $results = $this->search('Getting a diagnosis for a virus');

        $this->assertSame(['Diagnosis of a virus'], array_column($results, 'title'));
    }
}
