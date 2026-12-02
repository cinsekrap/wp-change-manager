{{-- The fixed facts about the request: where, what kind, when. --}}
@php
    $cr = $changeRequest;
    $row = 'flex justify-between gap-4';
    $contentSites = $cr->isContentRequest() ? $cr->allSites() : collect();
@endphp
<div class="card card-body space-y-2.5 text-[13px]">
    <p class="group-label">Details</p>

    @if($cr->isContentRequest())
        <div class="{{ $row }}"><span class="text-ink-3">Job</span><span class="text-right">{{ config("content-types.{$cr->content_type}.label", 'Not chosen yet') }}</span></div>
        <div class="{{ $row }}"><span class="text-ink-3">{{ $contentSites->count() === 1 ? 'Site' : 'Sites' }}</span><span class="text-right">{{ $contentSites->pluck('name')->join(', ') ?: '—' }}</span></div>
    @else
        <div class="{{ $row }}">
            <span class="text-ink-3">Site</span>
            <span class="flex items-center gap-1.5 text-right">
                {{ $cr->site->name ?? '—' }}
                @if($cr->site)
                    <a href="https://{{ $cr->site->domain }}" target="_blank" rel="noopener" title="View site" class="text-ink-3 hover:text-primary">
                        <svg class="size-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c-1.657 0-3-4.03-3-9s1.343-9 3-9"/></svg>
                        <span class="sr-only">View site</span>
                    </a>
                    <a href="https://{{ $cr->site->domain }}/wp-admin" target="_blank" rel="noopener" title="wp-admin" class="text-ink-3 hover:text-primary">
                        <svg class="size-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.066 2.573c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.573 1.066c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.066-2.573c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                        <span class="sr-only">wp-admin</span>
                    </a>
                @endif
            </span>
        </div>
        @if($cr->isAccessRequest())
            <div class="{{ $row }}"><span class="text-ink-3">Access to</span><span class="text-right">{{ $cr->cptType->name ?? $cr->cpt_slug }}</span></div>
        @elseif(! $cr->isIssue())
            <div class="{{ $row }}"><span class="text-ink-3">Content type</span><span class="text-right">{{ $cr->cptType->name ?? $cr->cpt_slug }}</span></div>
            <div class="{{ $row }}">
                <span class="text-ink-3">{{ $cr->is_new_page ? 'New page' : 'Page' }}</span>
                @if($cr->is_new_page)
                    <span class="text-right">{{ $cr->page_title }}</span>
                @else
                    <a href="{{ \App\Support\SafeUrl::for($cr->page_url) ?? '#' }}" target="_blank" rel="noopener" class="truncate text-right text-primary hover:underline">{{ $cr->page_title ?: $cr->page_url }}</a>
                @endif
            </div>
        @endif
    @endif

    <div class="{{ $row }}"><span class="text-ink-3">Submitted</span><span class="text-right" title="{{ $cr->created_at->format('d M Y H:i') }}">{{ $cr->created_at->format('j M Y, H:i') }}</span></div>
    @if($cr->deadline_reason)
        <div class="{{ $row }}"><span class="shrink-0 text-ink-3">{{ $cr->isContentRequest() ? 'Why by then' : 'Deadline reason' }}</span><span class="text-right">{{ $cr->deadline_reason }}</span></div>
    @endif
    <div class="{{ $row }}"><span class="text-ink-3">Reference</span><span class="tnum">{{ $cr->reference }}</span></div>
</div>
