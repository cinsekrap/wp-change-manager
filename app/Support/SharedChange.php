<?php

namespace App\Support;

use App\Models\ChangeRequest;
use App\Models\SharedPage;
use App\Models\SiteGroup;

/**
 * A change to a need that more than one website in a group carries. Shared
 * sections must say the same on every website that has the need, so a change
 * to any of them goes to all of those websites, approved once by the group.
 * Local sections are the website's own, and stay with it.
 */
class SharedChange
{
    /**
     * @param  list<?string>  $sections  The sections the change touches. A
     *                                    change not tied to a section counts
     *                                    as shared.
     * @return array{group: SiteGroup, shared_page: SharedPage, others: \Illuminate\Support\Collection}|null
     */
    public static function find(int $siteId, ?string $pageUrl, array $sections): ?array
    {
        if (! $pageUrl) {
            return null;
        }

        $shared = SharedPage::forPage($siteId, $pageUrl);
        $group = $shared?->group;

        if (! $group || ! $group->sites->contains('id', $siteId)) {
            return null;
        }

        $touchesShared = collect($sections)->contains(fn ($s) => ! $group->isLocalSection($s));
        if (! $touchesShared) {
            return null;
        }

        $others = $shared->links()->with('site')->where('site_id', '!=', $siteId)->get()
            ->filter(fn ($link) => $link->site && $link->site->is_active && $link->site->site_group_id === $group->id)
            ->values();

        return $others->isEmpty() ? null : ['group' => $group, 'shared_page' => $shared, 'others' => $others];
    }

    /**
     * Whose approval a change needs, and who it goes to: the group's for a
     * change to shared sections, when the group has them, else the website's.
     */
    public static function defaultApprovers(ChangeRequest $changeRequest): array
    {
        $group = self::groupFor($changeRequest);

        return ($group && ! empty($group->default_approvers))
            ? $group->default_approvers
            : ($changeRequest->site?->default_approvers ?? []);
    }

    public static function defaultAssigneeId(ChangeRequest $changeRequest): ?int
    {
        return self::groupFor($changeRequest)?->default_assignee_id ?: $changeRequest->site?->default_assignee_id;
    }

    /** The group a change was made across, if it was. */
    public static function groupFor(ChangeRequest $changeRequest): ?SiteGroup
    {
        if ($changeRequest->isContentRequest() || ! $changeRequest->isAcrossGroup()) {
            return null;
        }

        return $changeRequest->site?->group;
    }
}
