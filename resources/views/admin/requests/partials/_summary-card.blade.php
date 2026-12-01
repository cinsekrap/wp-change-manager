{{-- Combined request + requester info --}}
<div class="card card-body">
    <div class="flex flex-wrap items-start gap-x-8 gap-y-2 text-sm">
        @if($changeRequest->isContentRequest())
        {{-- Content says what job it does and where it will appear. Its title is
             already the page heading, and "content" is not a page type. --}}
        <div>
            <span class="text-gray-500">Job:</span>
            <span class="font-medium text-gray-900 ml-1">{{ config("content-types.{$changeRequest->content_type}.label", 'Not chosen yet') }}</span>
        </div>
        <div>
            @php $contentSites = $changeRequest->allSites(); @endphp
            <span class="text-gray-500">{{ $contentSites->count() === 1 ? 'Site:' : 'Sites:' }}</span>
            <span class="font-medium text-gray-900 ml-1">{{ $contentSites->pluck('name')->join(', ') ?: '—' }}</span>
        </div>
        @else
        <div class="flex items-center">
            <span class="text-gray-500">Site:</span>
            <span class="font-medium text-gray-900 ml-1">{{ $changeRequest->site->name ?? '—' }}</span>
            @if($changeRequest->site)
                <a href="https://{{ $changeRequest->site?->domain }}" target="_blank" rel="noopener" title="View site" class="ml-1.5 text-gray-400 hover:text-primary transition-colors">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c-1.657 0-3-4.03-3-9s1.343-9 3-9"/></svg>
                </a>
                <a href="https://{{ $changeRequest->site?->domain }}/wp-admin" target="_blank" rel="noopener" title="wp-admin" class="ml-1 text-gray-400 hover:text-primary transition-colors">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.066 2.573c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.573 1.066c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.066-2.573c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                </a>
            @endif
        </div>
        @unless($changeRequest->isIssue())
        <div>
            <span class="text-gray-500">Type:</span>
            <span class="font-medium text-gray-900 ml-1">{{ $changeRequest->cptType->name ?? $changeRequest->cpt_slug }}</span>
        </div>
        @endunless
        @endif
        <div>
            <span class="text-gray-500">Submitted:</span>
            <span class="font-medium text-gray-900 ml-1">{{ $changeRequest->created_at->format('d M Y H:i') }}</span>
            <span class="text-gray-400 ml-1">({{ $changeRequest->created_at->diffForHumans() }})</span>
        </div>
        @if($changeRequest->deadline_date)
        <div>
            @php $overdue = $changeRequest->deadline_date->isPast(); @endphp
            <span class="text-gray-500">{{ $changeRequest->isContentRequest() ? 'Needed by:' : 'Deadline:' }}</span>
            <span class="font-medium ml-1 {{ $overdue ? 'text-red-600' : 'text-gray-900' }}">{{ $changeRequest->deadline_date->format('d M Y') }}</span>
            <span class="{{ $overdue ? 'text-red-400' : 'text-gray-400' }} ml-1">({{ $changeRequest->deadline_date->diffForHumans() }})</span>
        </div>
        @endif
    </div>
    @if($changeRequest->deadline_reason)
    <div class="mt-1 text-sm">
        <span class="text-gray-500">Deadline reason:</span>
        <span class="text-gray-700 ml-1">{{ $changeRequest->deadline_reason }}</span>
    </div>
    @endif

    @if($changeRequest->isContentRequest())
        {{-- Content has no SLA: it is slow by design, so what matters is how long
             it has sat where it is, against when it is needed. --}}
        @if($changeRequest->isActive())
        @php $stageDays = $changeRequest->daysInCurrentStage(); @endphp
        <div class="mt-2 text-sm flex flex-wrap items-center gap-x-2" data-stage-line>
            <span class="text-gray-500">Stage:</span>
            <span class="font-medium text-gray-900">
                {{ $stageDays === 0 ? 'In this stage since today' : 'In this stage for '.$stageDays.' '.str('day')->plural($stageDays) }}
            </span>
            @if($changeRequest->status === 'scheduled' && $changeRequest->scheduled_date)
                <span class="text-gray-400">&middot;</span>
                <span class="text-gray-700">Scheduled for {{ $changeRequest->scheduled_date->format('D j M') }}</span>
            @endif
        </div>
        @endif
    @elseif($sla = $changeRequest->slaSummary())
    @php
        $slaColors = [
            'on_track' => 'text-emerald-600',
            'at_risk' => 'text-amber-600',
            'overdue' => 'text-red-600',
            'paused' => 'text-gray-600',
        ];
    @endphp
    <div class="mt-2 text-sm flex flex-wrap items-center gap-x-2" data-sla-line>
        <span class="text-gray-500">SLA:</span>
        <span class="font-medium {{ $slaColors[$sla['state']] }}">{{ $sla['text'] }}</span>
        @if($sla['detail'])
            <span class="text-gray-500">({{ $sla['detail'] }})</span>
        @endif
    </div>
    @endif

    {{-- A content request has no page yet (page_url is a placeholder), and its
         title is the page heading, so there is nothing to repeat here. A bug or
         idea says where it is in its own panel. --}}
    @unless($changeRequest->isContentRequest() || $changeRequest->isIssue())
    <div class="mt-2 text-sm flex items-center">
        <span class="text-gray-500">Page:</span>
        @if($changeRequest->is_new_page)
            <span class="text-orange-600 font-medium ml-1">New page:</span>
            <span class="text-gray-900 ml-1">{{ $changeRequest->page_title }}</span>
        @else
            <a href="{{ \App\Support\SafeUrl::for($changeRequest->page_url) ?? '#' }}" target="_blank" rel="noopener" class="text-primary underline decoration-primary/30 underline-offset-2 hover:decoration-current ml-1 inline-flex items-center">
                {{ $changeRequest->page_title ?: $changeRequest->page_url }}
                <svg class="w-3 h-3 ml-1 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
            </a>
        @endif
    </div>
    @endunless

    <div class="mt-3 pt-3 border-t border-gray-100 flex flex-wrap items-center gap-x-6 gap-y-1 text-sm">
        @if($changeRequest->requester_email)
        <span class="font-medium text-gray-900">{{ $changeRequest->requester_name }}</span>
        <a href="mailto:{{ $changeRequest->requester_email }}" class="text-primary underline decoration-primary/30 underline-offset-2 hover:decoration-current">{{ $changeRequest->requester_email }}</a>
        @else
        {{-- Content the team started itself: nobody asked for it, so there is nobody to write back to. --}}
        <span class="text-gray-500">No requester &mdash; started by the content team</span>
        @endif
        @if($changeRequest->requester_phone)
            <span class="text-gray-600">{{ $changeRequest->requester_phone }}</span>
        @endif
        @if($changeRequest->requester_role)
            <span class="text-gray-400">{{ $changeRequest->requester_role }}</span>
        @endif
    </div>

</div>
