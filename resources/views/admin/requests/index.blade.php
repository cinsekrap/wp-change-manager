@extends('layouts.admin')
@section('title', 'Requests')

@section('content')
@php
    $selectedStatuses = (array) request('status', []);
    $showingClosed = request()->boolean('closed');
    $lede = (!empty($selectedStatuses) ? 'Requests' : ($showingClosed ? 'Open and closed requests' : 'Open requests'))
        .' across all sites'
        .(request('sort') ? '.' : ', most urgent first, then newest.');
@endphp
<x-admin.page-header title="Requests" :lede="$lede">
    {{-- Exports what the filters below are showing: open requests unless asked otherwise. --}}
    <a href="{{ route('admin.requests.export', request()->query()) }}" class="btn btn-secondary">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
        Export CSV
    </a>
</x-admin.page-header>

@php
    $selectedSites = (array) request('site_id', []);
    $selectedPriorities = (array) request('priority', []);
    $myRequestsActive = request('my_requests');
    $currentSort = request('sort');
    $currentDir = request('direction', 'asc');

    // Every link on this page carries at least one parameter. A bare address
    // brings back the last filters (see the controller), so "show everything"
    // has to say so outright or it lands back on the old view.
    $base = request()->except(['page', 'restored', 'scope']);
    $listUrl = function (array $params) {
        $params = array_filter($params, fn ($v) => $v !== null && $v !== '' && $v !== []);
        return route('admin.requests.index', $params ?: ['scope' => 'all']);
    };
    // Turn one quick filter on or off, leaving the rest as they are.
    $toggle = function (string $key, $value, array $exclusive = []) use ($base, $listUrl) {
        $params = $base;
        if ((string) ($params[$key] ?? '') === (string) $value) {
            unset($params[$key]);
        } else {
            $params[$key] = $value;
            foreach ($exclusive as $other) {
                unset($params[$other]);
            }
        }
        return $listUrl($params);
    };
    $sortParams = function($column) use ($currentSort, $currentDir, $base) {
        $params = $base;
        $params['sort'] = $column;
        $params['direction'] = ($currentSort === $column && $currentDir === 'asc') ? 'desc' : 'asc';
        return $params;
    };

    $chipKeys = ['my_requests', 'overdue', 'approvers', 'replied'];
    $unassignedActive = request('assigned_to') === 'unassigned';
    // All turns the quick filters off and keeps the rest (search, site and so on).
    $allParams = array_diff_key($base, array_flip($chipKeys));
    if ($unassignedActive) {
        unset($allParams['assigned_to']);
    }
    $chips = [
        ['label' => 'All', 'active' => !$unassignedActive && empty(array_filter(request()->only($chipKeys))), 'url' => $listUrl($allParams)],
        ['label' => 'Mine', 'active' => (bool) $myRequestsActive, 'url' => $toggle('my_requests', 1, ['assigned_to'])],
        ['label' => 'Unassigned', 'active' => $unassignedActive, 'url' => $toggle('assigned_to', 'unassigned', ['my_requests'])],
        ['label' => 'Overdue', 'active' => request()->boolean('overdue'), 'url' => $toggle('overdue', 1)],
        ['label' => 'With approvers', 'active' => request('approvers') === 'waiting', 'url' => $toggle('approvers', 'waiting')],
    ];
    // Reached from the dashboard's to-do list; shown only while in use.
    if (request('approvers') === 'slow') {
        $chips[] = ['label' => 'Approver waiting '.\App\Http\Controllers\Admin\DashboardController::APPROVER_WAIT_WORKING_DAYS.'+ working days', 'active' => true, 'url' => $toggle('approvers', 'slow')];
    }
    if (request()->boolean('replied')) {
        $chips[] = ['label' => 'Requester replied', 'active' => true, 'url' => $toggle('replied', 1)];
    }
@endphp

@if(request('restored'))
<p class="text-sm text-gray-500 mb-3" role="status">
    Filters restored from your last visit ·
    <a href="{{ route('admin.requests.index', ['scope' => 'all']) }}" class="font-medium text-primary hover:underline">Clear</a>
</p>
@endif

