{{-- What this is and where it has got to, answered before any scrolling, with
     the two things you do to a request from anywhere on it: ask the requester,
     and change its status. --}}
@php
    $requesterName = $changeRequest->requester_email ? ($changeRequest->requester_name ?: $changeRequest->requester_email) : null;
    $type = $changeRequest->request_type;
    $typeLine = collect([
        \App\Models\ChangeRequest::typeLabel($type),
        $changeRequest->isContentRequest()
            ? config("content-types.{$changeRequest->content_type}.label")
            : $changeRequest->site?->name,
        $changeRequest->isContentRequest() || $changeRequest->isIssue() ? null : ($changeRequest->cptType->name ?? $changeRequest->cpt_slug),
    ])->filter()->join(' · ');
    $pageLink = match (true) {
        $changeRequest->isIssue() => $changeRequest->issuePageUrl(),
        $changeRequest->isContentRequest(), $changeRequest->isAccessRequest(), (bool) $changeRequest->is_new_page => null,
        default => $changeRequest->page_url,
    };
    $pageHref = $pageLink ? \App\Support\SafeUrl::for($pageLink) : null;
@endphp
<div class="mb-5 space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="flex items-center gap-2 text-[13px] text-ink-3">
            <a href="{{ route('admin.requests.index') }}" class="text-ink-2 hover:text-ink"><span aria-hidden="true">&larr;</span> Back to requests</a>
            <span aria-hidden="true">/</span>
            <span class="tnum">{{ $changeRequest->reference }}</span>
        </p>
        <div class="flex items-center gap-2">
            {{-- Asking is done from the notes box; this goes straight to it. --}}
            @if($changeRequest->status !== 'awaiting_user' && $requesterName && $changeRequest->isActive())
                <a href="#noteBody" class="btn btn-secondary btn-sm">
                    <svg class="size-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4h16v12H5.2L4 17.2z"/></svg>
                    Ask {{ $requesterName }} a question
                </a>
            @endif
            @include('admin.requests.partials._status-menu')
        </div>
    </div>

    <div class="space-y-3">
        <h1 class="page-title">{{ $changeRequest->subjectDescription() }}</h1>
        <div class="flex flex-wrap items-center gap-2">
            @include('partials.status-badge', ['status' => $changeRequest->status, 'requestType' => $type])
            @if($typeLine)
                <span class="chip chip-plain">{{ $typeLine }}</span>
            @endif
            @if($pageHref)
                <a href="{{ $pageHref }}" target="_blank" rel="noopener" class="chip chip-plain text-primary hover:border-primary/40">
                    {{ $changeRequest->page_title ?: $pageLink }}
                    <svg class="size-3" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M14 4h6v6M10 14L20 4M19 13v6a1 1 0 01-1 1H5a1 1 0 01-1-1V6a1 1 0 011-1h6"/></svg>
                </a>
            @elseif($changeRequest->is_new_page && ! $changeRequest->isContentRequest() && ! $changeRequest->isIssue())
                <span class="chip chip-plain">New page: {{ $changeRequest->page_title }}</span>
            @endif
            {{-- Only the priorities that change what you do get a chip. --}}
            @if(in_array($changeRequest->priority, ['high', 'urgent'], true))
                @include('admin.partials.priority-badge', ['priority' => $changeRequest->priority])
            @endif
        </div>
    </div>

    @include('admin.requests.partials._content-stage')
    @include('admin.requests.partials._change-stage')
</div>
