<?php

namespace App\Services;

use App\Models\SharedPage;
use App\Models\SharedPageLink;
use App\Models\SiteGroup;
use App\Models\SitemapPage;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Works out which page on each website in a group is the same need.
 *
 * The same address on two websites is the same need, and is linked without
 * asking. The same need under a different address (Surrey's `/needs/bedwetting/`
 * is Lancashire's `/needs/help-with-my-childs-bedwetting/`) is suggested by its
 * title, and someone confirms it once.
 */
class SharedPageMatcher
{
    /** How alike two titles must be, out of 100, to be suggested as one need. */
    public const SUGGEST_AT = 60;

    /**
     * Link what can be linked by address, and drop links to pages a website no
     * longer has. Returns how many pages were newly linked.
     */
    public function match(SiteGroup $group): int
    {
        return DB::transaction(function () use ($group) {
            $pages = $this->pagesBySite($group);
            $this->dropGonePages($group, $pages);

            $linked = 0;
            $links = $this->links($group);

            // Every path any website has, with the websites that have it unlinked.
            $unlinkedByPath = [];
            foreach ($pages as $siteId => $sitePages) {
                foreach ($sitePages as $path => $page) {
                    if (! isset($links[$siteId][$path])) {
                        $unlinkedByPath[$path][$siteId] = $page;
                    }
                }
            }

            foreach ($unlinkedByPath as $path => $sitesWithIt) {
                // Already a shared need at this address on another website?
                $shared = SharedPageLink::whereIn('site_id', $group->sites->pluck('id'))
                    ->where('path', $path)
                    ->first()?->sharedPage;

                if (! $shared) {
                    if (count($sitesWithIt) < 2) {
                        continue; // On one website only, so far.
                    }
                    $shared = SharedPage::create([
                        'site_group_id' => $group->id,
                        'title' => reset($sitesWithIt)->page_title ?: $path,
                    ]);
                }

                foreach ($sitesWithIt as $siteId => $page) {
                    if ($shared->links()->where('site_id', $siteId)->exists()) {
                        continue; // That website's copy is already linked under another address.
                    }
                    $shared->links()->create(['site_id' => $siteId, 'path' => $path, 'matched_by' => 'address']);
                    $linked++;
                }
            }

            return $linked;
        });
    }

    /**
     * Pages of the shared type on each website that aren't linked yet, each
     * with the likeliest need it might be, when there is one.
     *
     * @return Collection<int, array{site: \App\Models\Site, page: SitemapPage, suggestion: ?array}>
     */
    public function unmatched(SiteGroup $group): Collection
    {
        $pages = $this->pagesBySite($group);
        $links = $this->links($group);
        $sharedPages = $group->sharedPages()->with('links')->get();

        $unlinked = collect();
        foreach ($pages as $siteId => $sitePages) {
            foreach ($sitePages as $path => $page) {
                if (! isset($links[$siteId][$path])) {
                    $unlinked->push($page);
                }
            }
        }

        return $unlinked->map(function (SitemapPage $page) use ($sharedPages, $unlinked, $group) {
            $best = null;

            // A shared need this website doesn't have a copy of yet...
            foreach ($sharedPages as $shared) {
                if ($shared->links->contains('site_id', $page->site_id)) {
                    continue;
                }
                $score = $this->likeness($page, $shared->title, $shared->links->first()?->path ?? '');
                if ($score >= self::SUGGEST_AT && $score > ($best['score'] ?? 0)) {
                    $best = ['score' => $score, 'shared_page' => $shared, 'page' => null];
                }
            }

            // ...or an unlinked page on another website.
            foreach ($unlinked as $other) {
                if ($other->site_id === $page->site_id) {
                    continue;
                }
                $score = $this->likeness($page, (string) $other->page_title, SharedPageLink::pathOf($other->url));
                if ($score >= self::SUGGEST_AT && $score > ($best['score'] ?? 0)) {
                    $best = ['score' => $score, 'shared_page' => null, 'page' => $other];
                }
            }

            return [
                'site' => $group->sites->firstWhere('id', $page->site_id),
                'page' => $page,
                'suggestion' => $best,
            ];
        })->sortBy(fn ($row) => ($row['suggestion'] ? '0' : '1').'|'.$row['site']->name.'|'.$row['page']->page_title)->values();
    }

    /** Link a website's page to an existing shared need. */
    public function linkToShared(SharedPage $shared, SitemapPage $page): void
    {
        abort_if($shared->links()->where('site_id', $page->site_id)->exists(), 422, 'That website already has a page linked to this need.');

        $shared->links()->create([
            'site_id' => $page->site_id,
            'path' => SharedPageLink::pathOf($page->url),
            'matched_by' => 'person',
        ]);
    }

    /** Two pages on different websites are the same need. */
    public function linkPages(SiteGroup $group, SitemapPage $a, SitemapPage $b): SharedPage
    {
        abort_if($a->site_id === $b->site_id, 422, 'Choose pages on two different websites.');

        return DB::transaction(function () use ($group, $a, $b) {
            $shared = SharedPage::create(['site_group_id' => $group->id, 'title' => $a->page_title ?: $b->page_title ?: 'Untitled']);
            foreach ([$a, $b] as $page) {
                $shared->links()->create([
                    'site_id' => $page->site_id,
                    'path' => SharedPageLink::pathOf($page->url),
                    'matched_by' => 'person',
                ]);
            }

            return $shared;
        });
    }

    /**
     * Take a website's page out of a shared need. A need left on one website
     * stops being shared.
     */
    public function unlink(SharedPageLink $link): void
    {
        DB::transaction(function () use ($link) {
            $shared = $link->sharedPage;
            $link->delete();

            if ($shared->links()->count() < 2) {
                $shared->delete();
            }
        });
    }

    /**
     * @return array<int, array<string, SitemapPage>> site id => path => page
     */
    private function pagesBySite(SiteGroup $group): array
    {
        $group->loadMissing('sites');
        $out = [];

        foreach ($group->sites as $site) {
            $out[$site->id] = SitemapPage::where('site_id', $site->id)
                ->where('cpt_slug', $group->shared_cpt_slug)
                ->get()
                ->keyBy(fn ($page) => SharedPageLink::pathOf($page->url))
                ->all();
        }

        return $out;
    }

    /** @return array<int, array<string, int>> site id => path => shared page id */
    private function links(SiteGroup $group): array
    {
        $out = [];
        SharedPageLink::whereIn('shared_page_id', $group->sharedPages()->pluck('id'))
            ->get()
            ->each(function ($link) use (&$out) {
                $out[$link->site_id][$link->path] = $link->shared_page_id;
            });

        return $out;
    }

    /**
     * A website that no longer lists a page loses its link to it. A website
     * whose list is empty is left alone: that is a failed refresh, not a
     * website with no needs.
     */
    private function dropGonePages(SiteGroup $group, array $pages): void
    {
        foreach ($pages as $siteId => $sitePages) {
            if ($sitePages === []) {
                continue;
            }

            SharedPageLink::where('site_id', $siteId)
                ->whereIn('shared_page_id', $group->sharedPages()->pluck('id'))
                ->get()
                ->reject(fn ($link) => isset($sitePages[$link->path]))
                ->each(fn ($link) => $this->unlink($link));
        }

        // Sites that left the group take their links with them.
        SharedPageLink::whereIn('shared_page_id', $group->sharedPages()->pluck('id'))
            ->whereNotIn('site_id', $group->sites->pluck('id'))
            ->get()
            ->each(fn ($link) => $this->unlink($link));
    }

    /** How alike a page is to a title and address, out of 100. */
    private function likeness(SitemapPage $page, string $title, string $path): float
    {
        $mine = $this->words($page->page_title.' '.SharedPageLink::pathOf($page->url));
        $theirs = $this->words($title.' '.$path);

        if ($mine === [] || $theirs === []) {
            return 0;
        }

        // Shared words, as a share of the shorter list: "bedwetting" is all of
        // Surrey's title and half of Lancashire's, and that is a match.
        $common = count(array_intersect($mine, $theirs));

        return 100 * $common / min(count($mine), count($theirs));
    }

    /** The words that say what a need is about, without the filler. */
    private function words(string $text): array
    {
        $text = strtolower(str_replace(["'", '’'], '', $text));
        $words = preg_split('/[^a-z0-9]+/', $text, -1, PREG_SPLIT_NO_EMPTY);
        $filler = ['needs', 'help', 'with', 'my', 'childs', 'child', 'your', 'the', 'a', 'and', 'for', 'of', 'to', 'in', 'on', 'how', 'what', 'when', 'who', 'is', 'it', 'about', 'support', 'supporting', 'helping'];

        // Roughly the root of each word, so "communicate" matches
        // "communication" and "start" matches "starting".
        $roots = array_map(
            fn ($w) => strlen($w) > 4 ? substr(preg_replace('/(ation|ing|ion|es|e|s)$/', '', $w), 0, 6) : $w,
            array_diff($words, $filler),
        );

        return array_values(array_unique($roots));
    }
}