{{-- Quick filters. Each is an on/off switch that keeps the other filters. --}}
<div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <nav class="flex flex-wrap items-center gap-2" aria-label="Quick filters">
        @foreach($chips as $chip)
        <a href="{{ $chip['url'] }}" @if($chip['active']) aria-current="true" @endif
            class="inline-flex items-center px-3.5 py-1.5 text-sm font-medium rounded-full transition-colors {{ $chip['active'] ? 'bg-primary text-white' : 'bg-gray-100 text-gray-600 hover:bg-gray-200' }}">
            {{ $chip['label'] }}
            @if($chip['active'] && $chip['label'] !== 'All')
                <svg class="w-3 h-3 ml-1.5" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            @endif
        </a>
        @endforeach
    </nav>
    {{-- Picking statuses outright already decides whether closed ones show. --}}
    @if(empty($selectedStatuses))
    <a href="{{ $toggle('closed', 1) }}" role="switch" aria-checked="{{ $showingClosed ? 'true' : 'false' }}"
        class="inline-flex items-center gap-2 text-sm text-gray-600 hover:text-gray-900">
        <span class="relative inline-flex h-5 w-9 flex-shrink-0 rounded-full transition-colors {{ $showingClosed ? 'bg-primary' : 'bg-gray-300' }}">
            <span class="absolute top-0.5 h-4 w-4 rounded-full bg-white shadow transition-all {{ $showingClosed ? 'left-4.5' : 'left-0.5' }}"></span>
        </span>
        Show closed
    </a>
    @endif
</div>

