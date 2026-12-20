<?php

namespace Tests\Unit;

use App\Support\WordDiff;
use PHPUnit\Framework\TestCase;

class WordDiffTest extends TestCase
{
    public function test_identical_text_has_no_markup(): void
    {
        $html = WordDiff::toHtml('opens at 9am', 'opens at 9am')->toHtml();

        $this->assertStringNotContainsString('<del', $html);
        $this->assertStringNotContainsString('<ins', $html);
        $this->assertStringContainsString('opens at 9am', $html);
    }

    public function test_pure_insertion(): void
    {
        $html = WordDiff::toHtml('opens at 9am', 'opens at 9am on weekdays')->toHtml();

        $this->assertStringContainsString('<ins', $html);
        $this->assertStringNotContainsString('<del', $html);
        $this->assertStringContainsString('weekdays', $html);
    }

    public function test_pure_deletion(): void
    {
        $html = WordDiff::toHtml('opens at 9am on weekdays', 'opens at 9am')->toHtml();

        $this->assertStringContainsString('<del', $html);
        $this->assertStringNotContainsString('<ins', $html);
    }

    public function test_mixed_edit_marks_both_sides(): void
    {
        $html = WordDiff::toHtml('opens at 9am on weekdays', 'opens at 8am Monday to Friday')->toHtml();

        // "9am"/"weekdays" removed, "8am"/"Monday to Friday" added; "opens at" stays.
        $this->assertStringContainsString('<del', $html);
        $this->assertStringContainsString('<ins', $html);
        $this->assertStringContainsString('opens at', $html);
        $this->assertStringContainsString('8am', $html);
    }

    public function test_null_and_empty_inputs(): void
    {
        $this->assertSame('', WordDiff::toHtml(null, null)->toHtml());
        $this->assertSame('', WordDiff::toHtml('', '')->toHtml());

        // All-new content when there's no prior text.
        $addOnly = WordDiff::toHtml(null, 'brand new')->toHtml();
        $this->assertStringContainsString('<ins', $addOnly);
        $this->assertStringNotContainsString('<del', $addOnly);
    }

    public function test_smart_quotes_are_treated_as_identical(): void
    {
        // Same words, but the "new" side has Word-style curly quotes/apostrophe.
        $old = "the team's \"big\" launch";
        $new = "the team\u{2019}s \u{201C}big\u{201D} launch";

        $html = WordDiff::toHtml($old, $new)->toHtml();

        $this->assertStringNotContainsString('<del', $html);
        $this->assertStringNotContainsString('<ins', $html);
    }

    public function test_non_breaking_spaces_are_treated_as_normal_spaces(): void
    {
        $old = 'opens at 9am';
        $new = "opens\u{00A0}at\u{00A0}9am";

        $html = WordDiff::toHtml($old, $new)->toHtml();

        $this->assertStringNotContainsString('<del', $html);
        $this->assertStringNotContainsString('<ins', $html);
    }

    public function test_normalization_still_isolates_a_real_change(): void
    {
        // nbsp + curly apostrophe present, but only one genuine word change.
        $old = "the team\u{2019}s\u{00A0}big launch";
        $new = "the team's\u{00A0}huge launch";

        $html = WordDiff::toHtml($old, $new)->toHtml();

        $this->assertStringContainsString('<del', $html);
        $this->assertStringContainsString('<ins', $html);
        $this->assertStringContainsString('huge', $html);
        $this->assertStringContainsString('launch', $html); // unchanged word survives
    }

    public function test_html_in_content_is_escaped(): void
    {
        $html = WordDiff::toHtml('hello <b>world</b>', 'hello <script>alert(1)</script>')->toHtml();

        // No raw tags from the content survive — only our own <del>/<ins> wrappers.
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('<b>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringContainsString('&lt;b&gt;', $html);
    }

    public function test_a_changed_phrase_is_one_highlight(): void
    {
        // Word by word, each space between new words got its own padded
        // highlight, which looked like double spaces.
        $html = WordDiff::toHtml(
            'A regular routine can help.',
            'A regular routine can help, even if it is challenging to put in place.'
        )->toHtml();

        $this->assertSame(1, substr_count($html, '<ins'));
        $this->assertSame(1, substr_count($html, '<del'));
        $this->assertStringContainsString('>help, even if it is challenging to put in place.</ins>', $html);
        $this->assertStringContainsString('>help.</del>', $html);
    }

    public function test_replacing_several_words_reads_as_one_phrase_each_way(): void
    {
        $html = WordDiff::toHtml('Open from nine until five on weekdays.', 'Open from eight until six on weekdays.')->toHtml();
        // The unchanged "until" sits between the two changes.
        $this->assertStringContainsString('>nine</del>', $html);
        $this->assertStringContainsString('>eight</ins>', $html);

        $html = WordDiff::toHtml('Call the main office today.', 'Email our new team today.')->toHtml();
        $this->assertSame(1, substr_count($html, '<del'));
        $this->assertSame(1, substr_count($html, '<ins'));
        $this->assertStringContainsString('>Call the main office</del>', $html);
        $this->assertStringContainsString('>Email our new team</ins>', $html);
    }

    public function test_hiding_the_crossed_out_text_leaves_the_new_text_exactly(): void
    {
        $pairs = [
            ['A regular routine can help.', 'A regular routine can help, even if it is challenging to put in place.'],
            ['Call the main office today.', 'Email our new team today.'],
            ['one two three four', 'one four'],
            ["Line one\nLine two", "Line one\nA new line\nLine two"],
            ['', 'Brand new text here.'],
        ];
        foreach ($pairs as [$old, $new]) {
            $html = WordDiff::toHtml($old, $new)->toHtml();
            $shown = html_entity_decode(strip_tags(preg_replace('#<del[^>]*>.*?</del>#s', '', $html)));
            $this->assertSame($new, $shown, "for: $new");
        }
    }
}
