<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Admin') — {{ config('app.name') }}</title>
    @include('layouts.partials.head')
</head>
<body class="min-h-screen">
    <nav class="relative z-20 border-b border-line bg-white/80 backdrop-blur" aria-label="Main">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex items-center gap-6 h-[60px]">
                @php $isContent = request()->routeIs('admin.requests.content.*'); @endphp
                @php $isConfig = request()->routeIs('admin.sites.*', 'admin.cpts.*', 'admin.questions.*', 'admin.settings.*', 'admin.settings.updates*', 'admin.settings.config*', 'admin.settings.notifications*', 'admin.users.*', 'admin.audit-log', 'admin.clinical-approvers.*'); @endphp
                <a href="{{ route('admin.dashboard') }}" class="flex items-center gap-2.5 text-[15px] font-[650] tracking-[-0.01em] text-ink">
                    <span class="grid size-7 place-items-center rounded-lg text-white" style="background: linear-gradient(140deg, #14b8a6, #0f766e); box-shadow: inset 0 -2px 0 rgb(0 0 0 / 0.12)" aria-hidden="true"><svg class="size-4" fill="none" stroke="currentColor" stroke-width="2.6" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg></span>
                    {{ config('app.name') }}
                    <span class="text-xs font-normal text-ink-3">v{{ config('version.current') }}</span>
                </a>
                <div class="hidden md:flex items-center gap-1">
                    <a href="{{ route('admin.dashboard') }}" class="rounded-[9px] px-3 py-[7px] text-sm font-medium {{ request()->routeIs('admin.dashboard') ? 'bg-sunk text-ink' : 'text-ink-2 hover:text-ink hover:bg-sunk/60' }}"{!! request()->routeIs('admin.dashboard') ? ' aria-current="page"' : '' !!}>Dashboard</a>
                    <a href="{{ route('admin.requests.index') }}" class="rounded-[9px] px-3 py-[7px] text-sm font-medium {{ (request()->routeIs('admin.requests.*') && !$isContent) ? 'bg-sunk text-ink' : 'text-ink-2 hover:text-ink hover:bg-sunk/60' }}"{!! (request()->routeIs('admin.requests.*') && !$isContent) ? ' aria-current="page"' : '' !!}>Requests</a>
                    {{-- Content the team starts and runs itself, as opposed to
                         requests that arrive from the public form. --}}
                    <a href="{{ route('admin.requests.content.create') }}" class="rounded-[9px] px-3 py-[7px] text-sm font-medium {{ $isContent ? 'bg-sunk text-ink' : 'text-ink-2 hover:text-ink hover:bg-sunk/60' }}"{!! $isContent ? ' aria-current="page"' : '' !!}>New content</a>

                    <div class="relative" id="configDropdown">
                        <button type="button" onclick="document.getElementById('configMenu').classList.toggle('hidden')" aria-haspopup="true"
                            class="flex items-center gap-1 rounded-[9px] px-3 py-[7px] text-sm font-medium {{ $isConfig ? 'bg-sunk text-ink' : 'text-ink-2 hover:text-ink hover:bg-sunk/60' }}">
                            Configuration
                            <svg class="size-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6"/></svg>
                        </button>
                        <div id="configMenu" class="menu hidden left-0 w-60">
                                {{-- Grouped by subject. Anything a person cannot reach still does
                                     not appear, so the groups describe the work rather than the role. --}}
                                <p class="px-2.5 pt-2 pb-1 group-label">Content</p>
                                <a href="{{ route('admin.sites.index') }}" class="menu-item {{ request()->routeIs('admin.sites.*') ? 'bg-sunk font-[550]' : '' }}">
                                    Sites
                                </a>
                                <a href="{{ route('admin.site-groups.index') }}" class="menu-item {{ request()->routeIs('admin.site-groups.*') ? 'bg-sunk font-[550]' : '' }}">
                                    Site groups
                                </a>
                                @if(auth()->user()->isSuperAdmin())
                                <a href="{{ route('admin.cpts.index') }}" class="menu-item {{ request()->routeIs('admin.cpts.*') ? 'bg-sunk font-[550]' : '' }}">
                                    Content types
                                </a>
                                @endif
                                <a href="{{ route('admin.questions.index') }}" class="menu-item {{ request()->routeIs('admin.questions.*') ? 'bg-sunk font-[550]' : '' }}">
                                    Check questions
                                </a>

                                @if(auth()->user()->isSuperAdmin())
                                <p class="px-2.5 pt-3 pb-1 group-label">People</p>
                                <a href="{{ route('admin.users.index') }}" class="menu-item {{ request()->routeIs('admin.users.*') ? 'bg-sunk font-[550]' : '' }}">
                                    Admins
                                </a>
                                <a href="{{ route('admin.clinical-approvers.index') }}" class="menu-item {{ request()->routeIs('admin.clinical-approvers.*') ? 'bg-sunk font-[550]' : '' }}">
                                    Clinical approvers
                                </a>

                                <p class="px-2.5 pt-3 pb-1 group-label">System</p>
                                <a href="{{ route('admin.settings.mail') }}" class="menu-item {{ request()->routeIs('admin.settings.mail*') ? 'bg-sunk font-[550]' : '' }}">
                                    Mail settings
                                </a>
                                <a href="{{ route('admin.settings.notifications') }}" class="menu-item {{ request()->routeIs('admin.settings.notifications*') ? 'bg-sunk font-[550]' : '' }}">
                                    Notifications and SLA
                                </a>
                                <a href="{{ route('admin.settings.email-log') }}" class="menu-item {{ request()->routeIs('admin.settings.email-log*') ? 'bg-sunk font-[550]' : '' }}">
                                    Email log
                                </a>
                                <a href="{{ route('admin.settings.uploads') }}" class="menu-item {{ request()->routeIs('admin.settings.uploads*') ? 'bg-sunk font-[550]' : '' }}">
                                    File uploads
                                </a>
                                <a href="{{ route('admin.settings.entra') }}" class="menu-item {{ request()->routeIs('admin.settings.entra*') ? 'bg-sunk font-[550]' : '' }}">
                                    Sign-in
                                </a>
                                <a href="{{ route('admin.settings.updates') }}" class="menu-item {{ request()->routeIs('admin.settings.updates*') ? 'bg-sunk font-[550]' : '' }}">
                                    Updates
                                </a>
                                <a href="{{ route('admin.audit-log') }}" class="menu-item {{ request()->routeIs('admin.audit-log') ? 'bg-sunk font-[550]' : '' }}">
                                    Audit log
                                </a>
                                <a href="{{ route('admin.settings.config') }}" class="menu-item {{ request()->routeIs('admin.settings.config*') ? 'bg-sunk font-[550]' : '' }}">
                                    Import / export
                                </a>
                                @endif
                        </div>
                    </div>
                </div>
                <div class="relative ml-auto" id="userDropdown">
                    <button type="button" onclick="document.getElementById('userMenu').classList.toggle('hidden')" aria-haspopup="true"
                        class="flex items-center gap-2.5 rounded-[9px] py-1 pl-1 pr-2 text-sm font-[550] text-ink hover:bg-sunk/60">
                        <x-admin.avatar :name="auth()->user()->name" />
                        {{ auth()->user()->name }}
                        <svg class="size-3.5 text-ink-3" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6"/></svg>
                    </button>
                    <div id="userMenu" class="menu hidden right-0 w-48">
                        <a href="{{ route('admin.password.edit') }}" class="menu-item">Change password</a>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="menu-item">Log out</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </nav>

    <main class="max-w-7xl mx-auto pt-7 pb-14 px-4 sm:px-6 lg:px-8">
        @if(session('success'))
            <div class="mb-5 flex items-center gap-3 rounded-[14px] bg-done-soft px-4 py-3 text-sm font-[550] text-done" role="status">
                <svg class="size-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                {{ session('success') }}
            </div>
        @endif

        @if(session('error'))
            <div class="mb-5 flex items-center gap-3 rounded-[14px] bg-urgent-soft px-4 py-3 text-sm font-[550] text-urgent" role="alert">
                <svg class="size-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.3 3.9L1.8 18a2 2 0 001.7 3h17a2 2 0 001.7-3L13.7 3.9a2 2 0 00-3.4 0z"/></svg>
                {{ session('error') }}
            </div>
        @endif

        @yield('content')
    </main>

    @php
        $whatsNewVersion = config('version.current');
        $whatsNewSeen = \App\Models\Setting::get('whats_new_seen_' . auth()->id());
        $whatsNewNotes = ($whatsNewSeen !== $whatsNewVersion) ? \App\Models\Setting::get('release_notes') : null;
    @endphp

    @if($whatsNewNotes)
    <div id="whatsNewModal" class="fixed inset-0 z-50 flex items-center justify-center">
        <div class="absolute inset-0 bg-black/50" onclick="dismissWhatsNew()"></div>
        <div class="relative w-[90vw] max-w-lg max-h-[60vh] bg-white rounded-2xl shadow-pop flex flex-col">
            <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200">
                <div>
                    <h2 class="card-title">What's new in v{{ $whatsNewVersion }}</h2>
                    <p class="text-xs text-gray-500 mt-0.5">This update has been installed</p>
                </div>
                <button onclick="dismissWhatsNew()" class="text-gray-400 hover:text-gray-600 p-1">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <div class="flex-1 overflow-y-auto px-6 py-4 prose prose-sm max-w-none">
                {!! \Illuminate\Support\Str::markdown($whatsNewNotes, ['html_input' => 'escape', 'allow_unsafe_links' => false]) !!}
            </div>
            <div class="px-6 py-4 border-t border-gray-200 text-right">
                <button onclick="dismissWhatsNew()" class="btn btn-primary">Got it</button>
            </div>
        </div>
    </div>
    @endif

