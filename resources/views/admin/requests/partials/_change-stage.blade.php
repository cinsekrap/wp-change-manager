{{-- The same bar for a change request: asked, approved where the site needs
     it, scheduled, done. Closed without being done, it has no bar. --}}
@if($changeRequest->request_type === 'change')
@php
    $paused = in_array($changeRequest->status, ['on_hold', 'awaiting_user'], true);
    $at = $paused ? ($changeRequest->previous_status ?: 'requested') : $changeRequest->status;
    $position = [
        'requested' => 0, 'requires_referral' => 1, 'referred' => 1,
        'approved' => 2, 'scheduled' => 3, 'done' => 4,
    ][$at] ?? null;
    $steps = ['Requested', 'Approval', 'Approved', 'Scheduled', 'Done'];
@endphp
@if($position !== null)
<nav aria-label="Request stage">
    <ol class="journey">
        @foreach($steps as $i => $label)
            <li class="journey-step {{ $i < $position || ($i === $position && $i === 4) ? 'journey-done' : '' }} {{ $i === $position && $i !== 4 ? 'journey-now' : '' }}"
                @if($i === $position) aria-current="step" @endif>
                @if($i < $position)<span class="sr-only">Done:</span>@endif
                {{ $label }}
            </li>
        @endforeach
    </ol>
    @if($paused)
        <p class="mt-2 text-sm text-wait">
            {{ $changeRequest->status === 'on_hold' ? 'On hold' : 'Waiting on the requester' }} — it picks up from {{ \App\Models\ChangeRequest::statusLabel($at, 'change') }}.
        </p>
    @endif
</nav>
@endif
@endif
