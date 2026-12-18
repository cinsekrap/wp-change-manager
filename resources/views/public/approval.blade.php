@extends('layouts.public')
@php
    $isContent = $changeRequest->isContentRequest();
    $requestSubject = $changeRequest->isAccessRequest()
        ? 'Access: '.($changeRequest->cptType->name ?? $changeRequest->cpt_slug)
        : $changeRequest->subjectDescription();
@endphp
@section('title', $isContent ? 'Clinical sign-off' : 'Approval request')
@section('minimal-header', true)

@section('content')
<div class="space-y-6">
    <header>
        <p class="group-label">{{ $isContent ? 'Clinical sign-off' : ($changeRequest->isAccessRequest() ? 'Access request approval' : 'Approval request') }}</p>
        <h1 class="page-title mt-1 text-[30px] leading-tight">{{ $requestSubject }}</h1>
    </header>

    {{-- The copy moved on between this page loading and the approval arriving.
         Approving would have bound the clinician's name to text they never saw. --}}
    @if(!empty($copyChanged))
        <div class="rounded-2xl bg-you-soft px-5 py-4" role="alert">
            <p class="text-sm font-semibold text-you">This copy changed while you were reading — here is the latest version.</p>
            <p class="text-sm text-ink-2 mt-1">Your approval has not been recorded. Please read the copy below again before you respond.</p>
        </div>
    @endif

    <div class="space-y-5">
        {{-- The facts, in one strip. --}}
        <div class="facts">
            <div class="fact">
                <span class="fact-label">Reference</span>
                <span class="fact-value tnum">{{ $changeRequest->reference }}</span>
            </div>
            {{-- Content lists every site it is for just below, so not here as well. --}}
            @unless($isContent)
            <div class="fact">
                <span class="fact-label">Site</span>
                <span class="fact-value">{{ $changeRequest->site?->name ?? 'Not yet decided' }}</span>
            </div>
            @endunless
            @if($changeRequest->isAccessRequest())
            <div class="fact">
                <span class="fact-label">Access to</span>
                <span class="fact-value">{{ $changeRequest->cptType->name ?? $changeRequest->cpt_slug }}</span>
            </div>
            <div class="fact">
                <span class="fact-label">Access for</span>
                <span class="fact-value">{{ $changeRequest->access_recipient_name }}</span>
                <span class="fact-sub">{{ $changeRequest->access_recipient_email }}</span>
            </div>
            @elseif($isContent)
            <div class="fact">
                <span class="fact-label">Content type</span>
                <span class="fact-value">{{ config("content-types.{$changeRequest->content_type}.label", 'New content') }}</span>
            </div>
            @else
            <div class="fact">
                <span class="fact-label">Changes requested</span>
                <span class="fact-value">{{ $changeRequest->items->count() }} item(s)</span>
            </div>
            @endif
            @if($changeRequest->deadline_date)
            <div class="fact">
                <span class="fact-label">Deadline</span>
                <span class="fact-value text-you">{{ $changeRequest->deadline_date->format('j F Y') }}</span>
                @if($changeRequest->deadline_reason)
                    <span class="fact-sub">{{ $changeRequest->deadline_reason }}</span>
                @endif
            </div>
            @endif
        </div>

        @if($changeRequest->isAccessRequest())
        <div class="card card-body space-y-3 text-sm text-ink-2">
            <p>{{ $changeRequest->requester_name }} is asking for {{ $changeRequest->access_recipient_name === $changeRequest->requester_name ? 'access' : $changeRequest->access_recipient_name . ' to be given access' }} to manage <strong class="font-semibold text-ink">{{ $changeRequest->cptType->name ?? $changeRequest->cpt_slug }}</strong> on {{ $changeRequest->site->name }} directly, instead of requesting changes through the marketing team.</p>
            @if($changeRequest->items->first()?->description)
                <div>
                    <p class="group-label">Their reason</p>
                    <p class="mt-1 text-ink whitespace-pre-wrap">{{ $changeRequest->items->first()->description }}</p>
                </div>
            @endif
            <p>If you approve, they'll be asked to complete a short training video and confirm they're competent before access is set up.</p>
        </div>
        @elseif($isContent)
        {{-- Asked as a subject matter expert, not for a site: where it ends up
             isn't what they are checking, and often changes. --}}
        @php $expertise = \App\Models\ClinicalApprover::where('email', $approver->email)->first()?->expertise(); @endphp
        <div class="card card-body space-y-2 text-sm text-ink-2">
            <p>
                You're being asked as a subject matter expert{{ $expertise ? ' in '.$expertise : '' }}.
                Please check whether this copy is clinically safe and accurate. Which website it appears on isn't part of what you're checking.
            </p>
            {{-- Before they read, so they read for the right thing. --}}
            <p>
                <strong class="font-semibold text-ink">We're not asking about style, tone, structure or wording.</strong>
                Our content designer writes for the people reading it and keeps the reading age low. Please only ask for changes where something is clinically wrong, unsafe or missing.
            </p>
        </div>
        @else
        <div class="card card-body text-sm text-ink-2">
            <p>The page these changes are requested for is:</p>
            @if($changeRequest->is_new_page)
                <p class="mt-1 font-semibold text-ink">New page: {{ $changeRequest->page_title }}</p>
            @else
                <a href="{{ \App\Support\SafeUrl::for($changeRequest->page_url) ?? '#' }}" target="_blank" class="inline-flex items-center mt-1 font-semibold text-primary underline decoration-primary/30 underline-offset-2 hover:decoration-current">
                    {{ $changeRequest->page_title ?: $changeRequest->page_url }}
                    <svg class="w-3.5 h-3.5 ml-1.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                </a>
                {{-- A shared need: one approval covers every website that has it. --}}
                @if($changeRequest->isAcrossGroup())
                    <p class="mt-3">This page is shared, so the change will be made on {{ $changeRequest->groupWebsites()->map(fn ($row) => $row['site']?->name)->filter()->join(', ', ' and ') }}.</p>
                @endif
            @endif
        </div>
        @endif

        {{-- Reading-age guidance: shown when any change raises the reading age.

             Deliberately items-only, so a content request never reaches the
             "Yes, approve anyway" step. This fires on an INCREASE — someone made
             existing copy worse — and content has no earlier version to compare
             against. The designer writing it is already stopped by the gate on
             the draft editor, and they are the one who can fix it; the clinician
             is here to judge clinical safety, and gets the score to read. --}}
        @php
            $anyReadingAgeIncrease = $changeRequest->items->contains(fn($i) =>
                $i->action_type === 'change'
                && \App\Support\ReadingAge::increase($i->current_content, $i->description) !== null
            );
        @endphp
        @if($anyReadingAgeIncrease)
            <div class="rounded-2xl bg-you-soft px-5 py-4">
                <p class="flex items-center gap-2 text-sm font-semibold text-you">
                    <svg class="size-5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    Important — some of these changes raise the reading age
                </p>
                <div class="mt-2 space-y-2 text-sm text-ink-2">
                    <p>We often see requests where professionals prefer different wording, but many of these changes make content harder for our audience because they use more complex words or longer sentences.</p>
                    <p>We know it's important that we're taken seriously &mdash; but wording things simply is what helps our users.</p>
                    <p class="font-semibold text-ink">If the meaning hasn't changed, please don't approve the change. Making changes that aren't needed still takes the team's time.</p>
                </div>
            </div>
        @endif

        {{-- The copy being signed off, set as the document it is. The approval
             records a hash of exactly this text, so it has to be what the
             approver actually reads. --}}
        @if($isContent)
        <section class="space-y-3" aria-labelledby="copyTitle">
            @php $copyReadingAge = $changeRequest->draft_content ? \App\Support\ReadingAge::grade($changeRequest->draft_content) : null; @endphp
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 id="copyTitle" class="card-title">The copy you are signing off</h2>
                {{-- The approver is the last person to read this before it publishes;
                     they should see what the writer saw. --}}
                @if($copyReadingAge !== null)
                    <span class="chip chip-dot {{ $copyReadingAge <= 11 ? 'chip-done' : ($copyReadingAge <= 13 ? 'chip-you' : 'chip-urgent') }}">Reading age: {{ $copyReadingAge }}</span>
                @endif
            </div>
            @if($changeRequest->draft_content)
                <article class="doc">
                @if($changeRequest->draft_fields && $changeRequest->hasStructuredDraft())
                    {{-- The same copy the hash covers, shown in the sections it
                         was written into rather than run together. --}}
                    @foreach($changeRequest->contentFields() as $field)
                        @php
                            $name = $field['name'];
                            $value = $changeRequest->draft_fields[$name] ?? null;
                            $entries = is_array($value) && array_is_list($value) ? $value : ($value === null || $value === '' ? [] : [$value]);
                            $entries = collect($entries)->filter(fn ($e) => is_array($e) ? collect($e)->filter()->isNotEmpty() : filled($e));
                        @endphp
                        @if($entries->isNotEmpty())
                            <h3 class="doc-heading">{{ $name }}</h3>
                            @foreach($entries as $entry)
                                @if(is_array($entry))
                                    <div class="mb-4 last:mb-0">
                                        {{-- Configured order, not the order the database hands back. --}}
                                        @foreach(\App\Models\ChangeRequest::orderSubFields($entry, $field['sub_fields'] ?? []) as $key => $val)
                                            <p class="doc-text mb-1"><span class="text-ink-3">{{ $key }}:</span> {{ $val }}</p>
                                        @endforeach
                                    </div>
                                @else
                                    <p class="doc-text whitespace-pre-wrap">{{ $entry }}</p>
                                @endif
                            @endforeach
                        @endif
                    @endforeach
                @else
                    <div class="doc-text mb-0 whitespace-pre-wrap">{{ $changeRequest->draft_content }}</div>
                @endif
                </article>
                @if($copyReadingAge !== null && $copyReadingAge > 13)
                    <p class="rounded-xl bg-you-soft px-4 py-3 text-sm text-you">
                        This copy reads older than most of our audience can manage. The average reading age in the UK is 9&ndash;10.
                    </p>
                @endif
                <p class="text-xs text-ink-3">Your sign-off is recorded against this exact wording. If it changes afterwards, your sign-off is withdrawn and you will be asked again.</p>
            @else
                <p class="rounded-2xl bg-you-soft px-5 py-4 text-sm text-you">
                    No copy has been written yet. Please do not sign off until there is something to check — contact the content designer.
                </p>
            @endif
        </section>
        @endif

        {{-- Items overview --}}
        @unless($changeRequest->isAccessRequest() || $changeRequest->isContentRequest())
        <div class="space-y-3">
            @foreach($changeRequest->items as $item)
                <div class="card card-body">
                    <div class="flex items-center gap-2 mb-2">
                        <span class="chip chip-sm {{ match($item->action_type) { 'add' => 'chip-done', 'change' => 'chip-wait', default => 'chip-urgent' } }}">{{ ucfirst($item->action_type) }}</span>
                        @if($item->content_area)
                            <span class="text-xs text-ink-3">{{ $item->content_area }}</span>
                        @endif
                    </div>

                    @if($item->action_type === 'change' && $item->current_content)
                        @php $raIncrease = \App\Support\ReadingAge::increase($item->current_content, $item->description); @endphp
                        <div class="space-y-2">
                            <div class="rounded-xl bg-sunk p-3">
                                <p class="text-xs font-medium text-ink-3 mb-1">Requested change</p>
                                <p class="text-sm text-ink whitespace-pre-wrap leading-relaxed">{!! \App\Support\WordDiff::toHtml($item->current_content, $item->description) !!}</p>
                            </div>
                            <div class="rounded-xl bg-done-soft p-3">
                                <p class="text-xs font-medium text-done mb-1">Updated content</p>
                                <p class="text-sm text-ink-2 whitespace-pre-wrap">{{ $item->description }}</p>
                            </div>
                            @if($raIncrease)
                                <div class="rounded-lg bg-you-soft p-2 text-xs text-you">
                                    &#9888; This change raises the reading age from {{ $raIncrease['from'] }} to {{ $raIncrease['to'] }} (the average reading age in the UK is 9&ndash;10). Check the meaning has actually changed, not just the wording.
                                </div>
                            @endif
                        </div>
                    @elseif($item->action_type === 'delete')
                        <div class="rounded-xl bg-urgent-soft p-3">
                            <p class="text-xs font-medium text-urgent mb-1">Content to remove</p>
                            <p class="text-sm text-ink-2 whitespace-pre-wrap">{{ $item->description }}</p>
                        </div>
                        @if($item->current_content)
                            <p class="mt-2 text-sm text-ink-3"><span class="font-medium">Reason:</span> {{ $item->current_content }}</p>
                        @endif
                    @elseif($item->action_type === 'add')
                        <div class="rounded-xl bg-done-soft p-3">
                            <p class="text-xs font-medium text-done mb-1">New content</p>
                            <p class="text-sm text-ink-2 whitespace-pre-wrap">{{ $item->description }}</p>
                        </div>
                    @else
                        <p class="text-sm text-ink-2 whitespace-pre-wrap">{{ $item->description }}</p>
                    @endif
                </div>
            @endforeach
        </div>
        @endunless
    </div>

    {{-- Approver info --}}
    @php
        $otherApprovers = $changeRequest->approvers->where('id', '!=', $approver->id);
        $approvalOutcome = match (true) {
            $changeRequest->isAccessRequest() => 'access will be granted',
            $changeRequest->isContentRequest() => 'this copy will be published as it stands',
            default => 'this change will be scheduled and implemented',
        };
        $approvalSubject = match (true) {
            $changeRequest->isAccessRequest() => 'access request',
            $changeRequest->isContentRequest() => 'content as clinically safe and accurate',
            default => 'change request',
        };
    @endphp
    <div class="space-y-1.5 rounded-2xl bg-sunk px-5 py-4">
        <p class="text-sm text-ink-2">
            <strong>{{ $approver->displayName() }}</strong>, you have been asked to {{ $isContent ? 'sign off this' : 'review this' }} {{ $approvalSubject }}.
        </p>
        @if($approver->group)
            @php $groupMembers = $changeRequest->approvers->where('group', $approver->group)->where('id', '!=', $approver->id); @endphp
            <p class="text-sm text-ink-2">
                You are part of the <strong>{{ $approver->group }}</strong> group — only one member needs to approve.
                @if($groupMembers->isNotEmpty())
                    We have also asked {{ $groupMembers->pluck('name')->join(', ', ' and ') }} from your group.
                @endif
            </p>
        @elseif($otherApprovers->count() > 0 && $changeRequest->isContentRequest())
            <p class="text-sm text-ink-2">
                We have also asked {{ $otherApprovers->count() }} other {{ Str::plural('clinician', $otherApprovers->count()) }}. Only one of you needs to check it: the first to answer decides, and we'll let the others know.
            </p>
        @elseif($otherApprovers->count() > 0)
            <p class="text-sm text-ink-2">
                We have also asked {{ $otherApprovers->count() }} other {{ Str::plural('person', $otherApprovers->count()) }} for their approval. All approvers must approve before {{ $approvalOutcome }}.
            </p>
        @else
            <p class="text-sm text-ink-2">
                You are the only approver for this request. Your approval is required before {{ $approvalOutcome }}.
            </p>
        @endif
    </div>

    {{-- Approval form --}}
    <form method="POST" action="{{ route('approval.respond', $approver->token) }}" id="approvalForm">
        @csrf

        {{-- Approve notes (optional) --}}
        <div id="approveNotes" class="mb-5">
            <label for="approveNotesField" class="field-label">Notes <span class="font-normal text-ink-3">(optional)</span></label>
            <textarea
                id="approveNotesField"
                rows="3"
                maxlength="1000"
                class="field-input"
                placeholder="{{ $isContent ? 'Anything the content designer should know' : 'Add any comments about your approval...' }}"
            >{{ old('notes', $previousNotes ?? '') }}</textarea>
        </div>

        @error('status')
            <p class="mb-4 text-sm text-urgent">{{ $message }}</p>
        @enderror

        {{-- The text this page showed. An approval only counts if it still
             matches the draft when it arrives. --}}
        @if($isContent)
            <input type="hidden" name="content_hash" value="{{ $changeRequest->draftContentHash() }}">
        @endif

        {{-- What signing off means, right where they click. Their name stays
             with the content, and they are asked about clinical safety, not
             style: the content designer owns the wording. --}}
        @if($isContent)
        <div class="mb-5 rounded-2xl bg-done-soft px-5 py-4 text-sm text-ink-2">
            <p class="font-semibold text-ink">What you are signing off</p>
            <p class="mt-1">By signing off, you confirm this copy is clinically safe and accurate. Your name will be recorded against this exact wording as the clinician who signed it off, and kept with the content when it is published.</p>
        </div>
        @endif

        {{-- Step 1: decision buttons. On content, saying no sends the copy back to
             the designer rather than ending the request, so it is worded and
             coloured as a request for changes, not a rejection. --}}
        {{-- A slim bar that stays in reach while the copy is read. --}}
        <div id="decisionButtons" class="z-10 sm:sticky sm:bottom-4">
            <div class="flex flex-col gap-3 rounded-2xl bg-white p-3 shadow-pop sm:flex-row sm:items-center sm:pl-5">
                <p class="flex-1 text-sm text-ink-2">{{ $isContent ? 'Signing off as' : 'Responding as' }} <span class="font-semibold text-ink">{{ $approver->displayName() }}</span></p>
                <div class="flex flex-col-reverse gap-2 sm:flex-row">
                    @unless($isContent)
                    <button type="button" id="declineBtn" class="btn btn-danger btn-lg">Decline</button>
                    @endunless
                    <button type="button" id="rejectBtn" class="btn btn-secondary btn-lg">Ask for changes</button>
                    <button
                        type="{{ $anyReadingAgeIncrease ? 'button' : 'submit' }}"
                        id="approveBtn"
                        @unless($anyReadingAgeIncrease) name="status" value="approved" onclick="document.getElementById('notesField').value = document.getElementById('approveNotesField').value;" @endunless
                        class="btn btn-primary btn-lg sm:min-w-36"
                    >{{ $isContent ? 'Sign off' : 'Approve' }}</button>
                </div>
            </div>
        </div>

        {{-- Step 2: what needs to change (hidden until asked) --}}
        <div id="rejectPanel" class="hidden">
            @if($isContent)
            <div class="card card-body space-y-4">
                <div>
                    <p class="text-sm font-semibold text-ink mb-1">Your notes go to the content designer, who will revise the copy and ask you again.</p>
                    <p class="text-xs text-ink-3">Please keep to what is clinically wrong, unsafe or missing — the wording itself is the content designer's job. Nothing is published until a clinician has signed it off.</p>
                </div>

                <div>
                    <label for="rejectReason" class="field-label">What needs to change? <span class="text-you">*</span></label>
                    <textarea
                        id="rejectReason"
                        rows="4"
                        maxlength="1000"
                        class="field-input"
                        placeholder="For example, which sentence is not clinically accurate, and what it should say instead"
                    ></textarea>
                    <p id="rejectReasonError" class="field-error hidden">Please say what needs to change.</p>
                </div>

                <div class="flex gap-3 pt-2">
                    <button
                        type="submit"
                        name="status"
                        value="rejected"
                        id="confirmRejectBtn"
                        class="btn btn-primary btn-lg flex-1"
                    >
                        Send to the content designer
                    </button>
            @else
            <div class="card card-body space-y-4">
                <div>
                    <p class="text-sm font-semibold text-ink mb-1">Your notes go to {{ $changeRequest->requester_name ?: 'the requester' }}, who can update their request. It then comes back to you to approve.</p>
                    <p class="text-xs text-ink-3">Use this for mistakes or anything missing. If the request shouldn't go ahead at all, decline it instead.</p>
                </div>

                <div>
                    <label for="rejectReason" class="field-label">What needs to change? <span class="text-you">*</span></label>
                    <textarea
                        id="rejectReason"
                        rows="3"
                        maxlength="1000"
                        class="field-input"
                        placeholder="For example, which change has a mistake, and what it should say instead"
                    ></textarea>
                    <p id="rejectReasonError" class="field-error hidden">Please say what needs to change.</p>
                </div>

                <label class="flex items-start gap-2 cursor-pointer">
                    <input type="checkbox" name="share_details" value="1" class="mt-0.5 h-4 w-4 rounded">
                    <span class="text-sm text-ink-2">Show my name with the notes, so they can contact me</span>
                </label>

                <div class="flex gap-3 pt-2">
                    <button
                        type="submit"
                        name="status"
                        value="rejected"
                        id="confirmRejectBtn"
                        class="btn btn-primary btn-lg flex-1"
                    >
                        Send back for changes
                    </button>
            @endif
                    <button
                        type="button"
                        id="cancelRejectBtn"
                        class="btn btn-ghost btn-lg"
                    >
                        Cancel
                    </button>
                </div>
            </div>
        </div>

        {{-- Declining ends the request (change and access requests only). --}}
        @unless($isContent)
        <div id="declinePanel" class="hidden">
            <div class="card card-body space-y-4">
                <div>
                    <p class="text-sm font-semibold text-urgent mb-1">Declining ends this request.</p>
                    <p class="text-xs text-ink-3">Your reason is shared with the requester. If it only needs fixing, ask for changes instead.</p>
                </div>

                <div>
                    <label for="declineReason" class="field-label">Why are you declining it? <span class="text-urgent">*</span></label>
                    <textarea
                        id="declineReason"
                        rows="3"
                        maxlength="1000"
                        class="field-input"
                        placeholder="Please explain why this request shouldn't go ahead"
                    ></textarea>
                    <p id="declineReasonError" class="field-error hidden">Please give a reason for declining.</p>
                </div>

                <label class="flex items-start gap-2 cursor-pointer">
                    <input type="checkbox" name="share_details" value="1" class="mt-0.5 h-4 w-4 rounded">
                    <span class="text-sm text-ink-2">Share my name with the requester, so they can contact me to discuss other options</span>
                </label>

                <div class="flex gap-3 pt-2">
                    <button
                        type="submit"
                        name="status"
                        value="declined"
                        id="confirmDeclineBtn"
                        class="btn btn-lg flex-1 border border-urgent bg-urgent text-white hover:opacity-90"
                    >
                        Confirm decline
                    </button>
                    <button
                        type="button"
                        id="cancelDeclineBtn"
                        class="btn btn-ghost btn-lg"
                    >
                        Cancel
                    </button>
                </div>
            </div>
        </div>
        @endunless

        {{-- Approve confirmation (only when a change raises the reading age) --}}
        @if($anyReadingAgeIncrease)
        <div id="approveConfirmPanel" class="hidden">
            <div class="rounded-2xl bg-you-soft p-5 space-y-4">
                <div class="flex items-center gap-2">
                    <svg class="w-5 h-5 text-you shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <p class="text-sm font-semibold text-you">Before you approve</p>
                </div>
                <p class="text-sm text-ink-2">One or more of these changes raises the reading age, which can make the content harder for our audience to understand (the average reading age in the UK is 9&ndash;10). Please only approve if the change is genuinely needed &mdash; not just a preferred way of wording it.</p>
                <div class="flex gap-3 pt-2">
                    <button
                        type="submit"
                        name="status"
                        value="approved"
                        id="confirmApproveBtn"
                        onclick="document.getElementById('notesField').value = document.getElementById('approveNotesField').value;"
                        class="btn btn-primary btn-lg flex-1"
                    >
                        Yes, approve anyway
                    </button>
                    <button
                        type="button"
                        id="cancelApproveBtn"
                        class="btn btn-ghost btn-lg"
                    >
                        Cancel
                    </button>
                </div>
            </div>
        </div>
        @endif

        {{-- Hidden field that carries the notes value for both flows --}}
        <input type="hidden" name="notes" id="notesField">
    </form>

    <script>
    // Approve confirmation step — only present when a change raises the reading age
    var approveBtn = document.getElementById('approveBtn');
    var approveConfirmPanel = document.getElementById('approveConfirmPanel');
    if (approveBtn && approveConfirmPanel) {
        approveBtn.addEventListener('click', function() {
            document.getElementById('decisionButtons').classList.add('hidden');
            document.getElementById('approveNotes').classList.add('hidden');
            approveConfirmPanel.classList.remove('hidden');
        });
        document.getElementById('cancelApproveBtn').addEventListener('click', function() {
            approveConfirmPanel.classList.add('hidden');
            document.getElementById('decisionButtons').classList.remove('hidden');
            document.getElementById('approveNotes').classList.remove('hidden');
        });
    }

    // "Ask for changes" and "Decline" each open a panel that needs a reason.
    // Only one panel's checkbox may count, so closing one clears it.
    function choicePanel(openId, panelId, cancelId, confirmId, reasonId, errorId) {
        var open = document.getElementById(openId);
        if (!open) return;
        var panel = document.getElementById(panelId);
        var reason = document.getElementById(reasonId);
        var error = document.getElementById(errorId);
        open.addEventListener('click', function() {
            document.getElementById('decisionButtons').classList.add('hidden');
            document.getElementById('approveNotes').classList.add('hidden');
            panel.classList.remove('hidden');
            reason.focus();
        });
        document.getElementById(cancelId).addEventListener('click', function() {
            panel.classList.add('hidden');
            panel.querySelectorAll('input[type=checkbox]').forEach(function (c) { c.checked = false; });
            document.getElementById('decisionButtons').classList.remove('hidden');
            document.getElementById('approveNotes').classList.remove('hidden');
        });
        document.getElementById(confirmId).addEventListener('click', function(e) {
            var value = reason.value.trim();
            if (!value) {
                e.preventDefault();
                reason.classList.add('border-urgent');
                error.classList.remove('hidden');
                reason.focus();
                return;
            }
            reason.classList.remove('border-urgent');
            error.classList.add('hidden');
            document.getElementById('notesField').value = value;
        });
        reason.addEventListener('input', function() {
            if (this.value.trim()) {
                this.classList.remove('border-urgent');
                error.classList.add('hidden');
            }
        });
    }
    choicePanel('rejectBtn', 'rejectPanel', 'cancelRejectBtn', 'confirmRejectBtn', 'rejectReason', 'rejectReasonError');
    choicePanel('declineBtn', 'declinePanel', 'cancelDeclineBtn', 'confirmDeclineBtn', 'declineReason', 'declineReasonError');
    </script>

    @include('public.partials.approval-queue')
</div>
@endsection
