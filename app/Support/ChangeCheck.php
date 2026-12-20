<?php

namespace App\Support;

use App\Models\SharedPageLink;
use App\Models\Site;
use App\Models\WordpressPageValue;

/**
 * Whether a change WordPress reports as made shows on the page: checked
 * against the wording the plugin sent for that page, which it sends just
 * before reporting. A report alone could be wrong, or come from someone
 * holding a copied connection code, so it isn't taken on trust.
 */
class ChangeCheck
{
    /**
     * @param  array|null  $operation  how the change is made, as the plugin is told
     * @return bool|null true when the page shows it, false when it doesn't,
     *                   null when there's nothing to check (made by hand)
     */
    public static function shows(?array $operation, Site $site, string $pageUrl, ?string $cptSlug, string $section): ?bool
    {
        if (! $operation || ! $cptSlug) {
            return null;
        }

        $path = SharedPageLink::pathOf($pageUrl);
        $stored = WordpressPageValue::where('site_id', $site->id)->where('path_hash', WordpressPageValue::hashOf($path))->first();
        if (! $stored) {
            return false;
        }

        $name = preg_replace('/\s+#\d+$/', '', $section);
        $now = self::norm(LiveContent::asText(LiveContent::sections($stored, $cptSlug)[$name] ?? ''));

        if ($operation['type'] === 'text') {
            return $now === self::norm(self::plain((string) ($operation['value'] ?? '')));
        }

        $values = collect($operation['value'] ?? [])
            ->map(fn ($v) => is_array($v) ? (string) ($v['url'] ?? '') : self::plain((string) $v))
            ->map(fn ($v) => self::norm($v))->filter()->values();

        // Removing an entry: what it said shouldn't be there any more.
        if (($operation['action'] ?? null) === 'delete') {
            return $values->isEmpty() ? null : ! $values->every(fn ($v) => str_contains($now, $v));
        }

        return $values->isNotEmpty() && $values->every(fn ($v) => str_contains($now, $v));
    }

    private static function plain(string $html): string
    {
        $text = preg_replace(['~<br\s*/?>~i', '~</(p|li|h[1-6])>~i'], "\n", $html);

        return html_entity_decode(strip_tags((string) $text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    private static function norm(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', mb_strtolower(str_replace(["\u{2019}", "\u{2018}"], "'", $text))));
    }
}
