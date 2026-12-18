<?php

namespace App\Services;

use App\Models\SharedDriftException;
use App\Models\SiteGroup;
use App\Models\WordpressPageValue;
use App\Support\AcfMap;
use App\Support\LiveContent;
use App\Support\WordDiff;
use Illuminate\Support\Collection;

/**
 * Shared sections that say different things on different websites. Compares
 * the wording each website's connector last sent, for the websites that
 * have the need: a need missing from a website is fine, but where it's
 * there, its shared sections should match.
 */
class DriftFinder
{
    /**
     * @return array{differences: Collection, intended: Collection, compared: int, waiting: Collection}
     *   differences/intended: [shared, section, versions => [[text, sites]], fingerprint]
     *   waiting: names of websites in the group that haven't sent any wording yet
     */
    public function find(SiteGroup $group): array
    {
        $group->loadMissing(['sites', 'sharedPages.links.site']);
        $cpt = $group->shared_cpt_slug;
        $sections = collect(array_keys(AcfMap::all()[$cpt] ?? []))
            ->reject(fn ($name) => $group->isLocalSection($name))->values();

        $stored = WordpressPageValue::whereIn('site_id', $group->sites->pluck('id'))->get()
            ->keyBy(fn ($v) => $v->site_id.'|'.$v->path_hash);

        $exceptions = SharedDriftException::whereIn('shared_page_id', $group->sharedPages->pluck('id'))->get()
            ->keyBy(fn ($e) => $e->shared_page_id.'|'.$e->section);

        $found = collect();
        $compared = 0;

        foreach ($group->sharedPages as $shared) {
            $pages = $shared->links
                ->map(fn ($link) => ['site' => $link->site, 'value' => $stored->get($link->site_id.'|'.WordpressPageValue::hashOf($link->path))])
                ->filter(fn ($p) => $p['site'] && $p['value'] && $p['value']->post_type === AcfMap::postType($cpt));

            if ($pages->count() < 2) {
                continue;
            }
            $compared++;
            $read = $pages->map(fn ($p) => $p + ['sections' => LiveContent::sections($p['value'], $cpt)]);

            foreach ($sections as $section) {
                $bySite = $read->mapWithKeys(fn ($p) => [$p['site']->id => [
                    'name' => $p['site']->name,
                    'text' => LiveContent::asText($p['sections'][$section] ?? ''),
                ]]);
                $versions = $bySite->groupBy(fn ($s) => self::same($s['text']))
                    ->map(fn ($same) => ['text' => $same->first()['text'], 'sites' => $same->pluck('name')->all()])
                    ->sortByDesc(fn ($v) => count($v['sites']))->values();

                if ($versions->count() < 2) {
                    continue;
                }

                $fingerprint = hash('sha256', $bySite->map(fn ($s) => self::same($s['text']))->sortKeys()->toJson());
                $exception = $exceptions->get($shared->id.'|'.$section);

                $found->push([
                    'shared' => $shared,
                    'section' => $section,
                    'versions' => $versions,
                    'fingerprint' => $fingerprint,
                    'intended' => $exception && $exception->fingerprint === $fingerprint,
                ]);
            }
        }

        $sending = $stored->pluck('site_id')->unique();

        return [
            'differences' => $found->reject(fn ($d) => $d['intended'])->values(),
            'intended' => $found->filter(fn ($d) => $d['intended'])->values(),
            'compared' => $compared,
            'waiting' => $group->sites->reject(fn ($site) => $sending->contains($site->id))->pluck('name'),
        ];
    }

    /** Wording as compared: quotes and spacing don't count as a difference. */
    private static function same(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', WordDiff::normalize($text)));
    }
}
