{{-- Why they need access. Who it's for is in People, where and when in Details. --}}
<div class="card card-body">
    <h2 class="card-title mb-3">The access</h2>
    @if($changeRequest->items->first()?->description)
        <p class="group-label mb-1">Reason</p>
        <p class="text-[15px] leading-relaxed whitespace-pre-wrap">{{ $changeRequest->items->first()->description }}</p>
    @else
        <p class="text-sm text-ink-3">No reason given.</p>
    @endif
</div>
