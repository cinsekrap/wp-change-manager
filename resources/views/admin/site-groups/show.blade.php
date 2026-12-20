@extends('layouts.admin')
@section('title', $group->name)

@section('content')
<x-admin.page-header :title="$group->name" lede="Needs on more than one of these websites say the same thing on each, apart from their local sections.">
    <form method="POST" action="{{ route('admin.site-groups.match', $group) }}">
        @csrf
        <button type="submit" class="btn btn-secondary">Link by address</button>
    </form>
    <a href="{{ route('admin.site-groups.edit', $group) }}" class="btn btn-primary">Edit group</a>
</x-admin.page-header>

<div class="card p-5 mb-6 text-sm text-gray-700 space-y-1">
    <p><span class="font-medium text-gray-900">Websites:</span> {{ $group->sites->pluck('name')->join(', ') ?: 'None yet' }}</p>
    <p><span class="font-medium text-gray-900">Local sections:</span> {{ implode(', ', $group->localSections()) ?: 'None: every section is shared' }}</p>
    <p><span class="font-medium text-gray-900">Shared sections approved by:</span> {{ collect($group->default_approvers ?? [])->pluck('name')->join(', ') ?: 'Each website\'s own approvers' }}</p>
</div>

@php
    $siteName = fn ($siteId) => $group->sites->firstWhere('id', $siteId)?->name;
    $lacking = fn ($siteId) => $group->sharedPages->reject(fn ($p) => $p->links->contains('site_id', $siteId));
@endphp

<section id="to-check" class="mb-8">
    <h2 class="text-lg font-semibold text-gray-900 mb-1">To check</h2>
    <p class="text-sm text-gray-600 mb-3">These pages have a different address from a need on another website, but look like the same need. Link each one that is.</p>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead class="bg-gray-50">
                <tr><th>Website</th><th>Page</th><th>Looks like</th><th class="text-right w-28"></th></tr>
            </thead>
            <tbody>
            @forelse($suggested as $row)
                @php $s = $row['suggestion']; @endphp
                <tr>
                    <td class="text-gray-600 whitespace-nowrap">{{ $row['site']->name }}</td>
                    <td><a href="{{ $row['page']->url }}" target="_blank" rel="noopener" class="text-gray-900 hover:underline underline-offset-2">{{ $row['page']->page_title }}</a></td>
                    <td class="text-gray-700">
                        @if($s['shared_page'])
                            {{ $s['shared_page']->title }}
                            <span class="text-xs text-gray-500">on {{ $s['shared_page']->links->map(fn ($l) => $siteName($l->site_id))->filter()->join(', ') }}</span>
                        @else
                            <a href="{{ $s['page']->url }}" target="_blank" rel="noopener" class="hover:underline underline-offset-2">{{ $s['page']->page_title }}</a>
                            <span class="text-xs text-gray-500">on {{ $siteName($s['page']->site_id) }}</span>
                        @endif
                    </td>
                    <td class="text-right">
                        <form method="POST" action="{{ route('admin.site-groups.link', $group) }}">
                            @csrf
                            <input type="hidden" name="page_id" value="{{ $row['page']->id }}">
                            @if($s['shared_page'])
                                <input type="hidden" name="shared_page_id" value="{{ $s['shared_page']->id }}">
                            @else
                                <input type="hidden" name="other_page_id" value="{{ $s['page']->id }}">
                            @endif
                            <button type="submit" class="btn btn-primary btn-sm">Link</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="4" class="p-0"><x-admin.empty-state message="Nothing to check. Every need that looks shared is linked." /></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    @if($single->isNotEmpty())
    <details class="mt-4 card">
        <summary class="cursor-pointer px-5 py-3 text-sm font-medium text-gray-900">On one website only ({{ $single->count() }})</summary>
        <p class="px-5 pb-3 text-sm text-gray-600">A website doesn't have to carry every need. If one of these is a need another website has under a different name, link it here.</p>
        <table class="table">
            <tbody>
            @foreach($single as $row)
                <tr>
                    <td class="text-gray-600 whitespace-nowrap">{{ $row['site']->name }}</td>
                    <td><a href="{{ $row['page']->url }}" target="_blank" rel="noopener" class="text-gray-900 hover:underline underline-offset-2">{{ $row['page']->page_title }}</a></td>
                    <td class="text-right">
                        @php $options = $lacking($row['page']->site_id); @endphp
                        @if($options->isNotEmpty())
                        <form method="POST" action="{{ route('admin.site-groups.link', $group) }}" class="flex items-center justify-end gap-2">
                            @csrf
                            <input type="hidden" name="page_id" value="{{ $row['page']->id }}">
                            <select name="shared_page_id" required class="field-input w-64 py-1 text-sm" aria-label="Need to link {{ $row['page']->page_title }} to">
                                <option value="">Same need as…</option>
                                @foreach($options as $option)
                                    <option value="{{ $option->id }}">{{ $option->title }}</option>
                                @endforeach
                            </select>
                            <button type="submit" class="btn btn-secondary btn-sm">Link</button>
                        </form>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </details>
    @endif
</section>

