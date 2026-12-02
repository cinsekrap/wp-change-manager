{{-- Where a content request has got to, and the one thing that moves it on.
     Without it a request looks the same from Suggested to Live, and nothing
     prompts the public title, the clinician, the addresses or marking it Live. --}}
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

    // Paused requests sit where they were paused; a scheduled one is approved
    // and waiting for its date.
    $paused = in_array($changeRequest->status, ['on_hold', 'awaiting_user'], true);
    $stage = $paused ? ($changeRequest->previous_status ?: 'in_progress') : $changeRequest->status;
    $stage = $stage === 'scheduled' ? 'approved' : $stage;
    $current = array_search($stage, array_keys($stages), true);

    $approvers = $changeRequest->approvers;
    $names = fn ($list) => e($list->map(fn ($a) => $a->displayName())->join(', ', ' and '));
    $askedForChanges = $approvers->where('status', 'rejected');
    // Waiting on someone only once they have been emailed and can answer;
    // chosen but not yet emailed is a job for the designer, not a wait.
    $out = $approvers->filter(fn ($a) => $a->isOutForDecision());
    $unasked = $approvers->filter(fn ($a) => $a->awaitingEmail());
    $hasCopy = filled($changeRequest->draft_content);
    $unrecorded = $changeRequest->allSites()
        ->filter(fn ($site) => blank($changeRequest->publishedFor($site->id)['published_url'] ?? null));

    $emailThem = fn ($list) => 'Email the copy to '.$names($list).' with <strong class="font-semibold">Email the copy for approval</strong> in the sidebar.';
    $revise = fn () => 'Revise the <a href="#draft" class="underline font-medium">copy</a> using '.$names($askedForChanges).'’s notes, then use <strong class="font-semibold">Email the copy for approval</strong> to send it again.';
    $publish = $unrecorded->isEmpty() && $changeRequest->allSites()->isNotEmpty()
        ? 'Every address is recorded. Mark it Live.'
        : 'Publish, record <a href="#where-it-went-live" class="underline font-medium">where it went live</a>, then mark it Live.';

    // A super admin let it through without a clinician. Say so, by name,
    // rather than still asking for one.
    $overridden = $changeRequest->approval_overridden
        ? 'Approved without a clinician by '.e($changeRequest->approvalOverriddenByUser->name ?? 'a super admin')
            .($changeRequest->approval_overridden_at ? ' on '.$changeRequest->approval_overridden_at->format('j M Y') : '').'.'
        : null;

    $next = match ($stage) {
        'suggested' => $changeRequest->public_title
            ? 'Size it up: check the brief, settle what job it does and where it lives, then move it to Sized Up.'
            : 'Add a <a href="#publicTitle" class="underline font-medium">public title</a> so it shows on the suggestions list, then size it up.',
        'scoped' => $changeRequest->content_type
            ? 'Start writing the copy, and move it to Being Written.'
            : 'Choose what job it does in the <a href="#brief" class="underline font-medium">brief</a>, so the copy gets the right fields, then start writing.',
        'in_progress', 'awaiting_approval' => match (true) {
            $askedForChanges->isNotEmpty() => $revise(),
            $overridden !== null => $overridden.' Move it to Approved, then publish, record where it went live and mark it Live.',
            ! $hasCopy => $approvers->isEmpty()
                ? 'Write the <a href="#draft" class="underline font-medium">copy</a>, then choose a clinical approver and send it.'
                : 'Write the <a href="#draft" class="underline font-medium">copy</a>, then email it to '.$names($approvers).' with <strong class="font-semibold">Email the copy for approval</strong>.',
            $changeRequest->isCopySignedOff() => e($changeRequest->clinicalDecider()?->displayName() ?? 'A clinician').' has signed off this copy. Move it to Approved.',
            $approvers->isEmpty() => 'Choose a clinical approver in the sidebar and send the copy.',
            $out->isNotEmpty() => 'Waiting on '.$names($out).'.'.($unasked->isNotEmpty() ? ' '.$emailThem($unasked) : ' Nothing to do until they reply.'),
            $unasked->isNotEmpty() => $emailThem($unasked),
            default => 'Nobody has this version to approve. Check the approvers in the sidebar.',
        },
        'approved' => ($overridden !== null ? $overridden.' ' : '').$publish,
        'done' => 'Nothing more to do — it is live.',
        default => null,
    };
@endphp

@if($current !== false)
<nav aria-label="Content stage" class="card card-body mb-6 py-4">
    <ol class="flex flex-wrap items-center gap-x-1 gap-y-2 text-xs">
        @foreach($stages as $key => $label)
            @php $i = $loop->index; @endphp
            <li class="flex items-center gap-1" @if($i === $current) aria-current="step" @endif>
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full whitespace-nowrap
                    {{ $i < $current ? 'text-gray-600' : '' }}
                    {{ $i === $current ? 'bg-primary text-white font-semibold' : '' }}
                    {{ $i > $current ? 'text-gray-400' : '' }}">
                    @if($i < $current)
                        <svg class="w-3.5 h-3.5 text-primary" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                        <span class="sr-only">Done:</span>
                    @endif
                    {{ $label }}
                </span>
                @unless($loop->last)
                    <span class="text-gray-300" aria-hidden="true">&rsaquo;</span>
                @endunless
            </li>
        @endforeach
    </ol>

    @if($paused)
        <p class="mt-3 text-sm text-amber-700">
            {{ $changeRequest->status === 'on_hold' ? 'On hold' : 'Waiting on the requester' }} — it picks up from {{ $stages[$stage] }}.
        </p>
    @elseif($next)
        <p class="mt-3 text-sm text-gray-700"><span class="font-semibold">Next:</span> {!! $next !!}</p>
    @endif
</nav>
@endif
@endif
