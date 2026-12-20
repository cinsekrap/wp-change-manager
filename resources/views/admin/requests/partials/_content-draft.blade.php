{{-- Content lane: the draft copy, and where it went live. --}}
@if($changeRequest->isContentRequest())
@php
    $approvers = $changeRequest->approvers;
    $names = fn ($list) => $list->map(fn ($a) => $a->displayName())->join(', ', ' and ');
    $on = fn ($approver) => $approver->responded_at ? $approver->responded_at->format('j M Y') : null;
    $terminal = in_array($changeRequest->status, \App\Models\ChangeRequest::TERMINAL_STATUSES);
    $live = $changeRequest->status === 'done';
    // Editing approved copy takes it back to Being Written from any of these.
    $postApproval = in_array($changeRequest->status, \App\Models\ChangeRequest::POST_REFERRED_STATUSES, true);
    $backToWriting = $live
        ? 'This content is live. Changing the copy takes it back to Being Written, and it needs clinical sign-off again before you mark it Live.'
        : 'Changing the copy takes it back to Being Written, and it needs clinical sign-off again.';

    // Locked once a clinician has signed off this exact text — one is enough,
    // the first to answer decides. A "no" leaves it unlocked to revise.
    $signedOff = $changeRequest->isCopySignedOff();
    $locked = $signedOff && !request()->boolean('unlock_draft');
    $currentHash = $changeRequest->draftContentHash();
    $approvedThis = $approvers
        ->filter(fn ($a) => $a->status === 'approved' && $currentHash !== null && $a->approved_content_hash === $currentHash);
    $askedForChanges = $approvers->where('status', 'rejected');
    $pending = $approvers->where('status', 'pending');

    // Out with clinicians: someone has been emailed this copy, still holds a
    // working link, and approves whatever it says when they click. Someone
    // chosen but not yet emailed has seen nothing.
    $out = $approvers->filter(fn ($a) => $a->isOutForDecision());
    $notSent = $pending->reject(fn ($a) => $a->isOutForDecision());
    $outForSignOff = !$terminal && !$signedOff && !$changeRequest->approval_overridden && $out->isNotEmpty();

    // Last round's notes, until the revised copy is emailed.
    $lastRound = $signedOff || $terminal ? collect() : $changeRequest->lastRoundFeedback();

    $brief = $changeRequest->content_brief ?? [];
    $audiences = config('content-audiences');
    $audience = collect($brief['audience'] ?? [])->map(fn ($a) => $audiences[$a] ?? $a)->join(', ');
@endphp

{{-- A blog post: the post as it was sent, open beside the draft, since the
     draft is written from it. --}}
@if($changeRequest->isBlogPost())
<details class="card mb-6 group" data-post-as-sent open>
    <summary class="card-body py-3.5 flex items-center gap-3 cursor-pointer list-none [&::-webkit-details-marker]:hidden">
        <svg class="w-4 h-4 text-gray-500 shrink-0 transition-transform group-open:rotate-90" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
        <span class="text-sm font-semibold text-gray-900 shrink-0">The post as sent</span>
        <span class="text-sm text-gray-500 truncate min-w-0 group-open:hidden">{{ $changeRequest->page_title }}</span>
    </summary>
    <div class="px-5 pb-5 space-y-3">
        <p class="text-sm font-semibold text-gray-900">{{ $changeRequest->page_title }}</p>
        @if(filled($brief['existing_wording'] ?? null))
            <div class="text-sm text-gray-700 whitespace-pre-wrap">{{ $brief['existing_wording'] }}</div>
        @else
            <p class="text-sm text-gray-500">Sent as a document: see the files on <a href="#brief" class="text-primary underline">The post</a> tab.</p>
        @endif
    </div>
</details>
{{-- What the copy is for, kept in sight while it is written. The full brief is
     on its own tab. --}}
