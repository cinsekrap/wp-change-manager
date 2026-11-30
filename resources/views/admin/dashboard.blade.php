@extends('layouts.admin')
@section('title', 'Dashboard')

@section('content')
@php $update = app(App\Services\UpdateService::class)->checkForUpdates(); @endphp
@if($update['available'])
<div class="mb-4 p-3 bg-amber-50 border border-amber-200 rounded-lg flex items-center justify-between">
    <span class="text-sm text-amber-800">A new version ({{ $update['latest_version'] }}) is available.</span>
    <a href="{{ route('admin.settings.updates') }}" class="text-sm font-medium text-primary underline decoration-primary/30 underline-offset-2 hover:decoration-current">View update</a>
</div>
@endif
@unless($schedulerOk)
<div class="mb-4 p-3 bg-red-50 border border-red-200 rounded-lg">
    <span class="text-sm text-red-800">
        <strong>Scheduled tasks are not running.</strong>
        {{ $schedulerLastRun ? 'Last heartbeat ' . $schedulerLastRun->diffForHumans() . '.' : 'No heartbeat has ever been recorded.' }}
        Daily reminders, site health checks and upload cleanup will not happen — check the hosting panel's scheduled task is enabled and running <code class="text-xs">artisan schedule:run</code> every minute.
    </span>
</div>
@endunless

<div class="flex flex-wrap items-center justify-between gap-4 mb-6">
    <div>
        <h1 class="page-title">Dashboard</h1>
        <p class="text-sm text-gray-500 mt-1">Management reporting on request volumes, turnaround and approvals.</p>
    </div>
    <form method="GET" action="{{ route('admin.dashboard') }}" class="flex flex-wrap items-end gap-2 max-w-full">
        <div>
            <label for="from" class="block text-xs font-medium text-gray-500 mb-1">From</label>
            <input type="date" id="from" name="from" value="{{ $from->format('Y-m-d') }}"
                class="field-input">
        </div>
        <div>
            <label for="to" class="block text-xs font-medium text-gray-500 mb-1">To</label>
            <input type="date" id="to" name="to" value="{{ $to->format('Y-m-d') }}"
                class="field-input">
        </div>
        <button type="submit" class="btn btn-primary">Apply</button>
    </form>
</div>

{{-- Where things stand right now. Deliberately above and outside the date range:
     an overdue request is overdue today whatever period is being reported on. --}}