{{-- Filters --}}
<form method="GET" action="{{ route('admin.requests.index') }}" class="card card-body mb-6" id="filterForm">
    @foreach(['my_requests', 'overdue', 'approvers', 'replied', 'closed'] as $carried)
        @if(request($carried))<input type="hidden" name="{{ $carried }}" value="{{ request($carried) }}">@endif
    @endforeach
    @if($currentSort)<input type="hidden" name="sort" value="{{ $currentSort }}"><input type="hidden" name="direction" value="{{ $currentDir }}">@endif
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div>
            <label for="filterSearch" class="block text-xs font-medium text-gray-500 mb-1">Search</label>
            <input type="text" id="filterSearch" name="search" value="{{ request('search') }}" placeholder="Reference, title, name, email..."
                class="field-input">
        </div>

        {{-- Status multi-select dropdown --}}
        <div>
            <label class="block text-xs font-medium text-gray-500 mb-1">Status</label>
            <div class="relative multi-dropdown">
                <button type="button" onclick="this.nextElementSibling.classList.toggle('hidden')" aria-haspopup="true" aria-expanded="false"
                    class="field-input text-left bg-white flex items-center justify-between">
                    <span class="multi-label truncate">{{ empty($selectedStatuses) ? 'All statuses' : count($selectedStatuses) . ' selected' }}</span>
                    <svg class="w-3 h-3 text-gray-400 flex-shrink-0 ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </button>
                <div class="hidden absolute z-20 mt-1 w-full bg-white border border-gray-200 rounded-lg shadow-lg py-1 max-h-60 overflow-y-auto">
                    <label class="flex items-center px-3 py-1.5 hover:bg-gray-50 cursor-pointer text-sm border-b border-gray-100 font-medium">
                        <input type="checkbox" id="statusSelectAll" class="select-all-toggle h-3.5 w-3.5 text-primary border-gray-300 rounded mr-2">
                        All
                    </label>
                    @foreach(\App\Models\ChangeRequest::STATUSES as $status)
                    <label class="flex items-center px-3 py-1.5 hover:bg-gray-50 cursor-pointer text-sm">
                        <input type="checkbox" name="status[]" value="{{ $status }}" {{ in_array($status, $selectedStatuses) ? 'checked' : '' }}
                            class="h-3.5 w-3.5 text-primary border-gray-300 rounded mr-2">
                        {{ \App\Models\ChangeRequest::statusLabel($status) }}
                    </label>
                    @endforeach
                </div>
            </div>
        </div>

        {{-- Priority multi-select dropdown --}}
        <div>
            <label class="block text-xs font-medium text-gray-500 mb-1">Priority</label>
            <div class="relative multi-dropdown">
                <button type="button" onclick="this.nextElementSibling.classList.toggle('hidden')" aria-haspopup="true" aria-expanded="false"
                    class="field-input text-left bg-white flex items-center justify-between">
                    <span class="multi-label truncate">{{ empty($selectedPriorities) ? 'All priorities' : count($selectedPriorities) . ' selected' }}</span>
                    <svg class="w-3 h-3 text-gray-400 flex-shrink-0 ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </button>
                <div class="hidden absolute z-20 mt-1 w-full bg-white border border-gray-200 rounded-lg shadow-lg py-1 max-h-60 overflow-y-auto">
                    @foreach(\App\Models\ChangeRequest::PRIORITIES as $priority)
                    <label class="flex items-center px-3 py-1.5 hover:bg-gray-50 cursor-pointer text-sm">
                        <input type="checkbox" name="priority[]" value="{{ $priority }}" {{ in_array($priority, $selectedPriorities) ? 'checked' : '' }}
                            class="h-3.5 w-3.5 text-primary border-gray-300 rounded mr-2">
                        {{ ucfirst($priority) }}
                    </label>
                    @endforeach
                </div>
            </div>
        </div>

        {{-- Site multi-select dropdown --}}
        <div>
            <label class="block text-xs font-medium text-gray-500 mb-1">Site</label>
            <div class="relative multi-dropdown">
                <button type="button" onclick="this.nextElementSibling.classList.toggle('hidden')" aria-haspopup="true" aria-expanded="false"
                    class="field-input text-left bg-white flex items-center justify-between">
                    <span class="multi-label truncate">{{ empty($selectedSites) ? 'All sites' : count($selectedSites) . ' selected' }}</span>
                    <svg class="w-3 h-3 text-gray-400 flex-shrink-0 ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </button>
                <div class="hidden absolute z-20 mt-1 w-full bg-white border border-gray-200 rounded-lg shadow-lg py-1 max-h-60 overflow-y-auto">
                    @foreach($sites as $site)
                    <label class="flex items-center px-3 py-1.5 hover:bg-gray-50 cursor-pointer text-sm whitespace-nowrap">
                        <input type="checkbox" name="site_id[]" value="{{ $site->id }}" {{ in_array((string)$site->id, $selectedSites) ? 'checked' : '' }}
                            class="h-3.5 w-3.5 text-primary border-gray-300 rounded mr-2 flex-shrink-0">
                        <span class="truncate">{{ $site->name }}</span>
                    </label>
                    @endforeach
                </div>
            </div>
        </div>

        {{-- Assigned to dropdown --}}
        <div>
            <label class="block text-xs font-medium text-gray-500 mb-1">Assigned to</label>
            <select name="assigned_to" onchange="this.form.submit()"
                class="field-input bg-white">
                <option value="">All</option>
                <option value="unassigned" {{ request('assigned_to') === 'unassigned' ? 'selected' : '' }}>Unassigned</option>
                @foreach($adminUsers as $admin)
                    <option value="{{ $admin->id }}" {{ request('assigned_to') == $admin->id ? 'selected' : '' }}>{{ $admin->name }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label for="filterType" class="block text-xs font-medium text-gray-500 mb-1">Type</label>
            <select id="filterType" name="type" onchange="this.form.submit()" class="field-input bg-white">
                <option value="">All types</option>
                @foreach(\App\Models\ChangeRequest::TYPE_LABELS as $type => $typeLabel)
                    <option value="{{ $type }}" {{ request('type') === $type ? 'selected' : '' }}>{{ $typeLabel }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="block text-xs font-medium text-gray-500 mb-1">From</label>
            <input type="date" name="date_from" value="{{ request('date_from') }}"
                class="field-input" onchange="this.form.submit()">
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-500 mb-1">To</label>
            <input type="date" name="date_to" value="{{ request('date_to') }}"
                class="field-input" onchange="this.form.submit()">
        </div>
    </div>
    @if(collect(request()->only(['search', 'status', 'site_id', 'priority', 'date_from', 'date_to', 'assigned_to', 'type', 'my_requests', 'overdue', 'approvers', 'replied', 'closed', 'sort']))->filter()->isNotEmpty())
    <div class="flex items-center justify-end gap-3 mt-3 pt-3 border-t border-gray-100">
        <a href="{{ route('admin.requests.index', ['scope' => 'all']) }}" class="text-sm text-gray-500 hover:text-gray-900">Clear filters</a>
    </div>
    @endif
</form>

{{-- Results --}}
<div class="card overflow-hidden">
    <div class="overflow-x-auto">
    <table class="table table-compact">
        <thead class="bg-gray-50">
            <tr>
                <th class="w-8">
                    <input type="checkbox" id="selectAll" class="h-3.5 w-3.5 text-primary border-gray-300 rounded">
                </th>
                @foreach([
                    'reference' => 'Reference',
                    'site' => 'Site',
                    'requester_name' => 'Requester',
                ] as $col => $label)
                <th>
                    <a href="{{ route('admin.requests.index', $sortParams($col)) }}" class="group inline-flex items-center hover:text-gray-700 transition-colors">
                        {{ $label }}
                        @if($currentSort === $col)
                            <svg class="w-3 h-3 ml-1 text-primary" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $currentDir === 'asc' ? 'M5 15l7-7 7 7' : 'M19 9l-7 7-7-7' }}"/></svg>
                        @else
                            <svg class="w-3 h-3 ml-1 text-gray-300 opacity-0 group-hover:opacity-100 transition-opacity" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 11l5-5 5 5M7 13l5 5 5-5"/></svg>
                        @endif
                    </a>
                </th>
                @endforeach
                <th>Items</th>
                <th>Assigned</th>
                @foreach([
                    'priority' => 'Priority / SLA',
                    'status' => 'Status',
                    'created_at' => 'Date',
                ] as $col => $label)
                <th>
                    <a href="{{ route('admin.requests.index', $sortParams($col)) }}" class="group inline-flex items-center hover:text-gray-700 transition-colors">
                        {{ $label }}
                        @if($currentSort === $col)
                            <svg class="w-3 h-3 ml-1 text-primary" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $currentDir === 'asc' ? 'M5 15l7-7 7 7' : 'M19 9l-7 7-7-7' }}"/></svg>
                        @else
                            <svg class="w-3 h-3 ml-1 text-gray-300 opacity-0 group-hover:opacity-100 transition-opacity" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 11l5-5 5 5M7 13l5 5 5-5"/></svg>
                        @endif
                    </a>
                </th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse($requests as $req)
            <tr class="hover:bg-gray-50">
                <td onclick="event.stopPropagation()">
                    {{-- The statuses this row can take, so the bulk menu offers only those every selected row can. --}}
                    <input type="checkbox" class="row-checkbox h-3.5 w-3.5 text-primary border-gray-300 rounded" value="{{ $req->id }}"
                        data-status-options="{{ implode(' ', $req->statusOptions()) }}" data-request-type="{{ $req->request_type }}" aria-label="Select {{ $req->reference }}">
                </td>
                @php
                    $subject = $req->isAccessRequest()
                        ? 'Access: '.($req->cptType->name ?? $req->cpt_slug)
                        : $req->subjectDescription();
                @endphp
                <td class="cursor-pointer" onclick="window.location='{{ route('admin.requests.show', $req) }}'">
                    <span class="inline-flex items-center whitespace-nowrap">
                        <a href="{{ route('admin.requests.show', $req) }}" class="text-primary hover:underline font-medium text-sm">{{ $req->reference }}</a>
                        @if($req->isContentRequest())
                            {{-- Same icon as the Content menu. After the reference, so references stay aligned. --}}
                            <span class="ml-1.5 text-gray-500" title="New content request">
                                <svg class="w-4 h-4" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                <span class="sr-only">New content request</span>
                            </span>
                        @elseif($req->isAccessRequest())
                            <span class="ml-1.5 text-gray-500" title="Access request">
                                <svg class="w-4 h-4" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"/></svg>
                                <span class="sr-only">Access request</span>
                            </span>
                        @elseif($req->isBug())
                            <span class="ml-1.5 text-gray-500" title="Bug report">
                                <svg class="w-4 h-4" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-2.2 0-4 1.8-4 4v3a4 4 0 008 0v-3c0-2.2-1.8-4-4-4zm0 0V6m-3-1.5L10.5 6m4.5-1.5L13.5 6M8 12H4m16 0h-4M8 16l-3 2m11-2l3 2M8 9.5L5 8m11 1.5L19 8"/></svg>
                                <span class="sr-only">Bug report</span>
                            </span>
                        @elseif($req->isIdea())
                            <span class="ml-1.5 text-gray-500" title="Idea">
                                <svg class="w-4 h-4" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.663 17h4.673M12 3v1m6.364 1.636l-.707.707M21 12h-1M4 12H3m3.343-5.657l-.707-.707m2.828 9.9a5 5 0 117.072 0l-.548.547A3.374 3.374 0 0014 18.469V19a2 2 0 11-4 0v-.531c0-.895-.356-1.754-.988-2.386l-.548-.547z"/></svg>
                                <span class="sr-only">Idea</span>
                            </span>
                        @endif
                    </span>
                    {{-- What it is about, capped like the other free-text columns. --}}
                    <span class="block max-w-[200px] truncate text-xs text-gray-500 mt-0.5" title="{{ $subject }}">{{ $subject }}</span>
                </td>
                {{-- Free-text columns are capped and cut short with an ellipsis (full text
                     on hover), so one long name cannot push the table into a sideways scroll. --}}
                <td class="text-gray-600 cursor-pointer" onclick="window.location='{{ route('admin.requests.show', $req) }}'">
                    <span class="block max-w-[120px] truncate" title="{{ $req->site->name ?? '' }}">{{ $req->site->name ?? '—' }}</span>
                </td>
                <td class="text-gray-600 cursor-pointer" onclick="window.location='{{ route('admin.requests.show', $req) }}'">
                    <span class="block max-w-[150px] truncate" title="{{ $req->requester_name }}">{{ $req->requester_name ?: '—' }}</span>
                </td>
                <td class="text-gray-600 cursor-pointer" onclick="window.location='{{ route('admin.requests.show', $req) }}'">
                    <div class="flex items-center space-x-1.5">
                        @if(!in_array($req->request_type, ['change', null], true))
                        {{-- Content and access requests have no line items to tick off. --}}
                        <span class="text-xs text-gray-300">—</span>
                        @elseif($req->items_count > 0)
                        <span class="text-xs {{ $req->items_done_count === $req->items_count ? 'text-emerald-600 font-medium' : 'text-gray-500' }}">{{ $req->items_done_count }}/{{ $req->items_count }}</span>
                        <div class="w-10 h-1.5 bg-gray-200 rounded-full overflow-hidden">
                            <div class="h-full rounded-full {{ $req->items_done_count === $req->items_count ? 'bg-emerald-500' : 'bg-primary' }}" style="width: {{ round(($req->items_done_count / $req->items_count) * 100) }}%"></div>
                        </div>
                        @else
                        <span class="text-xs text-gray-300">0</span>
                        @endif
                    </div>
                </td>
                <td class="text-gray-600 cursor-pointer whitespace-nowrap" onclick="window.location='{{ route('admin.requests.show', $req) }}'">
                    @if($req->assignee)
                        <span class="inline-flex items-center" title="{{ $req->assignee->name }}">
                            <span class="inline-flex items-center justify-center w-5 h-5 rounded-full bg-primary/10 text-primary text-[10px] font-semibold mr-1.5 flex-shrink-0">{{ strtoupper(substr($req->assignee->name, 0, 1)) }}</span>
                            <span class="text-sm max-w-[120px] truncate">{{ $req->assignee->name }}</span>
                        </span>
                    @else
                        <span class="text-gray-300">—</span>
                    @endif
                </td>
                <td class="cursor-pointer" onclick="window.location='{{ route('admin.requests.show', $req) }}'">
                    <div class="flex items-center space-x-1.5">
                        @include('admin.partials.priority-badge', ['priority' => $req->priority ?? 'normal'])
                        @if(!$req->hasSla())
                            {{-- No SLA on content, bugs or ideas. --}}
                        @elseif($req->slaStopped())
                            {{-- Same words as the request page, so a pause reads the same everywhere. --}}
                            <span class="inline-block w-2 h-2 rounded-full bg-purple-500 flex-shrink-0" title="{{ $req->slaPausedLabel() }}"></span>
                        @elseif($req->isActive())
                            @php $slaStatus = $req->slaStatus(); @endphp
                            @if($slaStatus === 'on_track')
                                <span class="inline-block w-2 h-2 rounded-full bg-emerald-500 flex-shrink-0" title="On track"></span>
                            @elseif($slaStatus === 'at_risk')
                                <span class="inline-block w-2 h-2 rounded-full bg-amber-500 flex-shrink-0" title="At risk"></span>
                            @else
                                <span class="inline-block w-2 h-2 rounded-full bg-red-500 flex-shrink-0 animate-pulse" title="Overdue"></span>
                            @endif
                        @endif
                    </div>
                </td>
                <td class="cursor-pointer" onclick="window.location='{{ route('admin.requests.show', $req) }}'">
                    @include('partials.status-badge', ['status' => $req->status, 'requestType' => $req->request_type])
                </td>
                <td class="text-gray-500 cursor-pointer whitespace-nowrap" onclick="window.location='{{ route('admin.requests.show', $req) }}'">{{ $req->created_at->format('d M Y') }}</td>
            </tr>
            @empty
            <tr><td colspan="9" class="p-0">
                <x-admin.empty-state message="No requests match these filters." />
            </td></tr>
            @endforelse
        </tbody>
    </table>
    </div>
