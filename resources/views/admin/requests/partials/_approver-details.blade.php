{{-- One approver's state and actions, shared by grouped and individual rows.
     Expects $changeRequest, $approver, $isContent, $canDecide. --}}
@php
    $currentHash = $isContent ? $changeRequest->draftContentHash() : null;
@endphp

@if($approver->isPending() && $canDecide)
    {{-- When they were asked, so whoever is holding things up is visible. --}}
    <p class="text-xs text-gray-500 mt-0.5">
        @if($approver->requested_at && blank($approver->token) && $isContent && $changeRequest->isCopySignedOff())
            {{-- Content needs one clinician; another answered first. --}}
            Not needed — {{ $changeRequest->clinicalDecider()?->displayName() ?? 'a colleague' }} approved it
        @elseif($approver->requested_at && blank($approver->token))
            {{-- Withdrawn when a colleague asked for changes (or the group was
                 satisfied); a revision of content gives them a new one. --}}
            Link withdrawn{{ $isContent ? ' — they get the revised copy when you send it' : '' }}
        @elseif($approver->requested_at)
            Asked {{ $approver->requested_at->diffForHumans() }}
        @elseif(blank($approver->email))
            No email — follow up with them directly
        @elseif($approver->token)
            Not emailed yet
        @endif
    </p>
@endif

@if($approver->responded_at)
    <p class="text-xs text-gray-400 mt-0.5">{{ $approver->responded_at->format('d M Y H:i') }} ({{ $approver->responded_at->diffForHumans() }})</p>
@endif

{{-- Which copy the clinician put their name to. --}}
@if($isContent && $approver->status === 'approved' && $approver->approved_content_hash)
    @php $thisVersion = $approver->approved_content_hash === $currentHash; @endphp
    <p class="text-xs mt-1 {{ $thisVersion ? 'text-done' : 'text-you' }}">
        {{ $thisVersion ? 'Approved this version' : 'Approved an earlier version' }}
    </p>
    @if($approver->approved_content_snapshot !== null)
        <details class="mt-1">
            <summary class="text-xs text-primary cursor-pointer">View the text they approved</summary>
            <div class="mt-1 p-2 bg-gray-50 border border-line rounded text-xs text-gray-700 whitespace-pre-wrap max-h-60 overflow-y-auto">{{ $approver->approved_content_snapshot }}</div>
        </details>
    @endif
@endif

