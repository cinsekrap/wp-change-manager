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
<div class="card p-5 sm:p-8">
    <p class="group-label mb-1">{{ $isContent ? 'Clinical sign-off' : ($changeRequest->isAccessRequest() ? 'Access request approval' : 'Approval request') }}</p>
    <h1 class="text-2xl font-bold text-gray-900 mb-6">{{ $requestSubject }}</h1>

    {{-- The copy moved on between this page loading and the approval arriving.
         Approving would have bound the clinician's name to text they never saw. --}}
    @if(!empty($copyChanged))
        <div class="mb-6 p-4 bg-amber-50 border border-amber-300 rounded-lg" role="alert">
            <p class="text-sm font-semibold text-amber-900">This copy changed while you were reading — here is the latest version.</p>
            <p class="text-sm text-amber-800 mt-1">Your approval has not been recorded. Please read the copy below again before you respond.</p>
        </div>
    @endif

    {{-- Request summary card --}}
    <div class="bg-gray-50 rounded-lg p-6 mb-6">
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-4">
            <div>
                <p class="text-xs text-gray-500 uppercase tracking-wide">Reference</p>
                <p class="text-lg font-bold text-gray-900 font-mono">{{ $changeRequest->reference }}</p>
            </div>
            {{-- Content lists every site it is for just below, so not here as well. --}}
            @unless($isContent)
            <div>
                <p class="text-xs text-gray-500 uppercase tracking-wide">Site</p>
                <p class="text-sm text-gray-800 font-semibold">{{ $changeRequest->site?->name ?? 'Not yet decided' }}</p>
            </div>
            @endunless
            @if($changeRequest->isAccessRequest())
            <div>
                <p class="text-xs text-gray-500 uppercase tracking-wide">Access to</p>
                <p class="text-sm text-gray-800 font-semibold">{{ $changeRequest->cptType->name ?? $changeRequest->cpt_slug }}</p>
            </div>
            <div>
                <p class="text-xs text-gray-500 uppercase tracking-wide">Access for</p>
                <p class="text-sm text-gray-800 font-semibold">{{ $changeRequest->access_recipient_name }}</p>
                <p class="text-xs text-gray-500">{{ $changeRequest->access_recipient_email }}</p>
            </div>
            @elseif($changeRequest->isContentRequest())
            <div>
                <p class="text-xs text-gray-500 uppercase tracking-wide">Content type</p>
                <p class="text-sm text-gray-800">{{ config("content-types.{$changeRequest->content_type}.label", 'New content') }}</p>
            </div>
            @else
            <div>
                <p class="text-xs text-gray-500 uppercase tracking-wide">Changes requested</p>
                <p class="text-sm text-gray-800">{{ $changeRequest->items->count() }} item(s)</p>
            </div>
            @endif
        </div>

        @if($changeRequest->isAccessRequest())
        <div class="bg-white border border-gray-200 rounded-lg px-4 py-3 mb-4">
            <p class="text-sm text-gray-600">{{ $changeRequest->requester_name }} is asking for {{ $changeRequest->access_recipient_name === $changeRequest->requester_name ? 'access' : $changeRequest->access_recipient_name . ' to be given access' }} to manage <strong>{{ $changeRequest->cptType->name ?? $changeRequest->cpt_slug }}</strong> on {{ $changeRequest->site->name }} directly, instead of requesting changes through the marketing team.</p>
            @if($changeRequest->items->first()?->description)
                <p class="text-xs text-gray-500 uppercase tracking-wide mt-3">Their reason</p>
                <p class="text-sm text-gray-800 mt-1 whitespace-pre-wrap">{{ $changeRequest->items->first()->description }}</p>
            @endif
            <p class="text-sm text-gray-600 mt-3">If you approve, they'll be asked to complete a short training video and confirm they're competent before access is set up.</p>
        </div>
        @elseif($changeRequest->isContentRequest())
        {{-- Asked as a subject matter expert, not for a site: where it ends up
             isn't what they are checking, and often changes. --}}
        @php $expertise = \App\Models\ClinicalApprover::where('email', $approver->email)->first()?->expertise(); @endphp
        <div class="bg-white border border-gray-200 rounded-lg px-4 py-3 mb-4">
            <p class="text-sm text-gray-600">
                You're being asked as a subject matter expert{{ $expertise ? ' in '.$expertise : '' }}.
                Please check whether this copy is clinically safe and accurate. Which website it appears on isn't part of what you're checking.
            </p>
            {{-- Before they read, so they read for the right thing. --}}
            <p class="text-sm text-gray-600 mt-2">
                <strong class="font-semibold text-gray-800">We're not asking about style, tone, structure or wording.</strong>
                Our content designer writes for the people reading it and keeps the reading age low. Please only ask for changes where something is clinically wrong, unsafe or missing.
            </p>
        </div>
        @else
        <div class="bg-white border border-gray-200 rounded-lg px-4 py-3 mb-4">
            <p class="text-sm text-gray-600">The page these changes are requested for is:</p>
            @if($changeRequest->is_new_page)
                <p class="text-sm font-medium text-gray-800 mt-1">New page: {{ $changeRequest->page_title }}</p>
            @else
                <a href="{{ \App\Support\SafeUrl::for($changeRequest->page_url) ?? '#' }}" target="_blank" class="inline-flex items-center mt-1 text-sm font-medium text-primary underline decoration-primary/30 underline-offset-2 hover:decoration-current">
                    {{ $changeRequest->page_title ?: $changeRequest->page_url }}
                    <svg class="w-3.5 h-3.5 ml-1.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                </a>
            @endif
        </div>
        @endif

        @if($changeRequest->deadline_date)
            <div class="bg-amber-50 border border-amber-200 rounded-lg px-4 py-3 mb-4">
                <p class="text-sm font-semibold text-amber-800">
                    Deadline: {{ $changeRequest->deadline_date->format('j F Y') }}
                </p>
                @if($changeRequest->deadline_reason)
                    <p class="text-xs text-amber-700 mt-1">{{ $changeRequest->deadline_reason }}</p>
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
            <div class="mb-4 p-4 bg-amber-50 border-2 border-amber-400 rounded-lg">
                <div class="flex items-center gap-2 mb-2">
                    <svg class="w-5 h-5 text-amber-600 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <p class="text-sm font-bold text-amber-900 uppercase tracking-wide">Important — some of these changes raise the reading age</p>
                </div>
                <div class="space-y-2 text-sm text-amber-800">
                    <p>We often see requests where professionals prefer different wording, but many of these changes make content harder for our audience because they use more complex words or longer sentences.</p>
                    <p>We know it's important that we're taken seriously &mdash; but wording things simply is what helps our users.</p>
                    <p class="font-medium">If the meaning hasn't changed, please don't approve the change. Making changes that aren't needed still takes the team's time.</p>
                </div>
            </div>
        @endif

        {{-- The copy being signed off. The approval records a hash of exactly this
             text, so it has to be what the approver actually reads. --}}
        @if($changeRequest->isContentRequest())
        <div class="mb-6">
            <h2 class="text-sm font-semibold text-gray-700 mb-2">The copy you are signing off</h2>
            @if($changeRequest->draft_content)
                @if($changeRequest->draft_fields && $changeRequest->hasStructuredDraft())
                    {{-- The same copy the hash covers, shown in the sections it
                         was written into rather than run together. --}}
                    <div class="p-4 bg-white border border-gray-200 rounded-lg space-y-4">
                        @foreach($changeRequest->contentFields() as $field)
                            @php
                                $name = $field['name'];
                                $value = $changeRequest->draft_fields[$name] ?? null;
                                $entries = is_array($value) && array_is_list($value) ? $value : ($value === null || $value === '' ? [] : [$value]);
                                $entries = collect($entries)->filter(fn ($e) => is_array($e) ? collect($e)->filter()->isNotEmpty() : filled($e));
                            @endphp
                            @if($entries->isNotEmpty())
                            <div>
                                <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1">{{ $name }}</p>
                                @foreach($entries as $entry)
                                    @if(is_array($entry))
                                        <div class="mb-2 last:mb-0">
                                            {{-- Configured order, not the order the database hands back. --}}
                                            @foreach(\App\Models\ChangeRequest::orderSubFields($entry, $field['sub_fields'] ?? []) as $key => $val)
                                                <p class="text-sm text-gray-800"><span class="text-gray-500">{{ $key }}:</span> {{ $val }}</p>
                                            @endforeach
                                        </div>
                                    @else
                                        <p class="text-sm text-gray-800 whitespace-pre-wrap leading-relaxed">{{ $entry }}</p>
                                    @endif
                                @endforeach
                            </div>
                            @endif
                        @endforeach
                    </div>
                @else
                    <div class="p-4 bg-white border border-gray-200 rounded-lg text-sm text-gray-800 whitespace-pre-wrap leading-relaxed">{{ $changeRequest->draft_content }}</div>
                @endif
                {{-- The approver is the last person to read this before it publishes;
                     they should see what the writer saw. --}}
                @php $copyReadingAge = \App\Support\ReadingAge::grade($changeRequest->draft_content); @endphp
                @if($copyReadingAge !== null)
                    @php
                        $raColour = $copyReadingAge <= 11 ? 'text-green-600' : ($copyReadingAge <= 13 ? 'text-amber-600' : 'text-red-600');
                        $raDot = $copyReadingAge <= 11 ? 'bg-green-500' : ($copyReadingAge <= 13 ? 'bg-amber-500' : 'bg-red-500');
                    @endphp
                    <p class="mt-2 text-xs text-right {{ $raColour }} font-medium">
                        <span class="w-2 h-2 rounded-full {{ $raDot }} inline-block align-middle mr-1"></span>Reading age: {{ $copyReadingAge }}
                    </p>
                    @if($copyReadingAge > 13)
                        <div class="mt-2 p-3 bg-amber-50 border border-amber-200 rounded-lg text-xs text-amber-800">
                            This copy reads older than most of our audience can manage. The average reading age in the UK is 9&ndash;10.
                        </div>
                    @endif
                @endif
                <p class="mt-2 text-xs text-gray-500">Your sign-off is recorded against this exact wording. If it changes afterwards, your sign-off is withdrawn and you will be asked again.</p>
            @else
                <div class="p-4 bg-amber-50 border border-amber-200 rounded-lg text-sm text-amber-800">
                    No copy has been written yet. Please do not sign off until there is something to check — contact the content designer.
                </div>
            @endif
        </div>
        @endif

        {{-- Items overview --}}
        @unless($changeRequest->isAccessRequest() || $changeRequest->isContentRequest())
        <div class="space-y-3">
            @foreach($changeRequest->items as $item)
                @php
                    $borderColor = match($item->action_type) {
                        'add' => 'border-green-200',
                        'delete' => 'border-red-200',
                        default => 'border-gray-200',
                    };
                @endphp
                <div class="bg-white rounded-lg border-2 {{ $borderColor }} p-4">
                    <div class="flex items-center gap-2 mb-2">
                        <span class="inline-block px-2 py-0.5 text-xs font-semibold rounded-full
                            @if($item->action_type === 'add') bg-green-100 text-green-800
                            @elseif($item->action_type === 'change') bg-gray-100 text-gray-700
                            @else bg-red-100 text-red-800
                            @endif
                        ">{{ ucfirst($item->action_type) }}</span>
                        @if($item->content_area)
                            <span class="text-xs text-gray-500">{{ $item->content_area }}</span>
                        @endif
                    </div>

                    @if($item->action_type === 'change' && $item->current_content)
                        @php $raIncrease = \App\Support\ReadingAge::increase($item->current_content, $item->description); @endphp
                        <div class="space-y-2">
                            <div class="p-3 bg-gray-50 border border-gray-200 rounded-lg">
                                <p class="text-xs font-medium text-gray-500 mb-1">Requested change</p>
                                <p class="text-sm text-gray-800 whitespace-pre-wrap leading-relaxed">{!! \App\Support\WordDiff::toHtml($item->current_content, $item->description) !!}</p>
                            </div>
                            <div class="p-3 bg-green-50 border border-green-200 rounded-lg">
                                <p class="text-xs font-medium text-green-700 mb-1">Updated content</p>
                                <p class="text-sm text-gray-700 whitespace-pre-wrap">{{ $item->description }}</p>
                            </div>
                            @if($raIncrease)
                                <div class="p-2 bg-amber-50 border border-amber-200 rounded text-xs text-amber-800">
                                    &#9888; This change raises the reading age from {{ $raIncrease['from'] }} to {{ $raIncrease['to'] }} (the average reading age in the UK is 9&ndash;10). Check the meaning has actually changed, not just the wording.
                                </div>
                            @endif
                        </div>
                    @elseif($item->action_type === 'delete')
                        <div class="p-3 bg-red-50 border border-red-200 rounded-lg">
                            <p class="text-xs font-medium text-red-700 mb-1">Content to remove</p>
                            <p class="text-sm text-gray-700 whitespace-pre-wrap">{{ $item->description }}</p>
                        </div>
                        @if($item->current_content)
                            <p class="mt-2 text-sm text-gray-500"><span class="font-medium">Reason:</span> {{ $item->current_content }}</p>
                        @endif
                    @elseif($item->action_type === 'add')
                        <div class="p-3 bg-green-50 border border-green-200 rounded-lg">
                            <p class="text-xs font-medium text-green-700 mb-1">New content</p>
                            <p class="text-sm text-gray-700 whitespace-pre-wrap">{{ $item->description }}</p>
                        </div>
                    @else
                        <p class="text-sm text-gray-700 whitespace-pre-wrap">{{ $item->description }}</p>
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
    <div class="bg-gray-100 rounded-lg px-6 py-4 mb-6 space-y-2">
        <p class="text-sm text-gray-700">
            <strong>{{ $approver->displayName() }}</strong>, you have been asked to {{ $isContent ? 'sign off this' : 'review this' }} {{ $approvalSubject }}.
        </p>
        @if($approver->group)
            @php $groupMembers = $changeRequest->approvers->where('group', $approver->group)->where('id', '!=', $approver->id); @endphp
            <p class="text-sm text-gray-600">
                You are part of the <strong>{{ $approver->group }}</strong> group — only one member needs to approve.
                @if($groupMembers->isNotEmpty())
                    We have also asked {{ $groupMembers->pluck('name')->join(', ', ' and ') }} from your group.
                @endif
            </p>
        @elseif($otherApprovers->count() > 0 && $changeRequest->isContentRequest())
            <p class="text-sm text-gray-600">
                We have also asked {{ $otherApprovers->count() }} other {{ Str::plural('clinician', $otherApprovers->count()) }}. Only one of you needs to check it: the first to answer decides, and we'll let the others know.
            </p>
        @elseif($otherApprovers->count() > 0)
            <p class="text-sm text-gray-600">
                We have also asked {{ $otherApprovers->count() }} other {{ Str::plural('person', $otherApprovers->count()) }} for their approval. All approvers must approve before {{ $approvalOutcome }}.
            </p>
        @else
            <p class="text-sm text-gray-600">
                You are the only approver for this request. Your approval is required before {{ $approvalOutcome }}.
            </p>
        @endif
    </div>

    {{-- Approval form --}}
    <form method="POST" action="{{ route('approval.respond', $approver->token) }}" id="approvalForm">
        @csrf

        {{-- Approve notes (optional) --}}
        <div id="approveNotes" class="mb-6">
            <label for="approveNotesField" class="block text-sm font-semibold text-gray-700 mb-2">Notes <span class="font-normal text-gray-500">(optional)</span></label>
            <textarea
                id="approveNotesField"
                rows="3"
                maxlength="1000"
                class="field-input shadow-sm p-3"
                placeholder="{{ $isContent ? 'Anything the content designer should know' : 'Add any comments about your approval...' }}"
            >{{ old('notes', $previousNotes ?? '') }}</textarea>
        </div>

        @error('status')
            <p class="mb-4 text-sm text-red-600">{{ $message }}</p>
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
        <div class="mb-6 p-4 bg-primary/5 border border-primary/20 rounded-lg text-sm text-gray-700">
            <p class="font-semibold text-gray-900">What you are signing off</p>
            <p class="mt-1">By signing off, you confirm this copy is clinically safe and accurate. Your name will be recorded against this exact wording as the clinician who signed it off, and kept with the content when it is published.</p>
        </div>
        @endif

        {{-- Step 1: decision buttons. On content, saying no sends the copy back to
             the designer rather than ending the request, so it is worded and
             coloured as a request for changes, not a rejection. --}}
        <div id="decisionButtons" class="flex flex-col sm:flex-row gap-4">
            <button
                type="{{ $anyReadingAgeIncrease ? 'button' : 'submit' }}"
                id="approveBtn"
                @unless($anyReadingAgeIncrease) name="status" value="approved" onclick="document.getElementById('notesField').value = document.getElementById('approveNotesField').value;" @endunless
                class="flex-1 bg-status-success hover:bg-green-700 text-white font-bold py-4 px-6 rounded-lg text-lg transition-colors focus:ring-2 focus:ring-offset-2 focus:ring-green-500"
            >
                {{ $isContent ? 'Sign off' : 'Approve' }}
            </button>
            @if($isContent)
            <button
                type="button"
                id="rejectBtn"
                class="flex-1 bg-amber-500 hover:bg-amber-600 text-amber-950 font-bold py-4 px-6 rounded-lg text-lg transition-colors focus:ring-2 focus:ring-offset-2 focus:ring-amber-500"
            >
                Ask for changes
            </button>
            @else
            <button
                type="button"
                id="rejectBtn"
                class="flex-1 bg-status-error hover:bg-red-800 text-white font-bold py-4 px-6 rounded-lg text-lg transition-colors focus:ring-2 focus:ring-offset-2 focus:ring-red-500"
            >
                Reject
            </button>
            @endif
        </div>

        {{-- Step 2: what needs to change / why it is rejected (hidden until asked) --}}
        <div id="rejectPanel" class="hidden">
            @if($isContent)
            <div class="p-5 bg-amber-50 border border-amber-200 rounded-lg space-y-4">
                <div>
                    <p class="text-sm font-semibold text-amber-900 mb-1">Your notes go to the content designer, who will revise the copy and ask you again.</p>
                    <p class="text-xs text-amber-800">Please keep to what is clinically wrong, unsafe or missing — the wording itself is the content designer's job. Nothing is published until a clinician has signed it off.</p>
                </div>

                <div>
                    <label for="rejectReason" class="block text-sm font-semibold text-gray-700 mb-1">What needs to change? <span class="text-amber-700">*</span></label>
                    <textarea
                        id="rejectReason"
                        rows="4"
                        maxlength="1000"
                        class="w-full rounded-lg border-gray-300 shadow-sm focus:border-amber-500 focus:ring-amber-500 text-sm p-3 border"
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
                        class="flex-1 bg-amber-500 hover:bg-amber-600 text-amber-950 font-bold py-3 px-6 rounded-lg transition-colors focus:ring-2 focus:ring-offset-2 focus:ring-amber-500"
                    >
                        Send to the content designer
                    </button>
            @else
            <div class="p-5 bg-red-50 border border-red-200 rounded-lg space-y-4">
                <div>
                    <p class="text-sm font-semibold text-red-800 mb-1">Rejecting this request will decline it.</p>
                    <p class="text-xs text-red-700">Your comments below will be shared with the requester as the reason for the decision.</p>
                </div>

                <div>
                    <label for="rejectReason" class="block text-sm font-semibold text-gray-700 mb-1">Reason for rejection <span class="text-red-500">*</span></label>
                    <textarea
                        id="rejectReason"
                        rows="3"
                        maxlength="1000"
                        class="w-full rounded-lg border-gray-300 shadow-sm focus:border-red-500 focus:ring-red-500 text-sm p-3 border"
                        placeholder="Please explain why you are rejecting this request..."
                    ></textarea>
                    <p id="rejectReasonError" class="field-error hidden">Please provide a reason for rejection.</p>
                </div>

                <label class="flex items-start space-x-2 cursor-pointer">
                    <input type="checkbox" name="share_details" value="1" class="mt-0.5 h-4 w-4 text-primary border-gray-300 rounded">
                    <span class="text-sm text-gray-700">Share my name with the requester, so they can contact me to discuss other options</span>
                </label>

                <div class="flex gap-3 pt-2">
                    <button
                        type="submit"
                        name="status"
                        value="rejected"
                        id="confirmRejectBtn"
                        class="flex-1 bg-status-error hover:bg-red-800 text-white font-bold py-3 px-6 rounded-lg transition-colors focus:ring-2 focus:ring-offset-2 focus:ring-red-500"
                    >
                        Confirm rejection
                    </button>
            @endif
                    <button
                        type="button"
                        id="cancelRejectBtn"
                        class="px-6 py-3 bg-white border border-gray-300 text-gray-700 font-medium rounded-lg hover:bg-gray-50 transition-colors focus:ring-2 focus:ring-offset-2 focus:ring-gray-400"
                    >
                        Cancel
                    </button>
                </div>
            </div>
        </div>

        {{-- Approve confirmation (only when a change raises the reading age) --}}
        @if($anyReadingAgeIncrease)
        <div id="approveConfirmPanel" class="hidden">
            <div class="p-5 bg-amber-50 border-2 border-amber-400 rounded-lg space-y-4">
                <div class="flex items-center gap-2">
                    <svg class="w-5 h-5 text-amber-600 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <p class="text-sm font-bold text-amber-900 uppercase tracking-wide">Before you approve</p>
                </div>
                <p class="text-sm text-amber-800">One or more of these changes raises the reading age, which can make the content harder for our audience to understand (the average reading age in the UK is 9&ndash;10). Please only approve if the change is genuinely needed &mdash; not just a preferred way of wording it.</p>
                <div class="flex gap-3 pt-2">
                    <button
                        type="submit"
                        name="status"
                        value="approved"
                        id="confirmApproveBtn"
                        onclick="document.getElementById('notesField').value = document.getElementById('approveNotesField').value;"
                        class="flex-1 bg-status-success hover:bg-green-700 text-white font-bold py-3 px-6 rounded-lg transition-colors focus:ring-2 focus:ring-offset-2 focus:ring-green-500"
                    >
                        Yes, approve anyway
                    </button>
                    <button
                        type="button"
                        id="cancelApproveBtn"
                        class="px-6 py-3 bg-white border border-gray-300 text-gray-700 font-medium rounded-lg hover:bg-gray-50 transition-colors focus:ring-2 focus:ring-offset-2 focus:ring-gray-400"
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

    document.getElementById('rejectBtn').addEventListener('click', function() {
        document.getElementById('decisionButtons').classList.add('hidden');
        document.getElementById('approveNotes').classList.add('hidden');
        document.getElementById('rejectPanel').classList.remove('hidden');
        document.getElementById('rejectReason').focus();
    });

    document.getElementById('cancelRejectBtn').addEventListener('click', function() {
        document.getElementById('rejectPanel').classList.add('hidden');
        document.getElementById('decisionButtons').classList.remove('hidden');
        document.getElementById('approveNotes').classList.remove('hidden');
    });

    document.getElementById('confirmRejectBtn').addEventListener('click', function(e) {
        var textarea = document.getElementById('rejectReason');
        var errorMsg = document.getElementById('rejectReasonError');
        var reason = textarea.value.trim();
        if (!reason) {
            e.preventDefault();
            textarea.classList.add('border-red-500');
            errorMsg.classList.remove('hidden');
            textarea.focus();
            return;
        }
        textarea.classList.remove('border-red-500');
        errorMsg.classList.add('hidden');
        document.getElementById('notesField').value = reason;
    });

    document.getElementById('rejectReason').addEventListener('input', function() {
        if (this.value.trim()) {
            this.classList.remove('border-red-500');
            document.getElementById('rejectReasonError').classList.add('hidden');
        }
    });
    </script>

    @include('public.partials.approval-queue')
</div>
@endsection
