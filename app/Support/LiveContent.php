<?php

namespace App\Support;

use App\Models\SharedPageLink;
use App\Models\Site;
use App\Models\WordpressPageValue;

/**
 * What a page says now, section by section, from the field values its
 * website's connector last sent. Lets the request form start from the real
 * wording, so a change says exactly what it replaces.
 */
class LiveContent
{
    /**
     * @return array{updated_at: ?string, sections: array<string, mixed>}|null
     *   Text sections as a string; a group as label => text; a repeating
     *   section as a list of label => text.
     */
    public static function for(Site $site, string $url, string $cptSlug): ?array
    {
        $path = SharedPageLink::pathOf($url);
        $stored = WordpressPageValue::where('site_id', $site->id)->where('path_hash', WordpressPageValue::hashOf($path))->first();
        $map = AcfMap::all()[$cptSlug] ?? null;

        if (! $stored || ! $map || $stored->post_type !== AcfMap::postType($cptSlug)) {
            return null;
        }

        return [
            'updated_at' => ($stored->modified_at ?? $stored->updated_at)?->toIso8601String(),
            'sections' => self::sections($stored, $cptSlug),
        ];
    }

    /** @return array<string, mixed> Each mapped section that has words. */
    public static function sections(WordpressPageValue $stored, string $cptSlug): array
    {
        $fields = $stored->fields ?? [];
        $sections = [];

        foreach (AcfMap::all()[$cptSlug] ?? [] as $name => $field) {
            $raw = ! empty($field['parent'])
                ? ($fields[$field['parent']][$field['key']] ?? null)
                : ($fields[$field['key']] ?? null);

            $value = match ($field['type']) {
                'text' => is_string($raw) ? self::plain($raw) : null,
                'group' => is_array($raw) ? self::entry($raw, $field['sub']) : null,
                'repeater' => is_array($raw) ? array_values(array_filter(array_map(
                    fn ($row) => is_array($row) ? self::entry($row, $field['sub']) : null,
                    $raw,
                ))) : null,
                default => null,
            };

            if ($value !== null && $value !== '' && $value !== []) {
                $sections[$name] = $value;
            }
        }

        return $sections;
    }

    /** A section's words as one piece of text: "Question: …" for each part. */
    public static function asText(mixed $value): string
    {
        if (is_string($value)) {
            return $value;
        }
        if (! is_array($value)) {
            return '';
        }
        $entry = fn (array $parts) => collect($parts)->filter()->map(fn ($v, $k) => "$k: $v")->join("\n");

        return array_is_list($value)
            ? collect($value)->map(fn ($row) => $entry((array) $row))->join("\n\n")
            : $entry($value);
    }

    /** @return array<string, string>|null label => text */
    private static function entry(array $row, array $subs): ?array
    {
        $entry = [];
        foreach ($subs as $label => $sub) {
            $value = $row[$sub['key']] ?? null;
            $text = $sub['type'] === 'link' ? (is_array($value) ? ($value['url'] ?? '') : '') : (is_scalar($value) ? self::plain((string) $value) : '');
            $entry[$label] = $text;
        }

        return array_filter($entry, fn ($v) => $v !== '') ? $entry : null;
    }

    /** Editor fields hold HTML: show it as the words a reader sees. */
    private static function plain(string $html): string
    {
        $text = preg_replace(['~<br\s*/?>~i', '~</(p|li|h[1-6])>~i'], "\n", $html);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace("/\n{3,}/", "\n\n", preg_replace('/[ \t]+\n/', "\n", $text)));
    }
}
