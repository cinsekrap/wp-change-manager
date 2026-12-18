<?php

namespace Tests\Unit;

use App\Support\AcfMap;
use App\Support\ThemeContentTypes;
use PHPUnit\Framework\TestCase;

/**
 * The field map has to name the same sections, and the same parts of each,
 * as the request form: a section it misnames would never be made in
 * WordPress, nor prefilled.
 */
class AcfMapTest extends TestCase
{
    public function test_every_mapped_section_is_a_section_of_its_content_type(): void
    {
        $types = ThemeContentTypes::definitions();

        foreach (AcfMap::all() as $slug => $sections) {
            $this->assertArrayHasKey($slug, $types, "$slug is a theme content type");
            $areas = collect($types[$slug]['areas'])->keyBy('name');

            foreach ($sections as $name => $field) {
                $this->assertTrue($areas->has($name), "$slug has a section called $name");
                $this->assertStringStartsWith('field_', $field['key']);

                if (isset($field['sub'])) {
                    $this->assertSame(
                        array_column($areas[$name]['sub_fields'], 'name'),
                        array_keys($field['sub']),
                        "$slug › $name has the same parts as the form",
                    );
                }
            }
        }
    }

    public function test_post_types_follow_wordpress_where_they_differ_from_the_address(): void
    {
        $this->assertSame('pro-services', AcfMap::postType('professional-services'));
        $this->assertSame('needs', AcfMap::postType('needs'));
        $this->assertArrayHasKey('pro-services', AcfMap::readFields());
        $this->assertContains('field_65575818201ed', AcfMap::readFields()['people'], 'a field in a group is read through its group');
    }
}