</div>

<div class="mt-4">{{ $requests->links() }}</div>

{{-- Bulk action bar --}}
<div id="bulkBar" class="hidden fixed bottom-0 left-0 right-0 bg-white/80 backdrop-blur-lg border-t border-gray-200/60 shadow-[0_-4px_24px_rgba(0,0,0,0.08)] z-50">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-3 flex items-center justify-between">
        <div class="flex items-center space-x-4">
            <span class="btn btn-primary btn-sm"><span id="bulkCount">0</span><span class="ml-1 font-medium">selected</span></span>
            <button type="button" onclick="deselectAll()" class="text-sm text-gray-500 hover:text-gray-700 underline">Deselect all</button>
        </div>
        <div class="flex items-center space-x-3">
            {{-- Change Status --}}
            <div class="relative" id="bulkStatusDropdown">
                <button type="button" onclick="document.getElementById('bulkStatusMenu').classList.toggle('hidden')"
                    class="btn btn-primary shadow-sm">
                    Change Status
                    <svg class="w-3 h-3 ml-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </button>
                <div id="bulkStatusMenu" class="hidden absolute bottom-full mb-2 right-0 w-64 bg-white border border-gray-200 rounded-lg shadow-xl py-1 max-h-80 overflow-y-auto">
                    {{-- Only statuses BulkActionController accepts: the others need a
                         reason or a date per request. The script below hides any that
                         some selected request cannot take. Labels come from the model. --}}
                    <p class="px-4 pt-1.5 pb-2 text-xs text-gray-500 border-b border-gray-100">Each requester is emailed, as when changing one request.</p>
                    @foreach(\App\Http\Controllers\Admin\BulkActionController::STATUSES as $status)
                    {{-- Content names some statuses differently ("Live" for Done); the
                         script picks the label that fits what is selected. --}}
                    @php
                        $bulkLabel = \App\Models\ChangeRequest::statusLabel($status);
                        $bulkContentLabel = \App\Models\ChangeRequest::statusLabel($status, 'content');
                    @endphp
                    <button type="button" data-bulk-status="{{ $status }}" data-label="{{ $bulkLabel }}" data-label-content="{{ $bulkContentLabel }}" onclick="bulkChangeStatus('{{ $status }}', this)" class="block w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-50 transition-colors">
                        {{ $bulkLabel }}
                    </button>
                    @endforeach
                    <p id="bulkStatusNone" class="hidden px-4 py-2 text-sm text-gray-500">No status fits every selected request. Select requests of one type.</p>
                </div>
            </div>

            {{-- Assign to --}}
            <div class="relative" id="bulkAssignDropdown">
                <button type="button" onclick="document.getElementById('bulkAssignMenu').classList.toggle('hidden')"
                    class="btn btn-primary shadow-sm">
                    Assign to
                    <svg class="w-3 h-3 ml-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </button>
                <div id="bulkAssignMenu" class="hidden absolute bottom-full mb-2 right-0 w-48 bg-white border border-gray-200 rounded-lg shadow-xl py-1 max-h-60 overflow-y-auto">
                    <button type="button" onclick="bulkAssign('')" class="block w-full text-left px-4 py-2 text-sm text-gray-400 hover:bg-gray-50 transition-colors">Unassign</button>
                    @foreach($adminUsers as $admin)
                    <button type="button" onclick="bulkAssign('{{ $admin->id }}')" class="block w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-50 transition-colors">{{ $admin->name }}</button>
                    @endforeach
                </div>
            </div>

            {{-- Export selected --}}
            <button type="button" onclick="exportSelected()" class="btn btn-secondary shadow-sm">
                <svg class="w-4 h-4 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                Export
            </button>
        </div>
    </div>