<script>
document.addEventListener('click', function(e) {
    [['configDropdown','configMenu'], ['userDropdown','userMenu']].forEach(function(pair) {
        var dd = document.getElementById(pair[0]);
        var menu = document.getElementById(pair[1]);
        if (dd && menu && !dd.contains(e.target)) menu.classList.add('hidden');
    });
});

// Inline replacement for confirm() dialogs, which browsers suppress on
// inactive tabs (silently cancelling the action). Forms opt in with
// data-confirm="message": the submit button is swapped for an inline
// message with Confirm/Cancel until answered.
document.addEventListener('submit', function(e) {
    var form = e.target;
    if (!form.dataset || !form.dataset.confirm || form.dataset.confirmed === '1') return;
    e.preventDefault();
    if (form.querySelector('.inline-confirm')) return;

    var submitBtn = form.querySelector('[type="submit"], button:not([type])');
    var box = document.createElement('span');
    box.className = 'inline-confirm inline-flex flex-wrap items-center gap-2';

    var msg = document.createElement('span');
    msg.className = 'text-sm text-gray-700';
    msg.textContent = form.dataset.confirm;

    var yes = document.createElement('button');
    yes.type = 'button';
    yes.className = 'btn btn-primary btn-sm';
    yes.textContent = 'Confirm';
    yes.addEventListener('click', function() {
        form.dataset.confirmed = '1';
        form.requestSubmit ? form.requestSubmit() : form.submit();
    });

    var no = document.createElement('button');
    no.type = 'button';
    no.className = 'btn btn-secondary btn-sm';
    no.textContent = 'Cancel';
    no.addEventListener('click', function() {
        box.remove();
        if (submitBtn) submitBtn.classList.remove('hidden');
    });

    box.appendChild(msg);
    box.appendChild(yes);
    box.appendChild(no);
    if (submitBtn) submitBtn.classList.add('hidden');
    form.appendChild(box);
});

