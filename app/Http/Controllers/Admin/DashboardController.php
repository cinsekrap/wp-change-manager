<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ChangeRequest;
use App\Models\Site;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * The admin landing page: how the team is doing over a period, with the handful
 * of things that need attention right now sitting above it.
 */
class DashboardController extends Controller
{
    /** An approver not heard from in this many working days needs chasing. */
    public const APPROVER_WAIT_WORKING_DAYS = 3;

    /** How long a requester's answer to a question stays flagged. */
    public const REPLIED_WITHIN_DAYS = 2;

    /** The content stages, in order, as the pipeline card shows them. */
    private const CONTENT_STAGES = ['suggested', 'scoped', 'in_progress', 'awaiting_approval', 'approved', 'done'];

    public function index(Request $request)
    {
        $request->validate([
            'from' => 'nullable|date',
            'to' => 'nullable|date|after_or_equal:from',
        ]);

        $from = $request->filled('from')
            ? Carbon::parse($request->input('from'))->startOfDay()
            : now()->subMonths(5)->startOfMonth();
        $to = $request->filled('to')
            ? Carbon::parse($request->input('to'))->endOfDay()
            : now()->endOfDay();

        $requests = ChangeRequest::with(['site', 'statusLogs', 'approvers.recordedByUser', 'decisionLogs', 'cptType'])
            ->whereBetween('created_at', [$from, $to])
            ->get();

        // Completion timestamp = latest transition into 'done'
        $doneAt = function (ChangeRequest $cr): ?Carbon {
            $log = $cr->statusLogs->where('new_status', 'done')->last();
            return $log?->created_at;
        };

        $completed = $requests->filter(fn ($cr) => $cr->status === 'done');

        // A request meets SLA when completed before its deadline, or when the
        // SLA clock was stopped (scheduled to an agreed date / awaiting training).
        // Only requests with a turnaround clock: content, bugs and ideas have none.
        $slaCompleted = $completed->filter(fn ($cr) => $cr->hasSla());
        $metSla = $slaCompleted->filter(function ($cr) use ($doneAt) {
            $done = $doneAt($cr);
            $clockStopped = $cr->statusLogs->whereIn('new_status', ['scheduled', 'training'])->isNotEmpty();
            return $clockStopped || ($done !== null && $done->lte($cr->slaDeadline()));
        });

        $completionDays = $completed
            ->map(fn ($cr) => ($done = $doneAt($cr)) ? round($cr->created_at->diffInHours($done) / 24, 1) : null)
            ->filter(fn ($d) => $d !== null);

        // Content is slow by design and that is reported honestly — but averaged
        // together with changes it produces a middle number describing neither
        // lane, so each is reported on its own as well.
        $daysFor = fn (string $type) => $completed
            ->where('request_type', $type)
            ->map(fn ($cr) => ($done = $doneAt($cr)) ? round($cr->created_at->diffInHours($done) / 24, 1) : null)
            ->filter(fn ($d) => $d !== null);

        $changeDays = $daysFor('change');
        $contentDays = $daysFor('content');

        $kpis = [
            'submitted' => $requests->count(),
            'completed' => $completed->count(),
            'avg_days' => $completionDays->isNotEmpty() ? round($completionDays->avg(), 1) : null,
            'avg_days_change' => $changeDays->isNotEmpty() ? round($changeDays->avg(), 1) : null,
            'avg_days_content' => $contentDays->isNotEmpty() ? round($contentDays->avg(), 1) : null,
            // Split like avg_days above: content is slow by design and would
            // otherwise drag the compliance figure down for the change lane.
            'sla_pct' => $slaCompleted->count() ? (int) round($metSla->count() / $slaCompleted->count() * 100) : null,
            'sla_pct_change' => ($changeCompleted = $completed->where('request_type', 'change'))->count()
                ? (int) round($metSla->where('request_type', 'change')->count() / $changeCompleted->count() * 100)
                : null,
            'declined' => $requests->where('status', 'declined')->count(),
            'cancelled' => $requests->where('status', 'cancelled')->count(),
            'open' => $requests->whereNotIn('status', ChangeRequest::TERMINAL_STATUSES)->count(),
        ];

        // Month-by-month: submitted vs completed (bucketed by completion date)
        $months = [];
        $cursor = $from->copy()->startOfMonth();
        while ($cursor->lte($to)) {
            $months[$cursor->format('Y-m')] = ['submitted' => 0, 'completed' => 0, 'days' => []];
            $cursor->addMonth();
        }
        foreach ($requests as $cr) {
            $key = $cr->created_at->format('Y-m');
            if (isset($months[$key])) {
                $months[$key]['submitted']++;
            }
            if ($cr->status === 'done' && ($done = $doneAt($cr))) {
                $dKey = $done->format('Y-m');
                if (isset($months[$dKey])) {
                    $months[$dKey]['completed']++;
                    $months[$dKey]['days'][] = $cr->created_at->diffInHours($done) / 24;
                }
            }
        }
        $monthly = collect($months)->map(fn ($m) => [
            'submitted' => $m['submitted'],
            'completed' => $m['completed'],
            'avg_days' => $m['days'] !== [] ? round(array_sum($m['days']) / count($m['days']), 1) : null,
        ]);

        // Breakdown by site and content type
        $bySite = $requests->groupBy(fn ($cr) => $cr->site?->name ?? 'Unknown')
            ->map(fn ($group) => [
                'total' => $group->count(),
                'completed' => $group->where('status', 'done')->count(),
            ])
            ->sortByDesc('total')
            ->take(8);

        // Content is not a page type: it would show up here as one big "Content"
        // bar. It has its own pipeline card instead.
        $byCpt = $requests->reject(fn ($cr) => $cr->isContentRequest() || $cr->isIssue())->groupBy(fn ($cr) => $cr->cptType?->name ?? ucfirst($cr->cpt_slug ?? 'Unknown'))
            ->map(fn ($group) => $group->count())
            ->sortDesc()
            ->take(8);

        // Approval friction, from every answer as it was given: each round
        // counts, so a revision can't make a response disappear, and every
        // "no" counted is also a response. A response recorded by hand can be
        // dated before the approver was asked, which would count as negative
        // time; it counts as an answer on the spot instead. Only an
        // approver's answer counts as a "no" — not an admin moving the status.
        $decisions = $requests->flatMap(fn (ChangeRequest $cr) => $cr->approvalDecisions());
        $approvals = [
            'avg_response_days' => $decisions->isNotEmpty()
                ? round($decisions->map(fn ($d) => max(0, Carbon::parse($d->asked_at ?? $d->responded_at)->diffInHours($d->responded_at, false)) / 24)->avg(), 1)
                : null,
            'responded' => $decisions->count(),
            'rejected' => $decisions->whereIn('status', ['rejected', 'declined'])->count(),
        ];

        // Access requests: training turnaround (approved -> trained)
        $accessRequests = $requests->filter(fn ($cr) => $cr->isAccessRequest());
        $trainingDays = $accessRequests->map(function ($cr) {
            $start = $cr->statusLogs->where('new_status', 'training')->first()?->created_at;
            $end = $cr->statusLogs->where('new_status', 'trained')->first()?->created_at;
            return ($start && $end) ? $start->diffInHours($end) / 24 : null;
        })->filter(fn ($d) => $d !== null);
        $access = [
            'total' => $accessRequests->count(),
            'avg_training_days' => $trainingDays->isNotEmpty() ? round($trainingDays->avg(), 1) : null,
        ];

        return view('admin.dashboard', array_merge(
            compact('from', 'to', 'kpis', 'monthly', 'bySite', 'byCpt', 'approvals', 'access'),
            $this->currentState(),
        ));
    }

