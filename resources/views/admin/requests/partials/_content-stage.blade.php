{{-- Where a content request has got to, as one bar. Without it a request looks
     the same from Suggested to Live. --}}
@if($changeRequest->isContentRequest())
@php
    $stages = [
        'suggested' => 'Suggested',
        'scoped' => 'Sized Up',
        'in_progress' => 'Being Written',
        'awaiting_approval' => 'Awaiting Clinical Approval',
        'approved' => 'Approved',
        'done' => 'Live',
    ];
    // A blog post goes from being written to live, unless someone chose to ask a clinician.
    if ($changeRequest->skipsClinicalSignOff() && ! in_array($changeRequest->status, ['awaiting_approval', 'approved', 'scheduled'], true)) {
        unset($stages['awaiting_approval'], $stages['approved']);
    }

    // Paused requests sit where they were paused; a scheduled one is approved
    // and waiting for its date.
    $paused = in_array($changeRequest->status, ['on_hold', 'awaiting_user'], true);
    $stage = $paused ? ($changeRequest->previous_status ?: 'in_progress') : $changeRequest->status;
    $stage = $stage === 'scheduled' ? 'approved' : $stage;
    $current = array_search($stage, array_keys($stages), true);
@endphp

@if($current !== false)
<nav aria-label="Content stage">
    <ol class="journey">
        @foreach($stages as $key => $label)
            @php $i = $loop->index; @endphp
            <li class="journey-step {{ $i < $current || ($i === $current && $key === 'done') ? 'journey-done' : '' }} {{ $i === $current && $key !== 'done' ? 'journey-now' : '' }}"
                @if($i === $current) aria-current="step" @endif>
                @if($i < $current)<span class="sr-only">Done:</span>@endif
                {{ $label }}
            </li>
        @endforeach
    </ol>

    @if($paused)
        <p class="mt-2 text-sm text-wait">
            {{ $changeRequest->status === 'on_hold' ? 'On hold' : 'Waiting on the requester' }} — it picks up from {{ $stages[$stage] }}.
        </p>
    @endif
</nav>
@endif
@endif