// Toast notifications — inline replacement for alert() (same suppression issue).
window.showToast = function(message, type) {
    var holder = document.getElementById('toastHolder');
    if (!holder) {
        holder = document.createElement('div');
        holder.id = 'toastHolder';
        holder.className = 'fixed bottom-4 right-4 z-50 space-y-2 max-w-sm';
        document.body.appendChild(holder);
    }
    var toast = document.createElement('div');
    toast.className = 'px-4 py-2.5 rounded-xl shadow-pop text-sm text-white ' + (type === 'error' ? 'bg-urgent' : 'bg-ink');
    toast.textContent = message;
    holder.appendChild(toast);
    setTimeout(function() { toast.remove(); }, 6000);
};

// Show a toast stashed before a reload (e.g. bulk actions)
document.addEventListener('DOMContentLoaded', function() {
    var flash = sessionStorage.getItem('flashToast');
    if (flash) {
        sessionStorage.removeItem('flashToast');
        showToast(flash);
    }
});

// Two-step arming for buttons whose action runs in JS rather than a form
// submit: first click swaps the label to the confirm message, second click
// (within 5s) runs the action.
window.armConfirm = function(btn, message, onConfirm) {
    if (btn.dataset.armed === '1') {
        clearTimeout(btn._armTimer);
        btn.dataset.armed = '';
        btn.textContent = btn.dataset.originalLabel;
        btn.classList.remove('bg-red-600', 'text-white');
        onConfirm();
        return;
    }
    btn.dataset.armed = '1';
    btn.dataset.originalLabel = btn.textContent;
    btn.textContent = message;
    btn.classList.add('bg-red-600', 'text-white');
    btn._armTimer = setTimeout(function() {
        btn.dataset.armed = '';
        btn.textContent = btn.dataset.originalLabel;
        btn.classList.remove('bg-red-600', 'text-white');
    }, 5000);
};

@if($whatsNewNotes ?? false)
function dismissWhatsNew() {
    document.getElementById('whatsNewModal').remove();
    fetch('{{ route("admin.whats-new.dismiss") }}', {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            'Accept': 'application/json',
        },
    });
}
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape' && document.getElementById('whatsNewModal')) dismissWhatsNew();
});
@endif
</script>
</body>
</html>
