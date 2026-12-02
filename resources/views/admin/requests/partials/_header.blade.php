{{-- What this is and where it has got to, answered before any scrolling. The
     facts about it (who asked, when, by when) are in the summary card below,
     not repeated here. --}}
<div class="mb-6">
    <a href="{{ route('admin.requests.index') }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; Back to requests</a>

    <div class="flex flex-wrap items-start justify-between gap-3 mt-1">
        <div>
            <p class="text-xs text-gray-500 tracking-wide">
                {{ $changeRequest->reference }}
                &middot; {{ \App\Models\ChangeRequest::typeLabel($changeRequest->request_type) }}
            </p>
            <h1 class="page-title mt-0.5">{{ $changeRequest->subjectDescription() }}</h1>
        </div>
        @php
            // When it's due sits beside where it has got to. A stopped clock says
            // why it stopped rather than counting down to a date that will move.
            $sla = $changeRequest->slaSummary();
            $slaChipColors = [
                'on_track' => 'bg-emerald-50 text-emerald-700 ring-emerald-200',
                'at_risk' => 'bg-amber-50 text-amber-800 ring-amber-200',
                'overdue' => 'bg-red-50 text-red-700 ring-red-200',
                'paused' => 'bg-gray-50 text-gray-600 ring-gray-200',
            ];
        @endphp
        <div class="flex flex-wrap items-center gap-2">
            @include('admin.partials.priority-badge', ['priority' => $changeRequest->priority ?? 'normal'])
            {{-- Content shows its stage below instead. --}}
            @unless($changeRequest->isContentRequest())
                @include('partials.status-badge', ['status' => $changeRequest->status, 'requestType' => $changeRequest->request_type])
            @endunless
            @if($sla)
                <span data-sla-chip
                    class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium whitespace-nowrap ring-1 ring-inset {{ $slaChipColors[$sla['state']] }}"
                    @if($sla['detail']) title="{{ ucfirst($sla['detail']) }}" @endif>
                    {{ $sla['text'] }}
                </span>
            @endif
        </div>
    </div>

    @include('admin.requests.partials._content-stage')
</div>
