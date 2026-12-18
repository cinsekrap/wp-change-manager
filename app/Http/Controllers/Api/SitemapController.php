<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Site;
use App\Services\SitemapService;
use Illuminate\Http\Request;

class SitemapController extends Controller
{
    public function refresh(Site $site, SitemapService $sitemapService)
    {
        abort_unless($site->is_active, 404);

        // A refresh fetches the site's sitemap and rewrites every page row for it.
        // This endpoint is public because the wizard needs it, and the wizard
        // already checks staleness first — but a caller who skips that check
        // should not be able to drive an unbounded crawl. Admins refresh through
        // their own authenticated route, which is not bound by this.
        if (! $sitemapService->needsRefresh($site)) {
            return response()->json([
                'success' => true,
                'message' => 'Sitemap is already up to date.',
                'skipped' => true,
            ]);
        }

        $result = $sitemapService->refresh($site);
        return response()->json($result);
    }

    public function status(Site $site, SitemapService $sitemapService)
    {
        abort_unless($site->is_active, 404);

        return response()->json([
            'has_data' => $sitemapService->hasData($site),
            'needs_refresh' => $sitemapService->needsRefresh($site),
            'page_count' => $site->sitemapPages()->count(),
        ]);
    }

    public function pages(Request $request, Site $site)
    {
        abort_unless($site->is_active, 404);

        $cptSlug = $request->input('cpt_slug');
        $search = $request->input('search');

        $query = $site->sitemapPages();

        if ($cptSlug) {
            $query->where('cpt_slug', $cptSlug);
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('page_title', 'like', "%{$search}%")
                  ->orWhere('url', 'like', "%{$search}%");
            });
        }

        $pages = $query->orderBy('page_title')->get(['id', 'url', 'page_title', 'cpt_slug']);

        $cpts = $site->sitemapPages()
            ->select('cpt_slug')
            ->distinct()
            ->pluck('cpt_slug');

        // Needs this website shares with others in its group: changes to
        // their shared sections are made on all of them.
        $group = $site->group;
        if ($group) {
            $links = \App\Models\SharedPageLink::query()
                ->whereIn('shared_page_id', $group->sharedPages()->pluck('id'))
                ->with('site:id,name,is_active,site_group_id')
                ->get()
                ->groupBy('shared_page_id');
            $byPath = $links->flatMap(fn ($rows) => $rows->where('site_id', $site->id)->mapWithKeys(fn ($row) => [$row->path => $rows]));

            $pages->each(function ($page) use ($byPath, $site, $group) {
                $rows = $byPath->get(\App\Models\SharedPageLink::pathOf($page->url));
                if ($rows && $page->cpt_slug === $group->shared_cpt_slug) {
                    $page->shared_with = $rows
                        ->filter(fn ($row) => $row->site_id !== $site->id && $row->site?->is_active && $row->site->site_group_id === $group->id)
                        ->pluck('site.name')->sort()->values();
                }
            });
        }

        return response()->json([
            'pages' => $pages,
            'cpts' => $cpts,
            'group' => $group ? [
                'name' => $group->name,
                'local_sections' => $group->localSections(),
            ] : null,
        ]);
    }

    /**
     * What a listed page says now, section by section, when its website's
     * connector has sent it. Published wording only.
     */
    public function content(Request $request, Site $site)
    {
        abort_unless($site->is_active, 404);
        $url = (string) $request->query('url', '');
        $page = $site->sitemapPages()->where('url', $url)->first();

        if (! $page) {
            return response()->json(['sections' => null]);
        }

        return response()->json(\App\Support\LiveContent::for($site, $page->url, $page->cpt_slug) ?? ['sections' => null]);
    }
}