    /**
     * Where things stand right now, which is not a question about a reporting
     * period: an overdue request is overdue today whatever dates are in the
     * filter. Kept apart from $kpis for that reason — mixing them into the same
     * numbers would make the date range appear to change them.
     */
    private function currentState(): array
    {
        $overdue = ChangeRequest::overdue()->count();

        $myRequests = ChangeRequest::where('assigned_to', auth()->id())
            ->open()
            ->count();

        // Scheduler heartbeat, written every minute by routes/console.php.
        // Defensive on purpose: whatever is in the cache (missing, legacy
        // object, corrupt), a bad heartbeat must show the warning, never 500.
        try {
            $heartbeat = Cache::get('scheduler_last_run');
        } catch (\Throwable) {
            $heartbeat = null;
        }
        $schedulerLastRun = is_numeric($heartbeat) ? Carbon::createFromTimestamp((int) $heartbeat) : null;
        $schedulerOk = $schedulerLastRun !== null && $schedulerLastRun->gt(now()->subMinutes(5));

        return array_merge(
            compact('overdue', 'myRequests', 'schedulerLastRun', 'schedulerOk'),
            [
                'attention' => $this->needsAttention(),
                'groupTasks' => \App\Support\GroupTasks::counts(),
                'unhealthySites' => $this->unhealthySites(),
                'pipeline' => $this->contentPipeline(),
            ],
        );
    }

