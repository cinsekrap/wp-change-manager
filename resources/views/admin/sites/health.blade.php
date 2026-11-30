@extends('layouts.admin')
@section('title', $site->name.' health')

@use('App\Models\Site')
@use('App\Services\SiteHealthService')
@use('Illuminate\Support\Carbon')

@php
    // The checks run in UK working hours; their times read best in UK time.
    $local = fn ($time) => Carbon::parse($time)->timezone(SiteHealthService::TIMEZONE);
@endphp

@section('content')
<a href="{{ route('admin.sites.index') }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; Back to sites</a>

<x-admin.page-header :title="$site->name.' health'" lede="Whether this site's pages load. Checked once a day, and every hour while a page is failing.">
    <form method="POST" action="{{ route('admin.sites.health.check', $site) }}" id="checkNowForm">
        @csrf
        <button type="submit" class="btn btn-primary">Check now</button>
    </form>
</x-admin.page-header>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
    {{-- Where it stands now. --}}
    <section class="card card-body" aria-labelledby="nowTitle">
        <h2 id="nowTitle" class="card-title mb-3">Now</h2>
        <div class="flex items-center gap-2 mb-3">
            @include('admin.partials.health-badge', ['site' => $site])
            <span class="text-sm text-gray-500">{{ $site->domain }}</span>
        </div>
        <dl class="space-y-2 text-sm">
            <div>
                <dt class="text-gray-500">Last checked</dt>
                <dd class="text-gray-900">
                    @if($site->health_checked_at)
                        {{ $site->health_checked_at->diffForHumans() }}
                        <span class="text-gray-500">({{ $local($site->health_checked_at)->format('D j M H:i') }}{{ $site->latestHealthCheck ? ', '.$site->latestHealthCheck->pages_checked.' '.Str::plural('page', $site->latestHealthCheck->pages_checked) : '' }})</span>
                    @else
                        Not yet. The first check runs at 6am, or use Check now.
                    @endif
                </dd>
            </div>
            @if($site->health_problem_since)
            <div>
                <dt class="text-gray-500">In trouble since</dt>
                <dd class="text-gray-900">{{ $local($site->health_problem_since)->format('D j M H:i') }} <span class="text-gray-500">({{ $site->health_problem_since->diffForHumans() }})</span></dd>
            </div>
            @endif
            <div>
                <dt class="text-gray-500">SSL certificate</dt>
                <dd class="{{ $site->sslExpiresSoon() ? 'text-amber-800 font-medium' : 'text-gray-900' }}">
                    @if($site->ssl_expires_at)
                        {{ $site->ssl_expires_at->isPast() ? 'Expired' : 'Expires' }} {{ $local($site->ssl_expires_at)->format('j M Y') }}
                        <span class="{{ $site->sslExpiresSoon() ? '' : 'text-gray-500' }}">({{ $site->ssl_expires_at->diffForHumans() }})</span>
                        @if($site->sslExpiresSoon())
                            <span class="block text-xs font-normal mt-0.5">Renew it{{ $site->ssl_expires_at->isPast() ? '' : ' before then' }}, or visitors see a security warning.</span>
                        @endif
                    @elseif($site->health_full_checked_at)
                        <span class="text-gray-500">Couldn't be read from here.</span>
                    @else
                        <span class="text-gray-500">Not checked yet.</span>
                    @endif
                </dd>
            </div>
        </dl>
        @unless($site->is_active)
            <p class="mt-3 text-xs text-gray-500">This site is inactive, so it isn't checked automatically.</p>
        @endunless
    </section>

    {{-- The pages failing now, and since when. --}}
    <section class="card lg:col-span-2" aria-labelledby="failingTitle">
        <div class="card-header">
            <h2 id="failingTitle" class="card-title">Failing pages</h2>
        </div>
        @if($failures->isEmpty())
            <p class="card-body text-sm text-gray-500">
                {{ $site->health_status === Site::HEALTH_OK ? 'Every page on the last check loaded.' : 'Nothing to show until the site has been checked.' }}
            </p>
        @else
            <ul class="divide-y divide-gray-100">
                @foreach($failures as $failure)
                <li class="px-5 py-3">
                    <div class="flex flex-wrap items-baseline justify-between gap-x-3">
                        <a href="{{ $failure['url'] }}" target="_blank" rel="noopener" class="text-sm font-medium text-primary hover:underline break-all">{{ $failure['title'] ?: $failure['url'] }}</a>
                        <span class="text-xs text-gray-500 whitespace-nowrap">first seen {{ $local($failure['first_seen'])->format('D j M H:i') }}</span>
                    </div>
                    @if($failure['title'])
                        <p class="text-xs text-gray-500 break-all">{{ $failure['url'] }}</p>
                    @endif
                    <p class="text-sm text-gray-800 mt-1">
                        {{ $failure['reason'] }}
                        @if($failure['status_code'] && ! str_contains($failure['reason'], 'HTTP '))
                            <span class="text-gray-500">(HTTP {{ $failure['status_code'] }})</span>
                        @endif
                    </p>
                </li>
                @endforeach
            </ul>
        @endif
    </section>

    {{-- Sitemap pages that 404: listed, but not counted against the site. --}}
    @php $missingPages = $site->missingPages(); @endphp
    @if($missingPages !== [])
    <section class="card lg:col-span-2" aria-labelledby="missingTitle">
        <div class="card-header">
            <h2 id="missingTitle" class="card-title">Pages not found</h2>
        </div>
        <p class="px-5 pt-3 text-sm text-gray-600">
            These are in the site's sitemap but returned "page not found" on the last daily check. If they were removed on purpose, refresh the sitemap and they will drop out. They don't count against the site's health.
        </p>
        <ul class="divide-y divide-gray-100">
            @foreach($missingPages as $page)
            <li class="px-5 py-3">
                <a href="{{ $page['url'] }}" target="_blank" rel="noopener" class="text-sm font-medium text-primary hover:underline break-all">{{ $page['title'] ?: $page['url'] }}</a>
                @if($page['title'])
                    <p class="text-xs text-gray-500 break-all">{{ $page['url'] }}</p>
                @endif
            </li>
            @endforeach
        </ul>
    </section>
    @endif