@if($approver->notes)
    {{-- A pending approver's notes are from the round before this one. --}}
    <p class="text-xs text-gray-500 mt-1">@if($approver->isPending())<span class="font-medium">Last round:</span> @endif{{ $approver->notes }}</p>
@endif

@if($approver->isPending() && $canDecide)
    <div class="mt-2 pt-2 border-t border-line-soft">
        {{-- The everyday actions, as buttons. Recording an answer for them is
             rare, so it waits behind its own toggle. --}}
        <div class="flex flex-wrap gap-2">
            @if($approver->requested_at && $approver->canBeEmailed() && !in_array($changeRequest->status, \App\Models\ChangeRequest::TERMINAL_STATUSES))
                <form method="POST" action="{{ route('admin.requests.approvers.resend', [$changeRequest, $approver]) }}">
                    @csrf
                    <button type="submit" class="btn btn-secondary btn-sm">Resend email</button>
                </form>
            @endif
            <form method="POST" action="{{ route('admin.requests.approvers.remove', [$changeRequest, $approver]) }}" data-confirm="Remove this approver?">
                @csrf @method('DELETE')
                <button type="submit" class="btn btn-danger btn-sm">Remove</button>
            </form>
        </div>

        @php
            // What recording a "no" actually does, so the button can say it.
            $rejectionMoves = in_array($changeRequest->status, ['requires_referral', 'referred', 'awaiting_approval']);
            $requester = $changeRequest->requester_email ? ($changeRequest->requester_name ?: $changeRequest->requester_email) : null;
            if ($isContent) {
                $designer = $changeRequest->assignee?->name ?? 'the content designer';
                $rejectLabel = $rejectionMoves ? 'Record and return to '.$designer : 'Record changes asked for';
                $rejectHelp = $rejectionMoves
                    ? 'The copy goes back to '.$designer.' to revise, with these notes. It is not declined.'
                    : 'Recorded against this approver only.';
                $rejectConfirm = $rejectionMoves ? 'Send the copy back to '.$designer.' to revise?' : '';
            } else {
                $who = $requester ?: 'the requester';
                $rejectLabel = $rejectionMoves ? 'Record and send back to '.$who : 'Record changes asked for';
                $rejectHelp = $rejectionMoves
                    ? 'Emails '.$who.' these notes so they can update the request. Every approver is asked again once they have.'
                    : 'Recorded against this approver only.';
                $rejectConfirm = $rejectionMoves ? 'Send '.$changeRequest->reference.' back to '.$who.' for changes?' : '';
                $declineLabel = $rejectionMoves ? 'Record and decline request' : 'Record decline';
                $declineHelp = $rejectionMoves
                    ? 'This declines the whole request'.($requester ? ' and emails '.$requester.'.' : '. There is no requester to email.')
                    : 'Recorded against this approver only.';
                $declineConfirm = $rejectionMoves ? 'Decline '.$changeRequest->reference.($requester ? ' and email '.$requester : '').'?' : '';
            }
        @endphp
        <details class="mt-2" @if($errors->has('responded_at')) open @endif>
        <summary class="text-xs text-primary cursor-pointer hover:underline">Record their answer</summary>
        <form method="POST" action="{{ route('admin.requests.approvers.update', [$changeRequest, $approver]) }}" class="space-y-2 mt-2"
              data-decision-form
              data-reject-label="{{ $rejectLabel }}"
              data-reject-help="{{ $rejectHelp }}"
              data-reject-confirm="{{ $rejectConfirm }}"
              @unless($isContent)
              data-decline-label="{{ $declineLabel }}"
              data-decline-help="{{ $declineHelp }}"
              data-decline-confirm="{{ $declineConfirm }}"
              @endunless>
            @csrf @method('PATCH')
            <div class="flex gap-2">
                <select name="status" required aria-label="Decision" class="flex-1 px-2 py-1 border border-gray-300 rounded text-xs focus:ring-2 focus:ring-primary/15 focus:border-primary">
                    <option value="">Decision...</option>
                    <option value="approved">Approved</option>
                    <option value="rejected">Asked for changes</option>
                    @unless($isContent)
                    <option value="declined">Declined</option>
                    @endunless
                </select>
                <input type="datetime-local" name="responded_at" aria-label="Response date" value="{{ now()->format('Y-m-d\TH:i') }}" required
                    min="{{ $approver->created_at->format('Y-m-d\TH:i') }}" max="{{ now()->format('Y-m-d\TH:i') }}"
                    class="flex-1 px-2 py-1 border border-gray-300 rounded text-xs focus:ring-2 focus:ring-primary/15 focus:border-primary">
            </div>
            <input type="text" name="notes" placeholder="{{ $isContent ? 'Notes (what needs changing, if anything)' : 'Notes (optional)' }}" aria-label="Notes" class="w-full px-2 py-1 border border-gray-300 rounded text-xs focus:ring-2 focus:ring-primary/15 focus:border-primary">
            {{-- Content is never declined, so there is no decline reason to name them in. --}}
            @unless($isContent)
                <label class="flex items-center space-x-1.5 cursor-pointer">
                    <input type="checkbox" name="share_details" value="1" class="h-3 w-3 text-primary border-gray-300 rounded">
                    <span class="text-[10px] text-gray-500">Share approver name with the requester</span>
                </label>
            @endunless
            <p class="text-xs text-gray-600 hidden" data-decision-help></p>
            <button type="submit" class="btn btn-primary btn-sm w-full" data-decision-button>Record decision</button>
        </form>
        </details>
    </div>
@elseif(!$approver->isPending() && $approver->recordedByUser)
    <p class="text-xs text-gray-400 mt-1">Recorded by {{ $approver->recordedByUser->name }}</p>
@endif
