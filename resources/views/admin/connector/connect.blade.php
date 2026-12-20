@extends('layouts.admin')
@section('title', 'Connect WordPress')

@section('content')
<div class="max-w-xl">
    <x-admin.page-header title="Connect WordPress" />

    @if($site)
        <div class="card card-body">
            <p class="text-ink">Connect <strong>{{ $host }}</strong> to ACME Change as <strong>{{ $site->name }}</strong>?</p>
            <p class="text-sm text-ink-3 mt-2">Its WordPress will be able to fetch {{ $site->name }}'s approved changes, say how each went, and send its pages' wording. It can't see other websites or change anything in ACME Change.</p>
            @if($site->plugin_key_hash)
                <p class="text-sm text-amber-800 bg-amber-50 border border-amber-200 rounded-lg p-3 mt-3">{{ $site->name }} is already connected. This replaces that connection, and the old one stops working.</p>
            @endif
            <form method="POST" action="{{ route('admin.connector.approve') }}" class="mt-4 flex flex-wrap gap-2">
                @csrf
                <input type="hidden" name="site_id" value="{{ $site->id }}">
                <input type="hidden" name="return" value="{{ $return }}">
                <input type="hidden" name="state" value="{{ $state }}">
                <button type="submit" class="btn btn-primary">Connect {{ $site->name }}</button>
                <a href="{{ route('admin.sites.edit', $site) }}" class="btn btn-secondary">Cancel</a>
            </form>
        </div>
    @else
        <div class="card card-body">
            <p class="text-ink">No website in ACME Change has the address <strong>{{ $host }}</strong>.</p>
            <p class="text-sm text-ink-3 mt-2">Add it under Configuration › Sites, with {{ $host }} as its domain. Then click Connect to ACME Change in WordPress again.</p>
            <a href="{{ route('admin.sites.index') }}" class="btn btn-secondary mt-4">Go to Sites</a>
        </div>
    @endif
</div>
@endsection
