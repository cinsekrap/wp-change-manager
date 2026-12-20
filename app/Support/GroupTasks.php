<?php

namespace App\Support;

use App\Models\ChangeRequest;
use App\Models\SharedDriftFinding;
use App\Models\SiteGroup;
use App\Services\DriftFinder;
use App\Services\SharedPageMatcher;
use Illuminate\Support\Facades\Cache;

/**
 * What each site group is waiting on the team for, for the dashboard: needs
 * that look the same but aren't linked yet, and differences between websites
 * with no request to fix them.
 *
 * Working these out reads every listed page and the wording each website sent,
 * so the counts are cached for a few minutes, as a JSON string (scalars only),
 * and dropped whenever a link, a difference or a group changes.
 */
class GroupTasks
{
    public const CACHE_KEY = 'site_group_tasks';

    /** @return list<array{id: int, name: string, to_link: int, unfixed: int}> */
    public static function counts(): array
    {
        $json = Cache::remember(self::CACHE_KEY, now()->addMinutes(10), fn () => json_encode(self::work()));
        $rows = is_string($json) ? json_decode($json, true) : null;

        return is_array($rows) ? $rows : [];
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    private static function work(): array
    {
        $matcher = app(SharedPageMatcher::class);
        $finder = app(DriftFinder::class);
        $rows = [];

        foreach (SiteGroup::with(['sites', 'sharedPages.links.site'])->orderBy('name')->get() as $group) {
            $toLink = $matcher->unmatched($group)->filter(fn ($row) => $row['suggestion'])->count();

            $differences = $finder->find($group)['differences']->reject(fn ($d) => $d['intended']);
            $withRequest = SharedDriftFinding::whereIn('shared_page_id', $group->sharedPages->pluck('id'))
                ->whereNotNull('change_request_id')->with('changeRequest:id,status')->get()
                ->filter(fn ($f) => $f->changeRequest && ! in_array($f->changeRequest->status, ChangeRequest::TERMINAL_STATUSES, true))
                ->pluck('shared_page_id')->unique();
            $unfixed = $differences->reject(fn ($d) => $withRequest->contains($d['shared']->id))
                ->map(fn ($d) => $d['shared']->id)->unique()->count();

            if ($toLink || $unfixed) {
                $rows[] = ['id' => $group->id, 'name' => $group->name, 'to_link' => $toLink, 'unfixed' => $unfixed];
            }
        }

        return $rows;
    }
}
