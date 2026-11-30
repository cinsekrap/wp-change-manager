@extends('layouts.public')
@section('title', 'Content suggestions')

@section('content')
<div class="card card-body mb-6">
    <h1 class="text-xl font-bold text-gray-900 mb-2">Content suggestions</h1>
    <p class="text-sm text-gray-600 mb-4">
        Everything that has been suggested, and where it has got to. New content takes time to plan and write, so some of these will sit here a while — that is the process working, not a request being ignored.
    </p>

    <form method="GET" action="{{ route('suggestions') }}" role="search">
        <label for="suggestions-search" class="block text-sm font-medium text-gray-700 mb-1">Search suggestions, including content that is already live</label>
        <div class="flex gap-2">
            <input type="search" id="suggestions-search" name="q" value="{{ $search }}" placeholder="For example, sexual health"
                class="field-input">
            <button type="submit" class="btn btn-secondary">Search</button>
        </div>
    </form>
</div>

{{-- Confirmations about one card are shown on that card. --}}
@if(session('success') && ! session('watched'))
    <div class="mb-6 p-4 bg-green-50 border border-green-200 text-green-700 text-sm rounded-lg">{{ session('success') }}</div>
@endif

@if($search !== '')
    <p class="mb-4 text-sm text-gray-600">
        {{ $entries->total() }} {{ Str::plural('result', $entries->total()) }} for “{{ $search }}”.
        <a href="{{ route('suggestions') }}" class="text-primary underline decoration-primary/30 underline-offset-2 hover:decoration-current">Clear search</a>
    </p>
@endif

@forelse($entries as $entry)
    @php
        $isLive = $entry->status === 'done';
        $isThisCard = old('watch_reference') === $entry->reference;
        $watchError = $isThisCard ? $errors->watch->first('email') : null;
        $watched = session('watched') === $entry->reference;
    @endphp
    <div class="card card-body mb-4" id="suggestion-{{ $entry->reference }}">
        <div class="flex flex-wrap items-start justify-between gap-3 mb-2">
            <div>
                <h2 class="card-title">{{ $entry->public_title }}</h2>
                <p class="text-xs text-gray-500 mt-1">{{ $entry->reference }} · suggested {{ $entry->created_at->diffForHumans() }}</p>
            </div>
            <span class="text-xs font-semibold px-3 py-1 rounded-full whitespace-nowrap {{ $isLive ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-700' }}">
                {{ \App\Models\ChangeRequest::publicStatusLabel($entry->status, 'content') }}
            </span>
        </div>

        <p class="text-sm text-gray-600">
            @if(isset($contentTypes[$entry->content_type]))
                {{ $contentTypes[$entry->content_type]['label'] }}
            @endif
        </p>

        <p class="text-sm text-gray-600 mt-1">
            <span class="font-semibold">{{ $entry->allSites()->count() > 1 ? 'Sites' : 'Site' }}:</span>
            {{ $entry->allSites()->pluck('name')->join(', ') }}
        </p>

        @if($watched)
            <p class="mt-4 p-3 bg-green-50 border border-green-200 text-green-700 text-sm rounded-lg" role="status">{{ session('success') }}</p>
        @elseif($isLive)
            {{-- Nothing left to follow: it is published. --}}
        @else
            {{-- One button per card; the address field only appears for the
                 card someone actually wants to follow. --}}
            <details class="mt-4 group" @if($isThisCard) open @endif>
                <summary class="btn btn-secondary btn-sm cursor-pointer list-none [&::-webkit-details-marker]:hidden">Notify me</summary>
                <form method="POST" action="{{ route('suggestions.watch', $entry->reference) }}" class="mt-3">
                    @csrf
                    <label for="watch-{{ $entry->id }}" class="block text-sm text-gray-700 mb-1">Your email address — we will ask you to confirm it</label>
                    <div class="flex flex-wrap gap-2">
                        <input type="email" id="watch-{{ $entry->id }}" name="email" required autocomplete="email"
                            value="{{ $isThisCard ? old('email') : '' }}"
                            @if($watchError) aria-invalid="true" aria-describedby="watch-{{ $entry->id }}-error" autofocus @endif
                            class="field-input flex-1 min-w-0 {{ $watchError ? 'border-status-error' : '' }}">
                        <button type="submit" class="btn btn-primary">Send me updates</button>
                    </div>
                    @if($watchError)
                        <p class="field-error" id="watch-{{ $entry->id }}-error">{{ $watchError }}</p>
                    @endif
                </form>
            </details>
        @endif
    </div>
@empty
    <div class="card card-body text-sm text-gray-600">
        @if($search !== '')
            Nothing matches “{{ $search }}”. Try a shorter or different word.
        @else
            Nothing here yet. Suggestions appear once a content designer has looked at them.
        @endif
    </div>
@endforelse

<div class="mt-6">{{ $entries->links() }}</div>
@endsection