</div>

{{-- The last 90 days, as runs of trouble rather than every hourly row. --}}
<section class="card card-body" aria-labelledby="historyTitle">
    <h2 id="historyTitle" class="card-title">Last {{ SiteHealthService::KEEP_DAYS }} days</h2>
    <p class="text-sm text-gray-500 mt-1 mb-4">{{ $checkCount }} {{ Str::plural('check', $checkCount) }}.
        @if($spells === [] && $checkCount > 0) No problems found. @endif
    </p>

    @if($spells !== [])
    <ul class="space-y-2 mb-5">
        @foreach($spells as $spell)
        <li class="flex flex-wrap items-baseline gap-x-2 text-sm">
            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium {{ $spell['status'] === Site::HEALTH_FAILING ? 'bg-red-100 text-red-800' : 'bg-amber-100 text-amber-800' }}">{{ $spell['status'] === Site::HEALTH_FAILING ? 'Failing' : 'Problem' }}</span>
            <span class="text-gray-800">
                @if($spell['ended_at'])
                    from {{ $local($spell['started_at'])->format('D j M H:i') }} to {{ $local($spell['ended_at'])->format('D j M H:i') }}
                @else
                    since {{ $local($spell['started_at'])->format('D j M H:i') }}, still going
                @endif
            </span>
            <span class="text-gray-500">&mdash; {{ $spell['pages'] }} {{ Str::plural('page', $spell['pages']) }}</span>
        </li>
        @endforeach
    </ul>
    @endif

    @if($recent->isNotEmpty())
    <details>
        <summary class="text-sm font-medium text-primary cursor-pointer">Recent checks</summary>
        <ul class="mt-3 divide-y divide-gray-100 text-sm">
            @foreach($recent as $check)
            <li class="py-1.5 flex flex-wrap items-baseline gap-x-3">
                <span class="text-gray-700 w-32 shrink-0">{{ $local($check->checked_at)->format('D j M H:i') }}</span>
                <span class="text-gray-500 w-36 shrink-0">{{ $check->kind === 'full' ? 'Full check' : 'Re-check' }}, {{ $check->pages_checked }} {{ Str::plural('page', $check->pages_checked) }}</span>
                <span class="{{ $check->status === Site::HEALTH_OK ? 'text-emerald-700' : ($check->status === Site::HEALTH_FAILING ? 'text-red-700' : 'text-amber-700') }}">
                    {{ count($check->failures ?? []) === 0 ? 'All loaded' : count($check->failures).' failed' }}
                </span>
            </li>
            @endforeach
        </ul>
    </details>
    @endif

    <p class="text-xs text-gray-500 mt-5">
        Each day between 6am and 6pm the homepage and up to {{ SiteHealthService::MAX_PAGES }} pages are loaded, a few of each type, moving on to different pages each day.
        A page that fails once marks the site Problem; if it fails again on the next check, the site is Failing.
        Failed pages are checked again every hour, and the site goes back to OK as soon as they load.
    </p>
</section>

<script>
// A full check can take most of a minute when pages are timing out.
document.getElementById('checkNowForm').addEventListener('submit', function () {
    var btn = this.querySelector('button[type="submit"]');
    btn.disabled = true;
    btn.textContent = 'Checking…';
});
</script>
@endsection
