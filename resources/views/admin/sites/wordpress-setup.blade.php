@extends('layouts.admin')
@section('title', 'Set up WordPress for '.$site->name)

@section('content')
<div class="max-w-2xl">
    <a href="{{ route('admin.sites.edit', $site) }}#connector" class="text-sm text-ink-3 hover:text-ink">&larr; {{ $site->name }}</a>
    <x-admin.page-header
        :title="'Set up WordPress for '.$site->name"
        lede="Six steps, about ten minutes. Each one ticks itself off here as soon as ACME Change sees it has worked, so keep this page open beside WordPress." />

    <div id="setup-steps" data-status="{{ route('admin.sites.wordpress-setup.status', $site) }}">
        @include('admin.sites._wordpress-setup-steps')
    </div>

    <details class="card card-body mt-6 text-sm">
        <summary class="cursor-pointer font-medium text-ink">Can't use the Connect button?</summary>
        <p class="mt-2 text-ink-3">On {{ $site->name }}'s page, make a connection code under WordPress connector, and paste it into the plugin's settings under "Connect with a code instead".</p>
        <a href="{{ route('admin.sites.edit', $site) }}#connector" class="btn btn-secondary btn-sm mt-3">Go to the connection code</a>
    </details>
</div>

<script>
{
    const box = document.getElementById('setup-steps');
    let timer = null;
    const check = async () => {
        if (document.hidden) return;
        try {
            const res = await fetch(box.dataset.status, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' });
            if (!res.ok) return;
            const data = await res.json();
            box.innerHTML = data.html;
            if (data.done && timer) { clearInterval(timer); timer = null; }
        } catch (e) {}
    };
    timer = setInterval(check, 5000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) check(); });
}
</script>
@endsection
