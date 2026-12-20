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
    /** WordPress post type for each content type, where it differs from the address. */
    private const POST_TYPES = ['professional-services' => 'pro-services'];

    private const SUMMARY = 'field_699ebe8ece97c';

    public static function all(): array
    {
        $rows = fn (string $key, ?string $parent, array $subs) => [
            'type' => 'repeater', 'key' => $key, 'parent' => $parent, 'sub' => $subs,
        ];
        $text = fn (string $key, ?string $parent = null) => ['type' => 'text', 'key' => $key, 'parent' => $parent];
        $group = fn (string $key, array $subs) => ['type' => 'group', 'key' => $key, 'sub' => $subs];
        $qa = fn (string $key, string $question, string $answer) => $rows($key, null, [
            'Question' => ['key' => $question, 'type' => 'text'],
            'Answer' => ['key' => $answer, 'type' => 'textarea'],
        ]);
        $feedback = fn (string $key, string $title, string $description, string $link) => $group($key, [
            'Title' => ['key' => $title, 'type' => 'text'],
            'Description' => ['key' => $description, 'type' => 'textarea'],
            'Link' => ['key' => $link, 'type' => 'link'],
        ]);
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
                'Summary' => ['type' => 'text', 'key' => self::SUMMARY],
            ],
            // Other types: only fields that map one to one. The rest (files,
            // dates, links to other pages, sections the theme splits into
            // several fields) are made by hand.
            'page' => [
                'Summary' => $text(self::SUMMARY),
            ],
            'services' => [
                'Introduction' => $text('field_698c51bd5ba03'),
                'About the team' => $group('field_698c56f807935', [
                    'Heading' => ['key' => 'field_6992e0789ae3e', 'type' => 'text'],
                    'Content' => ['key' => 'field_6992e0879ae3f', 'type' => 'textarea'],
                ]),
                'Questions and answers' => $qa('field_698c51bd5bb52', 'field_698c51bd9b16e', 'field_698c51bd9b1a7'),
                'Feedback' => $feedback('field_698c8ba6fc3ff', 'field_698c8bcffc400', 'field_698c8be0fc401', 'field_698c8c09fc402'),
                'Summary' => $text(self::SUMMARY),
            ],
            'professional-services' => [
                'Introduction' => $text('field_6a2a751432012'),
                'About this service' => $group('field_6a2a751432086', [
                    'Heading' => ['key' => 'field_6a2a751450f66', 'type' => 'text'],
                    'Content' => ['key' => 'field_6a2a751450fa2', 'type' => 'textarea'],
                ]),
                'Questions and answers' => $qa('field_6a510e01faae6', 'field_6a510e41faae7', 'field_6a510e4ffaae8'),
                'Feedback' => $feedback('field_6a2a751432429', 'field_6a2a7515870f7', 'field_6a2a751587136', 'field_6a2a751587170'),
                'Content written by' => $text('field_6a301291dbd4e'),
                'Content approved by' => $text('field_6a3012cedbd4f'),
                'Summary' => $text(self::SUMMARY),
            ],
            'self-help-guides' => [
                'Introduction' => $text('field_shg_intro'),
                'Content written by' => $text('field_699598a9530b6'),
                'Content approved by' => $text('field_699598a9530ed'),
                'Summary' => $text(self::SUMMARY),
            ],
            'case-studies' => [
                'Summary' => $text(self::SUMMARY),
            ],
            'latest' => [
                'Summary' => $text(self::SUMMARY),
            ],
            'locations' => [
                'Announcement' => $group('field_6938dcdd670e5', [
                    'Title' => ['key' => 'field_69400fcb0a2fb', 'type' => 'text'],
                    'Message' => ['key' => 'field_6938dd8f670e7', 'type' => 'textarea'],
                ]),
                'Opening times' => $text('field_6904b46e0a507'),
                'Address' => $text('field_68f1c107b27a8'),
                'Telephone' => $text('field_68ffb39245b48'),
                'Email' => $text('field_68ffb34d45b47'),
                'Other parking' => $text('field_6938c0510ad3c', 'field_6938beceb51f1'),
                'Summary' => $text(self::SUMMARY),
            ],
            'events' => [
                'Telephone' => $text('field_68a5d4d86c5e5'),
                'Email' => $text('field_68d6506c3983d'),
                'Status details' => $text('field_68a5d8116c5ec', 'field_68a5dc4315d03'),
                'Summary' => $text(self::SUMMARY),
            ],
            'people' => [
                'Job title' => $text('field_6557599193271'),
                'Bio' => $text('field_65576c5beda7a'),
                'Email' => $text('field_655758c3201ee', 'field_65575818201ed'),
                'LinkedIn' => $text('field_655758f0201f0', 'field_65575818201ed'),
            ],
            'webinars' => [
                'Video caption' => $text('field_webinar_video_description', 'field_webinar_video'),
                'Duration' => $text('field_webinar_duration'),
                'Transcript' => $text('field_webinar_transcript'),
            ],
        ];
    }

    /**
     * Fields only a new draft writes. A Latest post's body is a block in the
     * theme's flexible content, so a new post gets one text block; changing an
     * existing post's blocks is left to an editor.
     */
    private const NEW_ONLY = [
        'latest' => [
            'Main content' => ['type' => 'flexible', 'key' => 'field_68a3422d7789f', 'layout' => 'wysiwyg_editor', 'sub' => 'field_68a3430e778a1'],
        ],
    ];

    /** Where a section goes in a new draft post. */
    public static function forNew(?string $cptSlug, ?string $section): ?array
    {
        if (! $cptSlug || ! $section) {
            return null;
        }
        $section = preg_replace('/ #\d+$/', '', $section);

        return self::NEW_ONLY[$cptSlug][$section] ?? self::for($cptSlug, $section);
    }

    /** The WordPress post type of a content type. */
    public static function postType(string $cptSlug): string
    {
        return self::POST_TYPES[$cptSlug] ?? $cptSlug;
    }

    /** Where a section lives, ignoring a repeating section's entry number. */
    public static function for(?string $cptSlug, ?string $section): ?array
    {
        if (! $cptSlug || ! $section) {
            return null;
        }

        return self::all()[$cptSlug][preg_replace('/ #\d+$/', '', $section)] ?? null;
    }

    /** The top-level fields the plugin sends back, by WordPress post type. */
    public static function readFields(): array
    {
        return collect(self::all())->mapWithKeys(fn ($sections, $slug) => [self::postType($slug) => collect($sections)
            ->map(fn ($field) => $field['parent'] ?? $field['key'])
            ->unique()->values()->all()])->all();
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