</div>

<script>
var form = document.getElementById('filterForm');
var submitTimer = null;
var csrfToken = document.querySelector('meta[name="csrf-token"]').content;

// Filters used to be remembered here in the browser; the server remembers them
// now, so drop the old copy rather than leave it lying around.
try { localStorage.removeItem('acme_requests_filters'); } catch (e) {}

// Debounced auto-submit -- waits 800ms after last checkbox change
function debouncedSubmit() {
    clearTimeout(submitTimer);
    submitTimer = setTimeout(function() { form.submit(); }, 800);
}

form.querySelectorAll('input[type="checkbox"]:not(.select-all-toggle)').forEach(function(cb) {
    cb.addEventListener('change', function() {
        var dd = this.closest('.multi-dropdown');
        if (!dd) return;
        var checked = dd.querySelectorAll('input[type="checkbox"]:checked:not(.select-all-toggle)');
        var total = dd.querySelectorAll('input[type="checkbox"]:not(.select-all-toggle)');
        var label = dd.querySelector('.multi-label');
        var nameAttr = this.name;
        var defaultLabels = { 'status[]': 'All statuses', 'priority[]': 'All priorities', 'site_id[]': 'All sites' };
        var defaultLabel = defaultLabels[nameAttr] || 'All';
        label.textContent = checked.length === 0 ? defaultLabel : checked.length + ' selected';
        // Update "All" toggle if present
        var toggle = dd.querySelector('.select-all-toggle');
        if (toggle) {
            toggle.checked = checked.length === total.length;
            toggle.indeterminate = checked.length > 0 && checked.length < total.length;
        }
        debouncedSubmit();
    });
});

