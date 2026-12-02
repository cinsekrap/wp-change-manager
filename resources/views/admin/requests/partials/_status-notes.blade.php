{{-- The state a status change left behind, while it still applies: why it was
     closed, why it's held, what we asked. --}}
@php $cr = $changeRequest; @endphp
@if($cr->status === 'duplicate' && $cr->duplicateOf)
<p class="mb-5 rounded-[14px] bg-sunk px-4 py-3 text-sm text-ink-2">
    Duplicate of <a href="{{ route('admin.requests.show', $cr->duplicateOf) }}" class="link">{{ $cr->duplicateOf->reference }}</a>
    — {{ $cr->duplicateOf->subjectDescription() }}
</p>
@endif

@if($cr->rejection_reason && in_array($cr->status, \App\Models\ChangeRequest::REASONED_CLOSING_STATUSES))
<div class="mb-5 rounded-[14px] bg-sunk px-4 py-3">
    <p class="text-xs font-semibold text-ink-3">Reason</p>
    <p class="mt-0.5 text-sm text-ink">{{ $cr->rejection_reason }}</p>
</div>
@endif

@if($cr->hold_reason && $cr->status === 'on_hold')
<div class="mb-5 rounded-[14px] bg-wait-soft px-4 py-3">
    <p class="text-xs font-semibold text-wait">On hold{{ $cr->previous_status ? ' (was '.\App\Models\ChangeRequest::statusLabel($cr->previous_status, $cr->request_type).')' : '' }}</p>
    <p class="mt-0.5 text-sm text-ink">{{ $cr->hold_reason }}</p>
</div>
@endif

{{-- What we asked, while we are waiting on the answer. --}}
@if($cr->status === 'awaiting_user')
<div class="mb-5 rounded-[14px] bg-wait-soft px-4 py-3">
    <p class="text-xs font-semibold text-wait">Waiting on the requester{{ $cr->clarification_requested_at ? ' since '.$cr->clarification_requested_at->format('j M') : '' }}</p>
    @if($cr->clarification_message)
    <p class="mt-0.5 text-sm text-ink">{{ $cr->clarification_message }}</p>
    @endif
</div>
@endif
