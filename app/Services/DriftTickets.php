<?php

namespace App\Services;

use App\Models\ChangeRequest;
use App\Models\ChangeRequestStatusLog;
use App\Models\SharedDriftFinding;
use App\Models\SharedPage;
use App\Models\SiteGroup;
use Illuminate\Support\Collection;

/**
 * Opens a request when a shared section starts saying different things on
 * different websites. The request starts out approved, with no approvers: it
 * copies wording that's already live, and approved, on the group's other
 * websites. Editing its wording sends it back for approval.
 *
 * A group's first check only records what's already different (that's the
 * backlog, on the group's page); after that, each new difference opens a
 * request once. One open request per need: new differences on a need that
 * already has one are added to it as a note.
 */
class DriftTickets
{
    /** Who a drift request says opened it: nobody, so there's nobody to write back to. */
    public const REQUESTER = 'ACME Change drift check';

    public function __construct(private DriftFinder $finder) {}

    /** @return int Requests opened. */
    public function check(SiteGroup $group): int
    {
        $differences = $this->finder->find($group)['differences'];
        $firstCheck = $group->drift_checked_at === null;
        $opened = 0;

        foreach ($differences->groupBy(fn ($d) => $d['shared']->id) as $forPage) {
            $new = $forPage->reject(fn ($d) => SharedDriftFinding::where([
                'shared_page_id' => $d['shared']->id, 'section' => $d['section'], 'fingerprint' => $d['fingerprint'],
            ])->exists());

            if ($new->isEmpty()) {
                continue;
            }
            if ($firstCheck) {
                $this->record($new, null);

                continue;
            }

            $open = $this->openRequestFor($forPage->first()['shared']);
            if ($open) {
                $open->notes()->create(['note' => 'The drift check found more differences on this need: '
                    .$new->pluck('section')->join(', ', ' and ').'. See the site group page for the wording on each website.']);
                $this->record($new, $open);

                continue;
            }

            $this->open($group, $forPage);
            $opened++;
        }

        $group->update(['drift_checked_at' => now()]);

        return $opened;
    }

    /** Open a request for a need's current differences, unless one is open. */
    public function open(SiteGroup $group, Collection $forPage): ?ChangeRequest
    {
        $shared = $forPage->first()['shared'];
        if ($existing = $this->openRequestFor($shared)) {
            return $existing;
        }

        $shared->loadMissing('links.site');
        $byName = $shared->links->keyBy(fn ($link) => $link->site->name);

        // Websites whose wording differs from the most common version need
        // the change. The first of them is the request's own website.
        $needing = $forPage->flatMap(fn ($d) => $d['versions']->slice(1)->flatMap(fn ($v) => $v['sites']))->unique()->values();
        $main = $byName[$needing->first()];

        $request = ChangeRequest::create([
            'reference' => ChangeRequest::generateReference(),
            'request_type' => 'change',
            'site_id' => $main->site_id,
            'page_url' => $main->url(),
            'page_title' => $shared->title,
            'cpt_slug' => $group->shared_cpt_slug,
            // Already approved: it copies wording that's live, and was approved,
            // on the group's other websites. Editing it sends it back for
            // approval (ChangeRequestItem).
            'status' => 'approved',
            'priority' => 'normal',
            'requester_name' => self::REQUESTER,
            'requester_email' => '',
            'assigned_to' => $group->default_assignee_id,
        ]);

        foreach ($forPage->values() as $i => $difference) {
            $mainText = $difference['versions']->first(fn ($v) => in_array($main->site->name, $v['sites'], true))['text'] ?? '';
            $request->items()->create([
                'sort_order' => $i,
                'action_type' => 'change',
                'content_area' => $difference['section'],
                'current_content' => $mainText,
                'description' => $difference['versions']->first()['text'],
            ]);
        }

        foreach ($needing->slice(1) as $name) {
            $link = $byName[$name];
            $request->additionalSites()->attach($link->site_id, ['page_url' => $link->url()]);
        }

        ChangeRequestStatusLog::create([
            'change_request_id' => $request->id, 'user_id' => null,
            'old_status' => 'requested', 'new_status' => 'approved',
        ]);
        $request->notes()->create(['note' => $this->explain($forPage)]);
        AuditService::log(action: 'created', model: $request, description: "Drift check opened {$request->reference}: {$shared->title} differs between websites");

        $this->record($forPage, $request);

        return $request;
    }

    private function explain(Collection $forPage): string
    {
        $lines = ['The drift check found that this need says different things on different websites. It copies the most common wording, which is already live and approved on the other websites, so it needs no approval. If it is edited, it needs approval like any other change.'];
        foreach ($forPage as $difference) {
            $lines[] = '';
            $lines[] = $difference['section'].':';
            foreach ($difference['versions'] as $version) {
                $lines[] = '• '.implode(', ', $version['sites']).': '.($version['text'] === '' ? '(empty)' : $version['text']);
            }
        }

        return implode("\n", $lines);
    }

    private function openRequestFor(SharedPage $shared): ?ChangeRequest
    {
        return SharedDriftFinding::where('shared_page_id', $shared->id)
            ->whereNotNull('change_request_id')
            ->with('changeRequest')
            ->latest('id')->get()
            ->pluck('changeRequest')->filter()
            ->first(fn ($request) => ! in_array($request->status, ChangeRequest::TERMINAL_STATUSES, true));
    }

    private function record(Collection $differences, ?ChangeRequest $request): void
    {
        foreach ($differences as $d) {
            SharedDriftFinding::updateOrCreate(
                ['shared_page_id' => $d['shared']->id, 'section' => $d['section'], 'fingerprint' => $d['fingerprint']],
                ['change_request_id' => $request?->id],
            );
        }
    }
}
