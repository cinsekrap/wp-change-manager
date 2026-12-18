<?php

namespace App\Support;

/**
 * Where each section of a content type lives in the theme's ACF fields, so
 * the WordPress connector can make a change itself. Keys come from the
 * theme's acf-json: field NAMES repeat across its field groups, so always
 * address a field by its key.
 *
 * Sections not listed here (files, pictures, links to other pages) are made
 * by hand in WordPress and ticked off there.
 */
class AcfMap
{
    private const LINK_SUBS = ['Title' => 'title', 'Description' => 'description', 'Link' => 'link'];

    public static function all(): array
    {
        $rows = fn (string $key, ?string $parent, array $subs) => [
            'type' => 'repeater', 'key' => $key, 'parent' => $parent, 'sub' => $subs,
        ];
        $links = fn (string $key, string $title, string $description, string $link) => $rows($key, 'field_69830f2e54db1', [
            'Title' => ['key' => $title, 'type' => 'text'],
            'Description' => ['key' => $description, 'type' => 'textarea'],
            'Link' => ['key' => $link, 'type' => 'link'],
        ]);

        return [
            'needs' => [
                'Introduction' => ['type' => 'text', 'key' => 'field_6981dafec618c'],
                'Summary box' => ['type' => 'group', 'key' => 'field_6981e73709dd2', 'sub' => [
                    'Heading' => ['key' => 'field_6992df365de34', 'type' => 'text'],
                    'Content' => ['key' => 'field_6981e74009dd3', 'type' => 'textarea'],
                    'Disclaimer' => ['key' => 'field_6981e75509dd4', 'type' => 'textarea'],
                ]],
                'Questions and answers' => $rows('field_6989b008bb354', null, [
                    'Question' => ['key' => 'field_6989b0b2bb356', 'type' => 'text'],
                    'Answer' => ['key' => 'field_6989b0c0bb357', 'type' => 'textarea'],
                ]),
                'Useful links' => $links('field_698319f981c63', 'field_69831a5781c65', 'field_69831a6181c66', 'field_69831a7981c67'),
                'Local useful links' => $links('field_6aad09c3c843d', 'field_6aad09c3c843e', 'field_6aad09c3c843f', 'field_6aad09c3c8440'),
                'Apps' => $links('field_6aacf12c94703', 'field_6aacf12c94704', 'field_6aacf12c94705', 'field_6aacf12c94706'),
                'Content written by' => ['type' => 'text', 'key' => 'field_698b3a016d4cf'],
                'Content approved by' => ['type' => 'text', 'key' => 'field_698b3a0d6d4d0'],
                'Summary' => ['type' => 'text', 'key' => 'field_699ebe8ece97c'],
            ],
        ];
    }

    /** Where a section lives, ignoring a repeating section's entry number. */
    public static function for(?string $cptSlug, ?string $section): ?array
    {
        if (! $cptSlug || ! $section) {
            return null;
        }

        return self::all()[$cptSlug][preg_replace('/ #\d+$/', '', $section)] ?? null;
    }

    /** The top-level fields the plugin sends back for each post type. */
    public static function readFields(): array
    {
        return collect(self::all())->map(fn ($sections) => collect($sections)
            ->map(fn ($field) => $field['parent'] ?? $field['key'])
            ->unique()->values()->all())->all();
    }

    /**
     * A group or repeating section's answer, as the request form writes it
     * ("**Question:** Why?\n**Answer:** Because."), back into its parts.
     *
     * @return array<string, string> sub-field label => text
     */
    public static function parts(?string $text): array
    {
        $parts = [];
        $current = null;

        foreach (preg_split('/\R/', (string) $text) as $line) {
            if (preg_match('/^\*\*(.+?):\*\*\s?(.*)$/', $line, $m)) {
                $current = trim($m[1]);
                $parts[$current] = $m[2];
            } elseif ($current !== null) {
                $parts[$current] .= "\n".$line;
            }
        }

        return array_map('trim', $parts);
    }
}