@elseif(filled($brief['achieve'] ?? null) || filled($audience) || filled($brief['know_or_do'] ?? null))
<details class="card mb-6 group" data-brief-summary>
    <summary class="card-body py-3.5 flex items-center gap-3 cursor-pointer list-none [&::-webkit-details-marker]:hidden">
        <svg class="w-4 h-4 text-gray-500 shrink-0 transition-transform group-open:rotate-90" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
        <span class="text-sm font-semibold text-gray-900 shrink-0">The brief</span>
        <span class="text-sm text-gray-500 truncate min-w-0 group-open:hidden">{{ $brief['achieve'] ?? $audience }}</span>
    </summary>
    <dl class="px-5 pb-5 space-y-3">
        @if(filled($brief['achieve'] ?? null))
            <div>
                <dt class="text-xs font-medium text-gray-500 uppercase tracking-wide mb-1">What it should achieve</dt>
                <dd class="text-sm text-gray-700 whitespace-pre-wrap">{{ $brief['achieve'] }}</dd>
            </div>
        @endif
        @if(filled($audience))
            <div>
                <dt class="text-xs font-medium text-gray-500 uppercase tracking-wide mb-1">Who it's for</dt>
                <dd class="text-sm text-gray-700">{{ $audience }}</dd>
            </div>
        @endif
        @if(filled($brief['know_or_do'] ?? null))
            <div>
                <dt class="text-xs font-medium text-gray-500 uppercase tracking-wide mb-1">What they need to know or do</dt>
                <dd class="text-sm text-gray-700 whitespace-pre-wrap">{{ $brief['know_or_do'] }}</dd>
            </div>
        @endif
        <p><a href="#brief" class="text-sm text-primary underline">See the full brief</a></p>
    </dl>
</details>
@endif