<div class="flex flex-wrap items-center gap-3 mb-6">
    <a href="{{ route('admin.requests.index', ['overdue' => 1]) }}"
       class="inline-flex items-center gap-2 px-4 py-2 rounded-full text-sm font-medium border transition-colors
              {{ $overdue > 0 ? 'bg-red-50 text-red-700 border-red-200 hover:bg-red-100' : 'bg-white text-gray-600 border-gray-200 hover:bg-gray-50' }}">
        <span class="text-lg font-bold leading-none">{{ $overdue }}</span> overdue
    </a>
    <a href="{{ route('admin.requests.index', ['my_requests' => 1]) }}"
       class="inline-flex items-center gap-2 px-4 py-2 rounded-full text-sm font-medium bg-white text-gray-600 border border-gray-200 hover:bg-gray-50 transition-colors">
        <span class="text-lg font-bold leading-none text-primary">{{ $myRequests }}</span> assigned to me
    </a>
    {{-- When it is not running, the banner at the top says so; once is enough. --}}
    @if($schedulerOk)
    <span class="inline-flex items-center px-3 py-1.5 rounded-full text-xs font-medium bg-emerald-50 text-emerald-700 border border-emerald-200" title="Last heartbeat {{ $schedulerLastRun->diffForHumans() }}">
        <span class="w-2 h-2 rounded-full bg-emerald-500 mr-2"></span>Scheduler running
    </span>
    @endif
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-8">
    {{-- Needs attention: each group opens the requests list filtered to exactly it. --}}
    <section class="card card-body lg:col-span-2" aria-labelledby="attentionTitle">
        <h2 id="attentionTitle" class="card-title mb-4">Needs attention</h2>
        {{-- Sites whose pages are failing to load: shown only while there are some. --}}
        @if($unhealthySites->isNotEmpty())
            @php $anyFailing = $unhealthySites->contains('health_status', App\Models\Site::HEALTH_FAILING); @endphp
            <div class="pb-3 mb-3 border-b border-gray-100" data-site-health>
                <div class="flex items-baseline justify-between gap-3">
                    <a href="{{ route('admin.sites.index') }}" class="text-sm font-medium text-gray-900 hover:text-primary">
                        <span class="inline-flex items-center justify-center min-w-6 h-6 px-1.5 mr-2 rounded-full {{ $anyFailing ? 'bg-red-100 text-red-800' : 'bg-amber-100 text-amber-800' }} text-xs font-semibold">{{ $unhealthySites->count() }}</span>Site health
                    </a>
                    <a href="{{ route('admin.sites.index') }}" class="text-xs font-medium text-primary hover:underline flex-shrink-0">View sites &rarr;</a>
                </div>
                <p class="text-xs text-gray-500 mt-1 ml-8">Pages that failed to load on the last check.</p>
                <ul class="mt-1.5 ml-8 space-y-1">
                    @foreach($unhealthySites as $site)
                    @php $failedPages = count($site->latestHealthCheck?->failures ?? []); @endphp
                    <li class="text-sm flex flex-wrap items-center gap-x-2 gap-y-0.5">
                        @include('admin.partials.health-badge', ['site' => $site])
                        <a href="{{ route('admin.sites.health', $site) }}" class="text-primary hover:underline">{{ $site->name }}</a>
                        <span class="text-gray-500 text-xs">{{ $failedPages }} {{ Str::plural('page', $failedPages) }}{{ $site->health_problem_since ? ', for '.$site->health_problem_since->diffForHumans(syntax: \Carbon\CarbonInterface::DIFF_ABSOLUTE) : '' }}</span>
                    </li>
                    @endforeach
                </ul>
            </div>
        @endif
        @if($attention === [] && $unhealthySites->isEmpty())
            <p class="text-sm text-gray-500">Nothing needs attention right now.</p>
        @elseif($attention !== [])
            <ul class="divide-y divide-gray-100">
                @foreach($attention as $group)
                <li class="py-3 first:pt-0 last:pb-0">
                    <div class="flex items-baseline justify-between gap-3">
                        <a href="{{ $group['url'] }}" class="text-sm font-medium text-gray-900 hover:text-primary">
                            <span class="inline-flex items-center justify-center min-w-6 h-6 px-1.5 mr-2 rounded-full bg-amber-100 text-amber-800 text-xs font-semibold">{{ $group['count'] }}</span>{{ $group['label'] }}
                        </a>
                        <a href="{{ $group['url'] }}" class="text-xs font-medium text-primary hover:underline flex-shrink-0">{{ $group['count'] === 1 ? 'View' : 'View all '.$group['count'] }} &rarr;</a>
                    </div>
                    <p class="text-xs text-gray-500 mt-1 ml-8">{{ $group['hint'] }}</p>
                    <ul class="mt-1.5 ml-8 space-y-0.5">
                        @foreach($group['examples'] as $req)
                        <li class="text-sm truncate">
                            <a href="{{ route('admin.requests.show', $req) }}" class="text-primary hover:underline">{{ $req->reference }}</a>
                            <span class="text-gray-600 ml-1">{{ $req->isAccessRequest() ? 'Access: '.($req->cptType->name ?? $req->cpt_slug) : $req->subjectDescription() }}</span>
                        </li>
                        @endforeach
                    </ul>
                </li>
                @endforeach
            </ul>
        @endif
    </section>

    {{-- Content pipeline: where every piece of content stands now. --}}
    <section class="card card-body" aria-labelledby="pipelineTitle">
        <h2 id="pipelineTitle" class="card-title mb-4">Content pipeline</h2>
        <dl class="space-y-1.5">
            @foreach($pipeline['stages'] as $stage)
            <div class="flex items-center justify-between text-sm">
                <dt><a href="{{ route('admin.requests.index', ['type' => 'content', 'status' => [$stage['status']]]) }}" class="text-gray-600 hover:text-primary hover:underline">{{ $stage['label'] }}</a></dt>
                <dd class="font-semibold {{ $stage['count'] ? 'text-gray-900' : 'text-gray-300' }}">{{ $stage['count'] }}</dd>
            </div>
            @endforeach
        </dl>
        <a href="{{ route('admin.requests.index', ['type' => 'content', 'approvers' => 'waiting']) }}"
           class="mt-4 pt-3 border-t border-gray-100 flex items-center justify-between text-sm text-gray-700 hover:text-primary">
            <span>With clinicians: <span class="font-semibold">{{ $pipeline['with_clinicians'] }}</span></span>
            @if($pipeline['oldest_days'] !== null)
                <span class="text-xs text-gray-500">oldest {{ $pipeline['oldest_days'] }} {{ Str::plural('day', $pipeline['oldest_days']) }}</span>
            @endif
        </a>
    </section>
</div>

