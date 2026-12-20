@extends('layouts.admin')
@section('title', 'Dashboard')

@section('content')
@php $update = app(App\Services\UpdateService::class)->checkForUpdates(); @endphp
@if($update['available'])
<div class="mb-5 flex items-center justify-between rounded-[14px] bg-you-soft px-4 py-3">
    <span class="text-sm font-[550] text-you">A new version ({{ $update['latest_version'] }}) is available.</span>
    <a href="{{ route('admin.settings.updates') }}" class="text-sm font-medium text-primary underline decoration-primary/30 underline-offset-2 hover:decoration-current">View update</a>
</div>
@endif
@unless($schedulerOk)
<div class="mb-5 rounded-[14px] bg-urgent-soft px-4 py-3">
    <span class="text-sm text-urgent">
        <strong>Scheduled tasks are not running.</strong>
        {{ $schedulerLastRun ? 'Last heartbeat ' . $schedulerLastRun->diffForHumans() . '.' : 'No heartbeat has ever been recorded.' }}
        Daily reminders, site health checks and upload cleanup will not happen — check the hosting panel's scheduled task is enabled and running <code class="text-xs">artisan schedule:run</code> every minute.
    </span>
</div>
@endunless

@php
    $hour = now()->hour;
    $greeting = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');
    $firstName = \Illuminate\Support\Str::before(trim(auth()->user()->name), ' ');
    $typeIcons = [
        'content' => '<path stroke-linecap="round" stroke-linejoin="round" d="M14 3H7a2 2 0 00-2 2v14a2 2 0 002 2h10a2 2 0 002-2V8zM14 3v5h5M9 13h6M9 17h4"/>',
        'access' => '<path stroke-linecap="round" stroke-linejoin="round" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"/>',
        'bug' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-2.2 0-4 1.8-4 4v3a4 4 0 008 0v-3c0-2.2-1.8-4-4-4zm0 0V6m-3-1.5L10.5 6m4.5-1.5L13.5 6M8 12H4m16 0h-4M8 16l-3 2m11-2l3 2M8 9.5L5 8m11 1.5L19 8"/>',
        'idea' => '<path stroke-linecap="round" stroke-linejoin="round" d="M9 18h6M10 21h4M12 3a6 6 0 00-3.5 10.9c.6.5 1 1.2 1 2.1h5c0-.9.4-1.6 1-2.1A6 6 0 0012 3z"/>',
        'change' => '<path stroke-linecap="round" stroke-linejoin="round" d="M4 20h4L19 9l-4-4L4 16z"/>',
    ];
@endphp

{{-- Where things stand right now. Deliberately above and outside the date range:
     an overdue request is overdue today whatever period is being reported on. --}}