<div class="card card-body mb-6">
    <h2 class="card-title mb-4">Draft copy</h2>
    @if($changeRequest->staleApprovals()->isNotEmpty())
        <div class="mb-4 p-4 bg-you-soft rounded-xl">
            <p class="text-sm text-you mb-2">This copy has changed since it was approved, so the sign-off no longer applies.</p>
            <p class="text-sm text-you">Nothing is sent automatically — use <strong class="font-semibold">Email the copy for approval</strong> in the sidebar when the copy is ready to go back to the approvers.</p>
        </div>
    @endif

    @if($outForSignOff)
        {{-- Who has this copy in front of them, and who has already put their
             name to it, so an edit is not made blind. --}}
        <div class="mb-4 p-4 bg-wait-soft rounded-xl" data-sign-off-strip>
            <p class="text-sm font-semibold text-wait mb-1">Out for clinical sign-off</p>
            <ul class="text-sm text-wait space-y-0.5">
                @foreach($out as $approver)
                    <li>With {{ $approver->displayName() }} since {{ $approver->requested_at->format('j M Y') }}</li>
                @endforeach
                @foreach($approvedThis as $approver)
                    <li>{{ $approver->displayName() }} approved this version{{ $on($approver) ? ' on '.$on($approver) : '' }}</li>
                @endforeach
                @foreach($notSent as $approver)
                    <li class="text-wait">{{ $approver->displayName() }}: not sent yet</li>
                @endforeach
            </ul>
            <p class="mt-2 text-sm text-wait">Their link always shows the copy as it stands, so if you save a change here they see the new version when they open it.</p>
        </div>
    @endif

    @if(!$signedOff && $askedForChanges->isNotEmpty() && !$terminal)
        <div class="mb-4 p-4 bg-you-soft rounded-xl">
            <p class="text-sm font-semibold text-you mb-1">Changes asked for</p>
            <p class="text-sm text-you mb-3">
                {{ $names($askedForChanges) }} asked for changes to this version.
                @if($approvedThis->isNotEmpty())
                    {{ $names($approvedThis) }} {{ $approvedThis->count() === 1 ? 'has' : 'have' }} approved it, and saving a change withdraws that approval.
                @endif
            </p>
            {{-- Their words, where the revision is made, rather than in a
                 collapsed panel or the history. --}}
            <ul class="space-y-2 mb-3">
                @foreach($askedForChanges as $approver)
                    <li class="p-3 bg-white border border-line rounded-xl">
                        <p class="text-xs font-semibold text-you">
                            {{ $approver->displayName() }}@if($on($approver)) <span class="font-normal text-you">&middot; {{ $on($approver) }}</span>@endif
                        </p>
                        @if(filled($approver->notes))
                            <blockquote class="mt-1 text-sm text-gray-700 whitespace-pre-wrap">{{ $approver->notes }}</blockquote>
                        @else
                            <p class="mt-1 text-sm text-gray-500">No notes given.</p>
                        @endif
                    </li>
                @endforeach
            </ul>
            <p class="text-sm text-you">Save your revision, then use <strong class="font-semibold">Email the copy for approval</strong> in the sidebar — the new version goes to every approver, and the first to answer decides.</p>
        </div>
    @elseif($lastRound->isNotEmpty())
        {{-- Saving the revision resets their answers for the next round. What
             they asked for stays here until the new copy goes to them. --}}
        <div class="mb-4 p-4 bg-you-soft rounded-xl" data-last-round>
            <p class="text-sm font-semibold text-you mb-3">Feedback from the last round</p>
            <ul class="space-y-2 mb-3">
                @foreach($lastRound as $said)
                    <li class="p-3 bg-white border border-line rounded-xl">
                        <p class="text-xs font-semibold text-you">
                            {{ $said['approver']->displayName() }}@if($said['date']) <span class="font-normal text-you">&middot; {{ $said['date']->format('j M Y') }}</span>@endif
                        </p>
                        <blockquote class="mt-1 text-sm text-gray-700 whitespace-pre-wrap">{{ $said['approver']->notes }}</blockquote>
                    </li>
                @endforeach
            </ul>
            <p class="text-sm text-you">When the revision is ready, use <strong class="font-semibold">Email the copy for approval</strong> in the sidebar.</p>
        </div>
    @endif

    @php
        // "Dr Helen Johal (3 Nov 2026) and Dr Cara Byrne (4 Nov 2026)"
        $signatories = $approvedThis
            ->map(fn ($a) => $a->displayName().($on($a) ? ' ('.$on($a).')' : ''))
            ->join(', ', ' and ');
    @endphp

    @if($locked)
        {{-- A sign-off is a clinician putting their name to this exact text. --}}
        <div class="mb-4 p-4 bg-done-soft rounded-xl">
            <p class="text-sm font-semibold text-done mb-1">Approved and locked</p>
            <p class="text-sm text-done">
                Clinically approved by {{ $signatories }}.
                Editing this copy withdraws {{ $approvedThis->count() === 1 ? 'that approval' : 'those approvals' }} and returns it to you to send for approval.
            </p>
            @if($postApproval)
                <p class="mt-2 text-sm font-medium text-done" data-back-to-writing>{{ $backToWriting }}</p>
            @endif
        </div>

        <div class="w-full px-3 py-2 border border-line rounded-xl text-sm bg-gray-100 text-gray-700 whitespace-pre-wrap">{{ $changeRequest->draft_content }}</div>
        @php $wholeAge = \App\Support\ReadingAge::grade($changeRequest->draft_content); @endphp
        @if($wholeAge !== null)
            <p class="mt-1 text-xs text-right {{ $wholeAge <= 11 ? 'text-done' : ($wholeAge <= 13 ? 'text-you' : 'text-urgent') }} font-medium">Reading age: {{ $wholeAge }}</p>
        @endif

        <a href="{{ route('admin.requests.show', $changeRequest) }}?unlock_draft=1#draft"
           class="btn btn-secondary mt-3">
            Unlock for editing
        </a>
    @else
        @if($signedOff)
            <div class="mb-4 p-4 bg-you-soft rounded-xl">
                <p class="text-sm font-semibold text-you mb-1">Unlocked — saving withdraws the approval</p>
                @if($postApproval)
                    <p class="text-sm font-medium text-you mb-1" data-back-to-writing>{{ $backToWriting }}</p>
                @endif
                <p class="text-sm text-you">Saving a change here withdraws the sign-off from {{ $signatories }} and returns it to you to send for approval. Leave without saving and nothing changes.</p>
            </div>
        @endif

        @php
            // Anyone with a live link sees whatever the copy says when they open
            // it, so an edit reaches them without asking again.
            $theyWillSee = $outForSignOff ? $names($out).' will see the new version when they open their link.' : null;
            $confirm = match (true) {
                $changeRequest->hasBoundApproval() && $postApproval => $backToWriting.' Continue?',
                $changeRequest->hasBoundApproval() => trim('This withdraws the clinical approval already given to this copy. '.$theyWillSee).' Continue?',
                $outForSignOff => $theyWillSee.' Save anyway?',
                default => null,
            };
        @endphp
        <form method="POST" action="{{ route('admin.requests.draft', $changeRequest) }}" id="draft"
            @if($confirm) data-confirm="{{ $confirm }}" @endif>
            @csrf @method('PATCH')
            @if($changeRequest->hasBoundApproval())
                <input type="hidden" name="void_approval" value="1">
            @endif
            @if($changeRequest->hasStructuredDraft())
                {{-- Written into the fields of the page type this becomes. --}}
                @include('admin.requests.partials._draft-fields')
            @else
                <textarea name="draft_content" id="draftContent" rows="10" data-autogrow
                    class="field-input">{{ old('draft_content', $changeRequest->draft_content) }}</textarea>
                @error('draft_content') <p class="field-error">{{ $message }}</p> @enderror
                @include('partials.reading-age', ['field' => 'draftContent'])
            @endif
            <button type="submit" class="btn btn-primary mt-3">Save draft</button>
        </form>
    @endif