// "All" toggle for status dropdown
var statusSelectAll = document.getElementById('statusSelectAll');
if (statusSelectAll) {
    var statusDd = statusSelectAll.closest('.multi-dropdown');
    var statusCbs = statusDd.querySelectorAll('input[type="checkbox"]:not(.select-all-toggle)');
    var statusChecked = statusDd.querySelectorAll('input[type="checkbox"]:checked:not(.select-all-toggle)');
    statusSelectAll.checked = statusCbs.length > 0 && statusChecked.length === statusCbs.length;
    statusSelectAll.indeterminate = statusChecked.length > 0 && statusChecked.length < statusCbs.length;

    statusSelectAll.addEventListener('change', function() {
        var cbs = statusDd.querySelectorAll('input[type="checkbox"]:not(.select-all-toggle)');
        cbs.forEach(function(cb) { cb.checked = statusSelectAll.checked; });
        var label = statusDd.querySelector('.multi-label');
        label.textContent = statusSelectAll.checked ? cbs.length + ' selected' : 'All statuses';
        debouncedSubmit();
    });
}

// Submit search on Enter
form.querySelector('input[name="search"]').addEventListener('keydown', function(e) {
    if (e.key === 'Enter') { e.preventDefault(); form.submit(); }
});

// Close multi-select dropdowns on click outside
document.addEventListener('click', function(e) {
    document.querySelectorAll('.multi-dropdown').forEach(function(dd) {
        if (!dd.contains(e.target)) {
            var panel = dd.querySelector('.absolute');
            if (panel) panel.classList.add('hidden');
        }
    });
    // Close bulk action menus on click outside
    ['bulkStatusDropdown', 'bulkAssignDropdown'].forEach(function(id) {
        var dd = document.getElementById(id);
        if (dd && !dd.contains(e.target)) {
            var menu = dd.querySelector('[id$="Menu"]');
            if (menu) menu.classList.add('hidden');
        }
    });
});