<div class="mb-7 space-y-2.5">
    <h1 class="page-title text-[34px]">{{ $greeting }}, {{ $firstName }}</h1>
    <p class="sr-only">Dashboard</p>
    <div class="flex flex-wrap items-center gap-2">
        <a href="{{ route('admin.requests.index', ['overdue' => 1]) }}" class="chip chip-dot {{ $overdue > 0 ? 'chip-urgent' : 'chip-plain' }} hover:opacity-80">
            <span class="tnum">{{ $overdue }}</span> overdue
        </a>
        <a href="{{ route('admin.requests.index', ['my_requests' => 1]) }}" class="chip chip-plain hover:opacity-80">
            <span class="tnum">{{ $myRequests }}</span> assigned to me
        </a>
        {{-- When it is not running, the banner at the top says so; once is enough. --}}
        @if($schedulerOk)
        <span class="chip chip-dot chip-done" title="Last heartbeat {{ $schedulerLastRun->diffForHumans() }}">Scheduler running</span>
        @endif
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)] gap-6 items-start mb-10">
    {{-- Needs attention: each group opens the requests list filtered to exactly it. --}}
    <section class="card card-body" aria-labelledby="attentionTitle">
        <h2 id="attentionTitle" class="card-title mb-1.5">Needs attention</h2>
        {{-- Sites whose pages are failing to load: shown only while there are some. --}}
        @if($unhealthySites->isNotEmpty())
            @php $anyFailing = $unhealthySites->contains('health_status', App\Models\Site::HEALTH_FAILING); @endphp
            <div class="border-t border-line-soft py-3.5" data-site-health>
                <div class="flex items-center gap-2.5">
                    <span class="chip chip-sm {{ $anyFailing ? 'chip-urgent' : 'chip-you' }} tnum">{{ $unhealthySites->count() }}</span>
                    <a href="{{ route('admin.sites.index') }}" class="font-[650] text-ink hover:text-primary">Site health</a>
                    <span class="flex-1 text-xs text-ink-3">Pages that failed to load on the last check.</span>
                    <a href="{{ route('admin.sites.index') }}" class="shrink-0 text-[13px] font-semibold text-primary hover:underline">View sites</a>
                </div>
                <ul class="mt-1">
                    @foreach($unhealthySites as $site)
                    @php $failedPages = count($site->latestHealthCheck?->failures ?? []); @endphp
                    <li class="flex items-center gap-3 py-2">
                        <span class="type-icon type-bug"><svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4M12 17h.01M10.3 3.9L1.8 18a2 2 0 001.7 3h17a2 2 0 001.7-3L13.7 3.9a2 2 0 00-3.4 0z"/></svg></span>
                        <span class="min-w-0 flex-1">
                            <a href="{{ route('admin.sites.health', $site) }}" class="block truncate text-sm font-[650] text-ink hover:text-primary">{{ $site->name }}</a>
                            <span class="block text-xs text-ink-3">{{ $failedPages }} {{ Str::plural('page', $failedPages) }}{{ $site->health_problem_since ? ', for '.$site->health_problem_since->diffForHumans(syntax: \Carbon\CarbonInterface::DIFF_ABSOLUTE) : '' }}</span>
                        </span>
                        @include('admin.partials.health-badge', ['site' => $site])
                    </li>
                    @endforeach
                </ul>
            </div>
        @endif
        {{-- Site groups waiting on the team: needs to link, and differences nobody's fixing yet. --}}
        @foreach($groupTasks as $task)
            @if($task['to_link'])
            <div class="border-t border-line-soft py-3.5" data-group-task="link">
                <div class="flex items-center gap-2.5">
                    <span class="chip chip-sm chip-you tnum">{{ $task['to_link'] }}</span>
                    <a href="{{ route('admin.site-groups.show', $task['id']) }}#to-check" class="font-[650] text-ink hover:text-primary">Needs to link across {{ $task['name'] }} websites</a>
                    <span class="hidden flex-1 truncate text-xs text-ink-3 sm:block">Pages with a different address that look like a need on another website. Until they're linked, changes and the drift check treat them as separate.</span>
                    <a href="{{ route('admin.site-groups.show', $task['id']) }}#to-check" class="ml-auto shrink-0 text-[13px] font-semibold text-primary hover:underline">Check them</a>
                </div>
            </div>
            @endif
            @if($task['unfixed'])
            <div class="border-t border-line-soft py-3.5" data-group-task="differences">
                <div class="flex items-center gap-2.5">
                    <span class="chip chip-sm chip-you tnum">{{ $task['unfixed'] }}</span>
                    <a href="{{ route('admin.site-groups.show', $task['id']) }}#differences" class="font-[650] text-ink hover:text-primary">Needs that differ across {{ $task['name'] }} websites</a>
                    <span class="hidden flex-1 truncate text-xs text-ink-3 sm:block">Shared sections that say different things, with no request to fix them. Open a request, or mark the difference as intended.</span>
                    <a href="{{ route('admin.site-groups.show', $task['id']) }}#differences" class="ml-auto shrink-0 text-[13px] font-semibold text-primary hover:underline">View</a>
                </div>
            </div>
            @endif
        @endforeach
        @if($attention === [] && $unhealthySites->isEmpty() && $groupTasks === [])
            <p class="border-t border-line-soft pt-3.5 text-sm text-ink-3">Nothing needs attention right now.</p>
        @elseif($attention !== [])
            <ul>
                @foreach($attention as $group)
                <li class="border-t border-line-soft py-3.5">
                    <div class="flex items-center gap-2.5">
                        <span class="chip chip-sm chip-you tnum">{{ $group['count'] }}</span>
                        <a href="{{ $group['url'] }}" class="font-[650] text-ink hover:text-primary">{{ $group['label'] }}</a>
                        <span class="hidden flex-1 truncate text-xs text-ink-3 sm:block">{{ $group['hint'] }}</span>
                        <a href="{{ $group['url'] }}" class="ml-auto shrink-0 text-[13px] font-semibold text-primary hover:underline">{{ $group['count'] === 1 ? 'View' : 'View all '.$group['count'] }}</a>
                    </div>
                    <ul class="mt-1">
                        @foreach($group['examples'] as $req)
                        @php $kind = $req->request_type ?: 'change'; @endphp
                        <li>
                            <a href="{{ route('admin.requests.show', $req) }}" class="flex items-center gap-3 py-2 text-ink hover:text-primary">
                                <span class="type-icon type-{{ $kind }}"><svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">{!! $typeIcons[$kind] ?? $typeIcons['change'] !!}</svg></span>
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate text-sm font-[650]">{{ $req->isAccessRequest() ? 'Access: '.($req->cptType->name ?? $req->cpt_slug) : $req->subjectDescription() }}</span>
                                    <span class="block truncate text-xs text-ink-3"><span class="tnum">{{ $req->reference }}</span>{{ $req->site ? ' · '.$req->site->name : '' }}</span>
                                </span>
                                @if($req->assignee)
                                    <x-admin.avatar :name="$req->assignee->name" size="sm" />
                                @endif
                            </a>
                        </li>
                        @endforeach
                    </ul>
                </li>
                @endforeach
            </ul>
        @endif
    </section>

    {{-- Content pipeline: where every piece of content stands now. --}}
    <section class="card card-body space-y-4" aria-labelledby="pipelineTitle">
        <h2 id="pipelineTitle" class="card-title">Content pipeline</h2>
        <dl class="grid grid-cols-2 gap-2 sm:grid-cols-3">
            @foreach($pipeline['stages'] as $stage)
            <a href="{{ route('admin.requests.index', ['type' => 'content', 'status' => [$stage['status']]]) }}"
               class="flex flex-col-reverse gap-0.5 rounded-xl p-3 hover:ring-1 hover:ring-primary/30 {{ $stage['count'] ? 'bg-done-soft' : 'bg-sunk' }}">
                <dt class="text-xs text-ink-2">{{ $stage['label'] }}</dt>
                <dd class="tnum text-[22px] font-[680] {{ $stage['count'] ? 'text-done' : 'text-ink-3' }}">{{ $stage['count'] }}</dd>
            </a>
            @endforeach
        </dl>
        <a href="{{ route('admin.requests.index', ['type' => 'content', 'approvers' => 'waiting']) }}"
           class="flex items-center justify-between border-t border-line-soft pt-3 text-sm text-ink hover:text-primary">
            <span>With clinicians: <span class="font-semibold">{{ $pipeline['with_clinicians'] }}</span></span>
            @if($pipeline['oldest_days'] !== null)
                <span class="text-xs text-ink-3">oldest {{ $pipeline['oldest_days'] }} {{ Str::plural('day', $pipeline['oldest_days']) }}</span>
            @endif
        </a>
    </section>
</div>

{{-- Everything below is for the selected period. --}}
<div class="mb-4 flex flex-wrap items-end justify-between gap-4">
    <div>
        <h2 class="card-title">Reporting</h2>
        <p class="mt-0.5 text-sm text-ink-3">Management reporting on request volumes, turnaround and approvals for the period.</p>
    </div>
    <form method="GET" action="{{ route('admin.dashboard') }}" class="flex flex-wrap items-end gap-2 max-w-full">
        <div>
            <label for="from" class="block text-xs font-medium text-ink-3 mb-1">From</label>
            <input type="date" id="from" name="from" value="{{ $from->format('Y-m-d') }}" class="field-input py-1.5">
        </div>
        <div>
            <label for="to" class="block text-xs font-medium text-ink-3 mb-1">To</label>
            <input type="date" id="to" name="to" value="{{ $to->format('Y-m-d') }}" class="field-input py-1.5">
        </div>
        <button type="submit" class="btn btn-secondary">Apply</button>
    </form>
</div>
<div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3 mb-6">
    <div class="card card-body">
        <div class="text-xs font-semibold text-ink-3">Submitted</div>
        <div class="tnum text-[28px] font-[680] tracking-[-0.02em] text-ink mt-1">{{ $kpis['submitted'] }}</div>
    </div>
    <div class="card card-body">
        <div class="text-xs font-semibold text-ink-3">Completed</div>
        <div class="tnum text-[28px] font-[680] tracking-[-0.02em] text-ink mt-1">{{ $kpis['completed'] }}</div>
    </div>
    <div class="card card-body">
        <div class="text-xs font-semibold text-ink-3">Avg Days to Complete</div>
        <div class="tnum text-[28px] font-[680] tracking-[-0.02em] text-ink mt-1">{{ $kpis['avg_days'] ?? '—' }}</div>
        {{-- Blended across both lanes this describes neither, so each is shown too. --}}
        <div class="mt-2 text-xs text-gray-500 space-y-0.5">
            <div>Changes: <span class="font-semibold text-gray-700">{{ $kpis['avg_days_change'] ?? '—' }}</span></div>
            <div>Content: <span class="font-semibold text-gray-700">{{ $kpis['avg_days_content'] ?? '—' }}</span></div>
        </div>
    </div>
    <div class="card card-body">
        <div class="text-xs font-semibold text-ink-3">Met SLA</div>
        <div class="tnum text-[28px] font-[680] tracking-[-0.02em] {{ ($kpis['sla_pct'] ?? 100) >= 80 ? 'text-done' : 'text-you' }} mt-1">{{ $kpis['sla_pct'] !== null ? $kpis['sla_pct'] . '%' : '—' }}</div>
        <div class="mt-2 text-xs text-gray-500">Changes only: <span class="font-semibold text-gray-700">{{ $kpis['sla_pct_change'] !== null ? $kpis['sla_pct_change'] . '%' : '—' }}</span></div>
    </div>
    <div class="card card-body">
        <div class="text-xs font-semibold text-ink-3">Declined / Cancelled</div>
        <div class="tnum text-[28px] font-[680] tracking-[-0.02em] text-ink mt-1">{{ $kpis['declined'] + $kpis['cancelled'] }}</div>
    </div>
    <div class="card card-body">
        <div class="text-xs font-semibold text-ink-3">Still Open</div>
        <div class="tnum text-[28px] font-[680] tracking-[-0.02em] text-ink mt-1">{{ $kpis['open'] }}</div>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-8">
    {{-- Submitted vs completed by month --}}
    <div class="card card-body">
        <h2 class="card-title mb-1">Submitted vs Completed</h2>
        <p class="text-xs text-gray-500 mb-4">Per month; completions counted in the month they were finished.</p>
        @php $maxMonthly = max($monthly->map(fn ($m) => max($m['submitted'], $m['completed']))->max() ?: 0, 1); @endphp
        <div class="flex items-end justify-between gap-2" style="height: 200px;">
            @foreach($monthly as $month => $m)
            <div class="flex flex-col items-center flex-1 min-w-0">
                <div class="w-full flex items-end justify-center gap-1" style="height: 160px;">
                    <div class="w-1/2 max-w-6 bg-line rounded-t" title="{{ $m['submitted'] }} submitted"
                         style="height: {{ round($m['submitted'] / $maxMonthly * 100) }}%{{ $m['submitted'] > 0 ? '; min-height: 0.375rem' : '' }}"></div>
                    <div class="w-1/2 max-w-6 bg-primary rounded-t" title="{{ $m['completed'] }} completed"
                         style="height: {{ round($m['completed'] / $maxMonthly * 100) }}%{{ $m['completed'] > 0 ? '; min-height: 0.375rem' : '' }}"></div>
                </div>
                <span class="text-xs text-gray-500 mt-2 truncate">{{ \Illuminate\Support\Carbon::createFromFormat('Y-m', $month)->format('M y') }}</span>
                <span class="text-[10px] text-gray-400">{{ $m['submitted'] }}/{{ $m['completed'] }}</span>
            </div>
            @endforeach
        </div>
        <div class="flex items-center gap-4 mt-3 text-xs text-gray-500">
            <span class="inline-flex items-center"><span class="w-3 h-3 rounded-sm bg-line mr-1.5"></span>Submitted</span>
            <span class="inline-flex items-center"><span class="w-3 h-3 rounded-sm bg-primary mr-1.5"></span>Completed</span>
        </div>
    </div>

    {{-- Turnaround trend --}}
    <div class="card card-body">
        <h2 class="card-title mb-1">Average Days to Complete</h2>
        <p class="text-xs text-gray-500 mb-4">From submission to marked done, by month of completion.</p>
        @php $maxDays = max($monthly->pluck('avg_days')->filter()->max() ?: 0, 1); @endphp
        <div class="flex items-end justify-between gap-3" style="height: 200px;">
            @foreach($monthly as $month => $m)
            <div class="flex flex-col items-center flex-1 min-w-0">
                <span class="text-xs font-semibold text-gray-700 mb-1">{{ $m['avg_days'] ?? '' }}</span>
                <div class="w-full flex flex-col justify-end" style="height: 140px;">
                    <div class="bg-primary rounded-t w-full max-w-12 mx-auto" style="height: {{ $m['avg_days'] ? round($m['avg_days'] / $maxDays * 100) : 0 }}%{{ $m['avg_days'] ? '; min-height: 0.375rem' : '' }}"></div>
                </div>
                <span class="text-xs text-gray-500 mt-2 truncate">{{ \Illuminate\Support\Carbon::createFromFormat('Y-m', $month)->format('M y') }}</span>
            </div>
            @endforeach
        </div>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-8">
    {{-- By site --}}
    <div class="card card-body">
        <h2 class="card-title mb-4">Requests by Site</h2>
        @php $maxSite = max($bySite->pluck('total')->max() ?: 0, 1); @endphp
        <div class="space-y-3">
            @forelse($bySite as $site => $counts)
            <div>
                <div class="flex justify-between items-center mb-1">
                    <span class="text-sm text-gray-600 truncate mr-2">{{ $site }}</span>
                    <span class="text-sm font-semibold text-gray-800 flex-shrink-0">{{ $counts['completed'] }}/{{ $counts['total'] }} done</span>
                </div>
                <div class="w-full bg-sunk rounded-full h-2 relative">
                    <div class="bg-line h-2 rounded-full absolute inset-y-0 left-0" style="width: {{ round($counts['total'] / $maxSite * 100) }}%"></div>
                    <div class="bg-primary h-2 rounded-full absolute inset-y-0 left-0" style="width: {{ round($counts['completed'] / $maxSite * 100) }}%"></div>
                </div>
            </div>
            @empty
            <p class="text-sm text-gray-500">No requests in this period.</p>
            @endforelse
        </div>
    </div>

    {{-- By content type --}}
    <div class="card card-body">
        <h2 class="card-title mb-1">Requests by Content Type</h2>
        <p class="text-xs text-gray-500 mb-4">Page changes and access requests. New content has its own pipeline above.</p>
        @php $maxCpt = max($byCpt->max() ?: 0, 1); @endphp
        <div class="space-y-3">
            @forelse($byCpt as $cpt => $count)
            <div>
                <div class="flex justify-between items-center mb-1">
                    <span class="text-sm text-gray-600 truncate mr-2">{{ $cpt }}</span>
                    <span class="text-sm font-semibold text-gray-800">{{ $count }}</span>
                </div>
                <div class="w-full bg-sunk rounded-full h-2">
                    <div class="bg-primary h-2 rounded-full" style="width: {{ round($count / $maxCpt * 100) }}%"></div>
                </div>
            </div>
            @empty
            <p class="text-sm text-gray-500">No requests in this period.</p>
            @endforelse
        </div>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-8">
    {{-- Approvals --}}
    <div class="card card-body">
        <h2 class="card-title mb-4">Approvals</h2>
        <dl class="grid grid-cols-3 gap-4">
            <div>
                <dt class="text-xs font-semibold text-ink-3">Avg Response</dt>
                <dd class="page-title mt-1">{{ $approvals['avg_response_days'] !== null ? $approvals['avg_response_days'].' '.Str::plural('day', $approvals['avg_response_days'] == 1 ? 1 : 2) : '—' }}</dd>
            </div>
            <div>
                <dt class="text-xs font-semibold text-ink-3">Responses</dt>
                <dd class="page-title mt-1">{{ $approvals['responded'] }}</dd>
            </div>
            <div>
                <dt class="text-xs font-semibold text-ink-3">Declined or changes asked</dt>
                <dd class="text-2xl font-semibold {{ $approvals['rejected'] ? 'text-you' : 'text-ink' }} mt-1">{{ $approvals['rejected'] }}</dd>
            </div>
        </dl>
        <p class="text-xs text-gray-500 mt-3">Response time is measured from when the approver was asked to when they responded. Every round counts: content sent back for changes twice counts twice.</p>
    </div>

    {{-- Access requests --}}
    <div class="card card-body">
        <h2 class="card-title mb-4">Access Requests</h2>
        <dl class="grid grid-cols-2 gap-4">
            <div>
                <dt class="text-xs font-semibold text-ink-3">Submitted</dt>
                <dd class="page-title mt-1">{{ $access['total'] }}</dd>
            </div>
            <div>
                <dt class="text-xs font-semibold text-ink-3">Avg Days to Train</dt>
                <dd class="page-title mt-1">{{ $access['avg_training_days'] !== null ? $access['avg_training_days'] : '—' }}</dd>
            </div>
        </dl>
        <p class="text-xs text-gray-500 mt-3">Training turnaround runs from the training email being sent to the recipient confirming.</p>
    </div>
</div>
@endsection