<section id="differences" class="mb-8">
    <h2 class="text-lg font-semibold text-gray-900 mb-1">Differences between websites ({{ $drift['differences']->count() }})</h2>
    <p class="text-sm text-gray-600 mb-3">
        Shared sections that say different things on different websites, from the wording each website's WordPress connector last sent.
        Every Monday, a new difference opens a request that's already approved, because it copies wording that's live, and approved, on the other websites.
        {{ $drift['compared'] }} {{ Str::plural('need', $drift['compared']) }} compared.
        @if($drift['waiting']->isNotEmpty())
            Not sent any wording yet, so not compared: {{ $drift['waiting']->join(', ', ' and ') }}.
        @endif
    </p>

    @forelse($drift['differences'] as $difference)
        @php $first = $difference['versions']->first(); @endphp
        <div class="card p-5 mb-3">
            <div class="flex flex-wrap items-start justify-between gap-3 mb-3">
                <div>
                    <p class="font-medium text-gray-900">{{ $difference['shared']->title }}</p>
                    <p class="text-sm text-gray-600">{{ $difference['section'] }}</p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    @if($open = $driftRequests[$difference['shared']->id] ?? null)
                        <a href="{{ route('admin.requests.show', $open) }}" class="text-sm text-gray-700 hover:underline underline-offset-2">{{ $open->reference }} · {{ \App\Models\ChangeRequest::statusLabel($open->status, $open->request_type) }}</a>
                    @else
                        <form method="POST" action="{{ route('admin.site-groups.drift-request', $group) }}">
                            @csrf
                            <input type="hidden" name="shared_page_id" value="{{ $difference['shared']->id }}">
                            <button type="submit" class="btn btn-primary">Open a request</button>
                        </form>
                    @endif
                    <form method="POST" action="{{ route('admin.site-groups.intended', $group) }}">
                        @csrf
                        <input type="hidden" name="shared_page_id" value="{{ $difference['shared']->id }}">
                        <input type="hidden" name="section" value="{{ $difference['section'] }}">
                        <input type="hidden" name="fingerprint" value="{{ $difference['fingerprint'] }}">
                        <button type="submit" class="btn btn-secondary">Mark as intended</button>
                    </form>
                </div>
            </div>
            <div class="space-y-3">
                @foreach($difference['versions'] as $i => $version)
                    <div class="rounded-lg border border-gray-200 p-3">
                        <p class="text-xs font-medium text-gray-500 mb-1">{{ implode(', ', $version['sites']) }}</p>
                        <p class="text-sm text-gray-800 whitespace-pre-wrap leading-relaxed">@if($version['text'] === '')<span class="text-gray-400">Empty</span>@elseif($i === 0){{ $version['text'] }}@else{!! \App\Support\WordDiff::toHtml($first['text'], $version['text']) !!}@endif</p>
                    </div>
                @endforeach
            </div>
            @if($difference['versions']->count() > 1)
                <p class="text-xs text-gray-500 mt-2">Changes are shown against the first version.</p>
            @endif
        </div>
    @empty
        <div class="card"><x-admin.empty-state message="{{ $drift['compared'] ? 'No differences: every shared section says the same on each website.' : 'Nothing to compare yet. Differences show here once two websites with the same need have the WordPress connector.' }}" /></div>
    @endforelse

    @if($drift['intended']->isNotEmpty())
        <details class="mt-4 card">
            <summary class="px-5 py-3 cursor-pointer text-sm font-medium text-gray-700">Marked as intended ({{ $drift['intended']->count() }})</summary>
            <ul class="divide-y divide-gray-100">
                @foreach($drift['intended'] as $difference)
                    <li class="px-5 py-3 flex items-center justify-between gap-3 text-sm">
                        <span><span class="font-medium text-gray-900">{{ $difference['shared']->title }}</span> · {{ $difference['section'] }}</span>
                        <form method="POST" action="{{ route('admin.site-groups.intended', $group) }}">
                            @csrf
                            <input type="hidden" name="shared_page_id" value="{{ $difference['shared']->id }}">
                            <input type="hidden" name="section" value="{{ $difference['section'] }}">
                            <button type="submit" class="text-sm text-gray-600 hover:text-gray-900 underline underline-offset-2">Not intended</button>
                        </form>
                    </li>
                @endforeach
            </ul>
            <p class="px-5 pb-3 text-xs text-gray-500">A difference marked as intended shows again if any website's wording changes.</p>
        </details>
    @endif
</section>

<section id="shared-needs">
    <h2 class="text-lg font-semibold text-gray-900 mb-1">Shared needs ({{ $group->sharedPages->count() }})</h2>
    <p class="text-sm text-gray-600 mb-3">Each need and its address on every website that has it. A change to a shared section is made on all of them.</p>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead class="bg-gray-50">
                <tr>
                    <th>Need</th>
                    @foreach($group->sites as $site)<th class="whitespace-nowrap">{{ $site->name }}</th>@endforeach
                </tr>
            </thead>
            <tbody>
            @forelse($group->sharedPages as $shared)
                <tr>
                    <td class="font-medium text-gray-900">{{ $shared->title }}</td>
                    @foreach($group->sites as $site)
                        @php $link = $shared->links->firstWhere('site_id', $site->id); @endphp
                        <td class="text-xs text-gray-600">
                            @if($link)
                                <div class="flex items-center gap-1.5">
                                    <a href="{{ $link->url() }}" target="_blank" rel="noopener" class="hover:underline underline-offset-2 break-all">{{ $link->path }}</a>
                                    <form method="POST" action="{{ route('admin.site-groups.unlink', [$group, $link]) }}" data-confirm="Unlink this page? It becomes this website's own, and changes to it stop reaching the other websites.">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="text-red-500 hover:text-red-700 px-1" aria-label="Unlink {{ $shared->title }} on {{ $site->name }}">&times;</button>
                                    </form>
                                </div>
                            @else
                                <span class="text-gray-400">Not on this website</span>
                            @endif
                        </td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="{{ 1 + $group->sites->count() }}" class="p-0"><x-admin.empty-state message="No shared needs yet. Needs with the same address on two websites are linked when their page lists refresh." /></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</section>
@endsection