// ---- Bulk actions ----
var selectAllCb = document.getElementById('selectAll');
var rowCheckboxes = document.querySelectorAll('.row-checkbox');
var bulkBar = document.getElementById('bulkBar');
var bulkCount = document.getElementById('bulkCount');

function getSelectedIds() {
    var ids = [];
    rowCheckboxes.forEach(function(cb) {
        if (cb.checked) ids.push(parseInt(cb.value));
    });
    return ids;
}

function updateBulkBar() {
    var ids = getSelectedIds();
    bulkCount.textContent = ids.length;
    if (ids.length > 0) {
        bulkBar.classList.remove('hidden');
    } else {
        bulkBar.classList.add('hidden');
    }
    // Update select-all state
    selectAllCb.checked = rowCheckboxes.length > 0 && ids.length === rowCheckboxes.length;
    selectAllCb.indeterminate = ids.length > 0 && ids.length < rowCheckboxes.length;
    updateBulkStatusMenu();
}

// Offer a status only if every selected request can take it, so a mixed
// selection never reaches a status half of it will be skipped for.
function updateBulkStatusMenu() {
    var selected = Array.prototype.filter.call(rowCheckboxes, function(cb) { return cb.checked; });
    var contentCount = selected.filter(function(cb) { return cb.dataset.requestType === 'content'; }).length;
    var anyOffered = false;
    document.querySelectorAll('[data-bulk-status]').forEach(function(btn) {
        var status = btn.dataset.bulkStatus;
        var fits = selected.length > 0 && selected.every(function(cb) {
            return (cb.dataset.statusOptions || '').split(' ').indexOf(status) !== -1;
        });
        btn.classList.toggle('hidden', !fits);
        if (fits) anyOffered = true;

        // Content's name when every row is content, both when the lanes are mixed.
        var label = btn.dataset.label;
        if (btn.dataset.labelContent !== label && contentCount > 0) {
            label = contentCount === selected.length ? btn.dataset.labelContent : label + ' / ' + btn.dataset.labelContent;
        }
        btn.textContent = label;
    });
    document.getElementById('bulkStatusNone').classList.toggle('hidden', anyOffered);
}