{{-- Everything below is for the selected period. --}}
<div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-4 mb-8">
    <div class="card card-body">
        <div class="text-xs font-medium text-gray-500 uppercase tracking-wide">Submitted</div>
        <div class="text-3xl font-semibold text-gray-900 mt-1">{{ $kpis['submitted'] }}</div>
    </div>
    <div class="card card-body">
        <div class="text-xs font-medium text-gray-500 uppercase tracking-wide">Completed</div>
        <div class="text-3xl font-semibold text-gray-900 mt-1">{{ $kpis['completed'] }}</div>
    </div>
    <div class="card card-body">
        <div class="text-xs font-medium text-gray-500 uppercase tracking-wide">Avg Days to Complete</div>
        <div class="text-3xl font-semibold text-gray-900 mt-1">{{ $kpis['avg_days'] ?? '—' }}</div>
        {{-- Blended across both lanes this describes neither, so each is shown too. --}}
        <div class="mt-2 text-xs text-gray-500 space-y-0.5">
            <div>Changes: <span class="font-semibold text-gray-700">{{ $kpis['avg_days_change'] ?? '—' }}</span></div>
            <div>Content: <span class="font-semibold text-gray-700">{{ $kpis['avg_days_content'] ?? '—' }}</span></div>
        </div>
    </div>
    <div class="card card-body">
        <div class="text-xs font-medium text-gray-500 uppercase tracking-wide">Met SLA</div>
        <div class="text-3xl font-semibold {{ ($kpis['sla_pct'] ?? 100) >= 80 ? 'text-emerald-600' : 'text-amber-600' }} mt-1">{{ $kpis['sla_pct'] !== null ? $kpis['sla_pct'] . '%' : '—' }}</div>
        <div class="mt-2 text-xs text-gray-500">Changes only: <span class="font-semibold text-gray-700">{{ $kpis['sla_pct_change'] !== null ? $kpis['sla_pct_change'] . '%' : '—' }}</span></div>
    </div>
    <div class="card card-body">
        <div class="text-xs font-medium text-gray-500 uppercase tracking-wide">Declined / Cancelled</div>
        <div class="text-3xl font-semibold text-gray-900 mt-1">{{ $kpis['declined'] + $kpis['cancelled'] }}</div>
    </div>
    <div class="card card-body">
        <div class="text-xs font-medium text-gray-500 uppercase tracking-wide">Still Open</div>
        <div class="text-3xl font-semibold text-gray-900 mt-1">{{ $kpis['open'] }}</div>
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
                    <div class="w-1/2 max-w-6 bg-gray-300 rounded-t" title="{{ $m['submitted'] }} submitted"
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
            <span class="inline-flex items-center"><span class="w-3 h-3 rounded-sm bg-gray-300 mr-1.5"></span>Submitted</span>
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
                <div class="w-full bg-gray-100 rounded-full h-2 relative">
                    <div class="bg-gray-300 h-2 rounded-full absolute inset-y-0 left-0" style="width: {{ round($counts['total'] / $maxSite * 100) }}%"></div>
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
                <div class="w-full bg-gray-100 rounded-full h-2">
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
                <dt class="text-xs font-medium text-gray-500 uppercase tracking-wide">Avg Response</dt>
                <dd class="page-title mt-1">{{ $approvals['avg_response_days'] !== null ? $approvals['avg_response_days'].' '.Str::plural('day', $approvals['avg_response_days'] == 1 ? 1 : 2) : '—' }}</dd>
            </div>
            <div>
                <dt class="text-xs font-medium text-gray-500 uppercase tracking-wide">Responses</dt>
                <dd class="page-title mt-1">{{ $approvals['responded'] }}</dd>
            </div>
            <div>
                <dt class="text-xs font-medium text-gray-500 uppercase tracking-wide">Rejected or changes asked</dt>
                <dd class="text-2xl font-semibold {{ $approvals['rejected'] ? 'text-amber-700' : 'text-gray-700' }} mt-1">{{ $approvals['rejected'] }}</dd>
            </div>
        </dl>
        <p class="text-xs text-gray-500 mt-3">Response time is measured from when the approver was asked to when they responded. Every round counts: content sent back for changes twice counts twice.</p>
    </div>

    {{-- Access requests --}}
    <div class="card card-body">
        <h2 class="card-title mb-4">Access Requests</h2>
        <dl class="grid grid-cols-2 gap-4">
            <div>
                <dt class="text-xs font-medium text-gray-500 uppercase tracking-wide">Submitted</dt>
                <dd class="page-title mt-1">{{ $access['total'] }}</dd>
            </div>
            <div>
                <dt class="text-xs font-medium text-gray-500 uppercase tracking-wide">Avg Days to Train</dt>
                <dd class="page-title mt-1">{{ $access['avg_training_days'] !== null ? $access['avg_training_days'] : '—' }}</dd>
            </div>
        </dl>
        <p class="text-xs text-gray-500 mt-3">Training turnaround runs from the training email being sent to the recipient confirming.</p>
    </div>
</div>
@endsection