    /**
     * Sites with a page failing to load, worst first. Inactive sites aren't
     * checked, so a result left over from before they were switched off is
     * not news.
     */
    private function unhealthySites()
    {
        return Site::active()
            ->unhealthy()
            ->with('latestHealthCheck')
            ->orderByRaw('case when health_status = ? then 0 else 1 end', [Site::HEALTH_FAILING])
            ->orderBy('health_problem_since')
            ->get();
    }

    /**
     * The to-do list: each group is a filter on the requests list, so the count
     * here and the list it links to cannot disagree. Empty groups are dropped.
     */
    private function needsAttention(): array
    {
        $groups = [
            [
                // Open and unowned, whatever stage it is at: on hold or waiting
                // on a clinician still needs someone keeping an eye on it.
                'label' => 'Unassigned',
                'hint' => 'Open requests nobody has picked up.',
                'query' => ChangeRequest::open()->whereNull('assigned_to'),
                'params' => ['assigned_to' => 'unassigned'],
            ],
            [
                'label' => 'Overdue',
                'hint' => 'Past their SLA deadline.',
                'query' => ChangeRequest::overdue(),
                'params' => ['overdue' => 1],
            ],
            [
                'label' => 'Waiting on an approver',
                'hint' => 'Asked more than '.self::APPROVER_WAIT_WORKING_DAYS.' working days ago with no answer.',
                'query' => ChangeRequest::waitingOnApprover(now()->subWeekdays(self::APPROVER_WAIT_WORKING_DAYS)),
                'params' => ['approvers' => 'slow'],
            ],
            [
                'label' => 'Requester replied',
                'hint' => 'Answered a question in the last '.self::REPLIED_WITHIN_DAYS.' days.',
                'query' => ChangeRequest::requesterReplied(now()->subDays(self::REPLIED_WITHIN_DAYS)),
                'params' => ['replied' => 1],
            ],
        ];

        return collect($groups)
            ->map(function (array $group) {
                $count = (clone $group['query'])->count();

                return [
                    'label' => $group['label'],
                    'hint' => $group['hint'],
                    'count' => $count,
                    'url' => route('admin.requests.index', $group['params']),
                    // A few by name, oldest first, so the list reads as things to do.
                    'examples' => $count === 0 ? collect() : $group['query']
                        ->with(['cptType', 'site:id,name', 'assignee:id,name'])
                        ->oldest()
                        ->take(3)
                        // issue_details holds a bug's or idea's summary, its title.
                        ->get(['id', 'reference', 'request_type', 'page_url', 'page_title', 'public_title', 'content_type', 'cpt_slug', 'issue_details', 'site_id', 'assigned_to', 'created_at']),
                ];
            })
            ->filter(fn (array $group) => $group['count'] > 0)
            ->values()
            ->all();
    }

    /**
     * Content as it stands: how many pieces are at each stage, and what is
     * sitting with clinicians.
     */
    private function contentPipeline(): array
    {
        $counts = ChangeRequest::where('request_type', 'content')
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $stages = collect(self::CONTENT_STAGES)->map(fn (string $status) => [
            'status' => $status,
            'label' => $status === 'done' ? 'Live' : ChangeRequest::statusLabel($status, 'content'),
            'count' => (int) ($counts[$status] ?? 0),
        ]);

        // Content can also be scheduled, paused or waiting on its suggester. Only
        // shown when something is there, so the usual case stays six lines.
        $elsewhere = $counts
            ->except(array_merge(self::CONTENT_STAGES, ChangeRequest::TERMINAL_STATUSES))
            ->map(fn ($total, $status) => [
                'status' => $status,
                'label' => ChangeRequest::statusLabel($status, 'content'),
                'count' => (int) $total,
            ])
            ->values();

        // When each clinician still to answer was asked.
        $askedAt = ChangeRequest::where('request_type', 'content')
            ->waitingOnApprover()
            ->with(['approvers' => fn ($q) => $q->outForDecision()])
            ->get()
            ->map(fn (ChangeRequest $cr) => $cr->approvers
                ->map(fn ($a) => $a->requested_at)
                ->min());

        $oldest = $askedAt->filter()->min();

        return [
            'stages' => $stages->concat($elsewhere)->all(),
            'with_clinicians' => $askedAt->count(),
            'oldest_days' => $oldest ? (int) $oldest->diffInDays(now()) : null,
        ];
    }
}