selectAllCb.addEventListener('change', function() {
    rowCheckboxes.forEach(function(cb) { cb.checked = selectAllCb.checked; });
    updateBulkBar();
});

rowCheckboxes.forEach(function(cb) {
    cb.addEventListener('change', updateBulkBar);
});

function deselectAll() {
    selectAllCb.checked = false;
    rowCheckboxes.forEach(function(cb) { cb.checked = false; });
    updateBulkBar();
}

function bulkChangeStatus(status, btn) {
    var ids = getSelectedIds();
    if (!ids.length) return;
    var label = btn.textContent.trim();
    var effect = ids.length === 1
        ? 'Updates 1 request and emails its requester.'
        : 'Updates ' + ids.length + ' requests and emails their requesters.';
    armConfirm(btn, 'Set to "' + (label || status) + '"? ' + effect + ' Click again to confirm.', function() { doBulkChangeStatus(status, ids); });
}

function doBulkChangeStatus(status, ids) {
    document.getElementById('bulkStatusMenu').classList.add('hidden');

    fetch('{{ route("admin.requests.bulk.status") }}', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
        body: JSON.stringify({ ids: ids, status: status })
    }).then(function(r) { return r.json(); }).then(function(data) {
        if (data.success) {
            sessionStorage.setItem('flashToast', data.message);
            window.location.reload();
        } else {
            showToast('Error: ' + (data.message || 'Something went wrong.'), 'error');
        }
    }).catch(function() { showToast('An error occurred.', 'error'); });
}

function bulkAssign(userId) {
    var ids = getSelectedIds();
    if (!ids.length) return;
    document.getElementById('bulkAssignMenu').classList.add('hidden');

    fetch('{{ route("admin.requests.bulk.assign") }}', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
        body: JSON.stringify({ ids: ids, assigned_to: userId || null })
    }).then(function(r) { return r.json(); }).then(function(data) {
        if (data.success) {
            sessionStorage.setItem('flashToast', data.message);
            window.location.reload();
        } else {
            showToast('Error: ' + (data.message || 'Something went wrong.'), 'error');
        }
    }).catch(function() { showToast('An error occurred.', 'error'); });
}

function exportSelected() {
    var ids = getSelectedIds();
    if (!ids.length) return;
    window.location.href = '{{ route("admin.requests.export") }}?ids=' + ids.join(',');
}
</script>
@endsection
