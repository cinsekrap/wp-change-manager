@extends('layouts.admin')
@section('title', 'Requests')

@section('content')
<x-admin.page-header title="Requests" lede="Everything asked for across all sites, newest first.">
    {{-- Exports what the filters below are showing; with none set, that is everything. --}}
    <a href="{{ route('admin.requests.export', request()->query()) }}" class="btn btn-secondary">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
        Export CSV
    </a>
</x-admin.page-header>

@php
    $selectedStatuses = (array) request('status', []);
    $selectedSites = (array) request('site_id', []);
    $selectedPriorities = (array) request('priority', []);
    $myRequestsActive = request('my_requests');
    $currentSort = request('sort');
    $currentDir = request('direction', 'asc');
    $sortParams = function($column) use ($currentSort, $currentDir) {
        $params = request()->except('page');
        $params['sort'] = $column;
        $params['direction'] = ($currentSort === $column && $currentDir === 'asc') ? 'desc' : 'asc';
        return $params;
    };
@endphp

{{-- My Requests toggle --}}
<div class="mb-4">
    @php
        $myParams = array_merge(request()->query(), ['my_requests' => 1]);
        $allParams = request()->except('my_requests');
    @endphp
    <a href="{{ route('admin.requests.index', $allParams) }}"
        class="inline-flex items-center px-4 py-1.5 text-sm font-medium rounded-full transition-colors {{ !$myRequestsActive ? 'bg-primary text-white' : 'bg-gray-100 text-gray-600 hover:bg-gray-200' }}">
        All Requests
    </a>
    <a href="{{ route('admin.requests.index', $myParams) }}"
        class="inline-flex items-center px-4 py-1.5 text-sm font-medium rounded-full transition-colors {{ $myRequestsActive ? 'bg-primary text-white' : 'bg-gray-100 text-gray-600 hover:bg-gray-200' }}">
        My Requests
    </a>
</div>

{{-- Filters --}}
<form method="GET" action="{{ route('admin.requests.index') }}" class="card card-body mb-6" id="filterForm">
    @if($myRequestsActive)<input type="hidden" name="my_requests" value="1">@endif
    @if($currentSort)<input type="hidden" name="sort" value="{{ $currentSort }}"><input type="hidden" name="direction" value="{{ $currentDir }}">@endif
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div>
            <label class="block text-xs font-medium text-gray-500 mb-1">Search</label>
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Reference, name, email..."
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
    @if(request('search') || !empty($selectedStatuses) || !empty($selectedSites) || !empty($selectedPriorities) || request('date_from') || request('date_to') || request('assigned_to') || request('my_requests') || request('sort'))
    <div class="flex items-center justify-end gap-3 mt-3 pt-3 border-t border-gray-100">
        <a href="{{ route('admin.requests.index') }}" onclick="localStorage.removeItem('acme_requests_filters')" class="text-sm text-gray-500 hover:text-gray-900">Clear filters</a>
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
                    <input type="checkbox" class="row-checkbox h-3.5 w-3.5 text-primary border-gray-300 rounded" value="{{ $req->id }}">
                </td>
                <td class="cursor-pointer" onclick="window.location='{{ route('admin.requests.show', $req) }}'">
                    <span class="inline-flex items-center whitespace-nowrap">
                        <a href="{{ route('admin.requests.show', $req) }}" class="text-primary hover:underline font-medium text-sm">{{ $req->reference }}</a>
                        @if($req->isContentRequest())
                            {{-- Same icon as the Content menu. After the reference, so references stay aligned. --}}
                            <span class="ml-1.5 text-gray-500" title="New content request">
                                <svg class="w-4 h-4" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                <span class="sr-only">New content request</span>
                            </span>
                        @endif
                    </span>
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
                        @if($req->items_count > 0)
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
                        @if($req->slaStopped())
                            <span class="inline-block w-2 h-2 rounded-full bg-purple-500 flex-shrink-0" title="Scheduled{{ $req->scheduled_date ? ' for ' . $req->scheduled_date->format('d M Y') : '' }}"></span>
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
                    @include('partials.status-badge', ['status' => $req->status])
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
                <div id="bulkStatusMenu" class="hidden absolute bottom-full mb-2 right-0 w-48 bg-white border border-gray-200 rounded-lg shadow-xl py-1">
                    {{-- Paused statuses need a reason, which a bulk action cannot
                         carry — BulkActionController rejects them, so do not offer
                         them. Labels come from the model, not a local copy. --}}
                    @foreach(array_diff(\App\Models\ChangeRequest::STATUSES, \App\Models\ChangeRequest::SLA_PAUSED_STATUSES) as $status)
                    <button type="button" onclick="bulkChangeStatus('{{ $status }}', this, '{{ \App\Models\ChangeRequest::statusLabel($status) }}')" class="block w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-50 transition-colors">
                        {{ \App\Models\ChangeRequest::statusLabel($status) }}
                    </button>
                    @endforeach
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
var FILTER_KEY = 'acme_requests_filters';

// Filter persistence — save filters to localStorage, restore on empty visit
(function() {
    var params = new URLSearchParams(window.location.search);
    params.delete('page');
    if (params.toString().length > 0) {
        var saveParams = new URLSearchParams(window.location.search);
        saveParams.delete('page');
        localStorage.setItem(FILTER_KEY, '?' + saveParams.toString());
    } else {
        var saved = localStorage.getItem(FILTER_KEY);
        if (saved) {
            window.location.replace(window.location.pathname + saved);
            return;
        }
    }
})();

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

function bulkChangeStatus(status, btn, label) {
    var ids = getSelectedIds();
    if (!ids.length) return;
    armConfirm(btn, 'Set ' + ids.length + ' request(s) to "' + (label || status) + '"?', function() { doBulkChangeStatus(status, ids); });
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
