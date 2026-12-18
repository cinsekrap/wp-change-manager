<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\WordpressPageValue;
use Tests\TestCase;

/**
 * What a listed page says now, from the values its website's connector
 * sent, for the request form to start from.
 */
class LiveContentTest extends TestCase
{
    private Site $site;

    protected function setUp(): void
    {
        parent::setUp();
        $this->site = Site::create(['name' => 'Lancashire', 'domain' => 'lancs.test', 'is_active' => true]);
        $this->listPage($this->site->id, 'https://lancs.test/needs/sleep/', 'Sleep', 'needs');
    }

    private function stored(array $fields, string $type = 'needs'): void
    {
        WordpressPageValue::create([
            'site_id' => $this->site->id, 'path' => '/needs/sleep/', 'path_hash' => WordpressPageValue::hashOf('/needs/sleep/'),
            'post_id' => 12, 'post_type' => $type, 'fields' => $fields,
        ]);
    }

    private function content(string $url = 'https://lancs.test/needs/sleep/')
    {
        return $this->getJson('/api/page-content/'.$this->site->id.'?url='.urlencode($url));
    }

    public function test_sections_come_back_as_readers_see_them(): void
    {
        $this->stored([
            'field_6981dafec618c' => '<p>Sleep matters.</p><p>Really &amp; truly.</p>',
            'field_6981e73709dd2' => ['field_6992df365de34' => 'In short', 'field_6981e74009dd3' => '', 'field_6981e75509dd4' => ''],
            'field_6989b008bb354' => [
                ['field_6989b0b2bb356' => 'How much sleep?', 'field_6989b0c0bb357' => '<p>About 10 hours.</p>'],
                ['field_6989b0b2bb356' => '', 'field_6989b0c0bb357' => ''],
            ],
            'field_69830f2e54db1' => ['field_698319f981c63' => [
                ['field_69831a5781c65' => 'NHS', 'field_69831a6181c66' => '', 'field_69831a7981c67' => ['url' => 'https://www.nhs.uk/', 'title' => 'NHS', 'target' => '']],
            ]],
            'field_699ebe8ece97c' => '',
        ]);

        $sections = $this->content()->assertOk()->json('sections');

        $this->assertSame("Sleep matters.\nReally & truly.", $sections['Introduction']);
        $this->assertSame(['Heading' => 'In short', 'Content' => '', 'Disclaimer' => ''], $sections['Summary box']);
        $this->assertSame([['Question' => 'How much sleep?', 'Answer' => 'About 10 hours.']], $sections['Questions and answers'], 'empty rows dropped');
        $this->assertSame('https://www.nhs.uk/', $sections['Useful links'][0]['Link']);
        $this->assertArrayNotHasKey('Summary', $sections, 'empty sections left out');
    }

    public function test_nothing_comes_back_without_sent_values_or_for_an_unlisted_page(): void
    {
        $this->content()->assertOk()->assertExactJson(['sections' => null]);

        $this->stored(['field_6981dafec618c' => 'Sleep matters.']);
        $this->content('https://lancs.test/needs/other/')->assertOk()->assertExactJson(['sections' => null]);
    }

    public function test_values_from_a_different_post_type_are_not_used(): void
    {
        $this->stored(['field_6981dafec618c' => 'Sleep matters.'], 'services');

        $this->content()->assertOk()->assertExactJson(['sections' => null]);
    }

    public function test_other_types_read_their_own_post_type_and_fields_inside_groups(): void
    {
        $this->listPage($this->site->id, 'https://lancs.test/professional-services/slt/', 'SLT', 'professional-services');
        $this->listPage($this->site->id, 'https://lancs.test/people/sam/', 'Sam', 'people');
        foreach ([
            ['/professional-services/slt/', 'pro-services', ['field_6a2a751432012' => 'For professionals.']],
            ['/people/sam/', 'people', ['field_65575818201ed' => ['field_655758c3201ee' => 'sam@example.com', 'field_655758f0201f0' => '']]],
        ] as [$path, $type, $fields]) {
            WordpressPageValue::create(['site_id' => $this->site->id, 'path' => $path, 'path_hash' => WordpressPageValue::hashOf($path),
                'post_id' => 1, 'post_type' => $type, 'fields' => $fields]);
        }

        $this->assertSame(['Introduction' => 'For professionals.'], $this->content('https://lancs.test/professional-services/slt/')->json('sections'));
        $this->assertSame(['Email' => 'sam@example.com'], $this->content('https://lancs.test/people/sam/')->json('sections'));
    }

    public function test_an_inactive_website_is_not_found(): void
    {
        $this->site->update(['is_active' => false]);

        $this->content()->assertNotFound();
    }
}