</div>

@php
    // Addresses only mean something once the copy is approved and being
    // published. Before then this is the plan: which sites it is going on.
    $stage = in_array($changeRequest->status, ['on_hold', 'awaiting_user'], true)
        ? $changeRequest->previous_status
        : $changeRequest->status;
    $sites = $changeRequest->allSites();
    $anyRecorded = $sites->contains(fn ($site) => filled($changeRequest->publishedFor($site->id)['published_url'] ?? null));
    $publishing = in_array($stage, ['approved', 'scheduled', 'done'], true) || $anyRecorded;

    $hasRequester = filled($changeRequest->requester_email);
    $hasWatchers = $changeRequest->watchers()->confirmed()->exists();
    $whoIsTold = match (true) {
        $hasRequester && $hasWatchers => 'The suggester and the people following it get these by email when it goes Live.',
        $hasRequester => 'The suggester gets these by email when it goes Live.',
        $hasWatchers => 'The people following it get these by email when it goes Live.',
        default => null,
    };
@endphp

<div class="card card-body mb-6" id="where-it-went-live">
    <h2 class="card-title mb-1">{{ $publishing ? 'Where it went live' : 'Where it will go' }}</h2>
    <p class="text-sm text-gray-500 mb-4">
        @if($publishing)
            One address per site, recorded as you publish. {{ $whoIsTold }} The public list shows only the site names.
        @else
            The sites this is planned for. You record the addresses here once it is approved.
        @endif
    </p>

    <form method="POST" action="{{ route('admin.requests.published', $changeRequest) }}">
        @csrf @method('PATCH')
        {{-- Enter in an address field presses the first submit button in the
             form. Without this one that is a site's Remove button. --}}
        <button type="submit" class="sr-only" tabindex="-1" aria-hidden="true">Save</button>

        @if($sites->isEmpty())
            <p class="text-sm text-gray-500">No site chosen yet. Set the main home in the <a href="#brief" class="text-primary underline">brief</a>, or add a site below.</p>
        @elseif($publishing)
            <div class="space-y-4">
                @foreach($sites as $site)
                    @php $pivot = $changeRequest->publishedFor($site->id); @endphp
                    <div class="p-4 border border-line rounded-xl">
                        <p class="text-sm font-semibold text-gray-700 mb-2">
                            {{ $site->name }}
                            @if($site->id === $changeRequest->site_id)
                                <span class="ml-2 text-xs font-normal text-gray-500">main home</span>
                            @endif
                        </p>
                        {{-- Drafted by the WordPress plugin: the address fills itself in when it's published. --}}
                        @if($wpDraft = $changeRequest->wordpressDrafts->firstWhere('site_id', $site->id))
                            <p class="text-xs text-gray-500 mb-2">
                                @if($wpDraft->status === 'published')
                                    Published in WordPress{{ $wpDraft->published_at ? ' on '.$wpDraft->published_at->format('j M, H:i') : '' }}.
                                @else
                                    Drafted in WordPress{{ $wpDraft->by_name ? ' by '.$wpDraft->by_name : '' }} on {{ $wpDraft->created_at->format('j M, H:i') }}. Waiting for an editor to publish it there.
                                @endif
                            </p>
                        @endif
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <input type="url" name="published[{{ $site->id }}][url]" placeholder="https://..."
                                value="{{ $pivot['published_url'] ?? '' }}"
                                aria-label="Address on {{ $site->name }}"
                                class="field-input">
                            <input type="text" name="published[{{ $site->id }}][title]" placeholder="Page title"
                                value="{{ $pivot['published_title'] ?? '' }}"
                                aria-label="Page title on {{ $site->name }}"
                                class="field-input">
                        </div>
                        @if($site->id !== $changeRequest->site_id)
                            <button type="submit" name="remove_site_id" value="{{ $site->id }}"
                                class="mt-2 text-xs text-gray-500 underline hover:text-primary">Remove this site</button>
                        @endif
                    </div>
                @endforeach
            </div>
        @else
            <ul class="space-y-2">
                @foreach($sites as $site)
                    <li class="flex items-center justify-between gap-3 p-3 border border-line rounded-xl">
                        <span class="text-sm font-semibold text-gray-700">
                            {{ $site->name }}
                            @if($site->id === $changeRequest->site_id)
                                <span class="ml-2 text-xs font-normal text-gray-500">main home</span>
                            @endif
                        </span>
                        @if($site->id !== $changeRequest->site_id)
                            <button type="submit" name="remove_site_id" value="{{ $site->id }}"
                                class="text-xs text-gray-500 underline hover:text-primary">Remove</button>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif

        @php $unlisted = \App\Models\Site::where('is_active', true)->whereNotIn('id', $sites->pluck('id'))->orderBy('name')->get(); @endphp
        @if($unlisted->isNotEmpty())
            <div class="mt-4 p-4 bg-gray-100 rounded-xl">
                <label for="addSite" class="field-label">{{ $publishing ? 'Also went live somewhere else?' : 'Going on another site too?' }}</label>
                <p class="field-help">Add any site this {{ $publishing ? 'actually landed on' : 'should also go on' }}.</p>
                <div class="flex flex-wrap gap-2">
                    <select name="add_site_id" id="addSite" class="field-input">
                        <option value="">Choose a site...</option>
                        @foreach($unlisted as $site)
                            <option value="{{ $site->id }}">{{ $site->name }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="btn btn-secondary">Add site</button>
                </div>
            </div>
        @endif

        @if($publishing && $sites->isNotEmpty())
            <button type="submit" class="btn btn-primary mt-4">Save addresses</button>
        @endif
    </form>
</div>
{{-- The draft's boxes grow to fit what is in them, so nothing is read
     through a letterbox. Their rows are the least they show. A box on a tab
     that is not showing has no height to measure, so it is sized when its tab
     opens. --}}
<script>
(function () {
    function grow(t) {
        if (!t.offsetParent) return;
        t.style.height = 'auto';
        t.style.overflowY = 'hidden';
        t.style.height = (t.scrollHeight + 2) + 'px';
    }
    function growAll() { document.querySelectorAll('textarea[data-autogrow]').forEach(grow); }
    growAll();
    window.addEventListener('load', growAll);
    document.addEventListener('input', function (e) {
        if (e.target.matches && e.target.matches('textarea[data-autogrow]')) grow(e.target);
    });
    document.addEventListener('click', function (e) {
        if (e.target.closest && e.target.closest('[role="tab"], [data-repeat-add]')) setTimeout(growAll, 0);
    });
    window.addEventListener('hashchange', function () { setTimeout(growAll, 0); });
})();
</script>
@endif
