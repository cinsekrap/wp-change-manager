@php
    // A question needs somebody to ask, and an open request to ask about.
    $canAsk = $changeRequest->isActive() && filled($changeRequest->requester_email);
@endphp

{{-- Writing something down is one act with two consequences: a note changes
     nothing, a question emails the requester and stops the clock. The button
     says which you are doing, and asking confirms before it sends. --}}
<div class="card card-body">
    <h2 class="card-title mb-1">Notes and questions</h2>
    <p class="text-xs text-ink-3 mb-4">Both appear in this request's history.</p>

    <form method="POST" action="{{ route('admin.requests.notes', $changeRequest) }}">
        @csrf
        {{-- Carried in the form rather than on the button: confirming re-submits
             without a submitter, which would drop a button's own value. --}}
        <input type="hidden" name="kind" id="noteKind" value="note">

        <textarea name="note" id="noteBody" rows="3" required placeholder="What do you want to say?"
            class="field-input mb-3">{{ old('note') }}</textarea>
        @error('note') <p class="field-error mb-2">{{ $message }}</p> @enderror

        <div class="flex flex-wrap gap-3">
            <button type="submit" class="btn btn-primary"
                onclick="document.getElementById('noteKind').value = 'note'; delete this.form.dataset.confirm;">
                Add note
            </button>

            @if($canAsk)
                {{-- A long name is cut short on a phone rather than pushing the
                     button off the screen; the title still gives it in full. --}}
                <button type="submit" class="btn btn-secondary max-w-full min-w-0"
                    title="Send as a question to {{ $changeRequest->requester_name }}"
                    onclick="document.getElementById('noteKind').value = 'question';
                             this.form.dataset.confirm = 'This emails {{ addslashes($changeRequest->requester_name) }} and holds the request until they reply. Continue?';">
                    <span class="min-w-0 truncate">Send as a question to {{ $changeRequest->requester_name }}</span>
                </button>
            @endif
        </div>

        @if(! $canAsk && $changeRequest->isActive())
            {{-- Explains an absence nothing else on the page accounts for. --}}
            <p class="mt-3 text-xs text-ink-3">This has no requester, so there is nobody to put a question to.</p>
        @endif
    </form>

    {{-- A handover note is no use on a tab nobody opens while working, so the
         latest few sit under the box they were written in. --}}
    @php
        $conversation = $changeRequest->notes->filter->isConversation();
        $recentNotes = $conversation->sortByDesc('created_at')->take(3);
    @endphp
    @if($recentNotes->isNotEmpty())
    <div class="mt-5 pt-4 border-t border-line-soft" data-recent-notes>
        <ul class="space-y-4">
            @foreach($recentNotes as $note)
            @php $who = $note->isAnswer() ? ($changeRequest->requester_name ?: 'The requester') : ($note->user?->name ?? 'Someone'); @endphp
            <li class="flex gap-3 text-sm">
                <x-admin.avatar :name="$who" />
                <div class="min-w-0 flex-1">
                    <p class="text-ink-3">
                        <span class="font-[650] text-ink">{{ $who }}</span>
                        @if($note->isAnswer())
                            answered
                        @elseif($note->isQuestion())
                            asked {{ $changeRequest->requester_name ?: 'the requester' }}
                        @endif
                        <span class="text-xs">&middot; <time datetime="{{ $note->created_at->toIso8601String() }}" title="{{ $note->created_at->format('d M Y H:i') }}">{{ $note->created_at->diffForHumans() }}</time></span>
                    </p>
                    <p class="mt-1 rounded-xl {{ $note->isQuestion() ? 'bg-wait-soft' : 'bg-sunk' }} px-3 py-2.5 text-ink whitespace-pre-wrap">{{ \Illuminate\Support\Str::limit($note->spokenText(), 300) }}</p>
                </div>
            </li>
            @endforeach
        </ul>
        {{-- The tabs read the address only on load, so switch by clicking the tab. --}}
        <a href="#history" onclick="var t = document.querySelector('[data-tab=&quot;history&quot;]'); if (t) { event.preventDefault(); t.click(); t.scrollIntoView({block: 'nearest'}); }" class="inline-block mt-3 text-sm text-primary underline decoration-primary/30 underline-offset-2 hover:decoration-current">
            See all{{ $conversation->count() > $recentNotes->count() ? ' '.$conversation->count().' notes and questions' : '' }} in History
        </a>
    </div>
    @endif
</div>
