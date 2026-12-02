{{-- Change status, as a menu. Picking a status that needs nothing else changes
     it at once; one that needs a reason, a date or a second look opens a step
     inside the menu first, with its own button. Every change emails the
     requester, and the menu says so before anything is picked. --}}
@php
    $isContent = $changeRequest->isContentRequest();
    // Why an option is unavailable, said so it reads after the status name.
    $blockReason = $changeRequest->approvalBlockReason();
    $requesterName = $changeRequest->requester_email ? ($changeRequest->requester_name ?: $changeRequest->requester_email) : null;
    // Content going live also tells everyone following it.
    $liveWatchers = $isContent
        ? $changeRequest->watchers()->confirmed()->get()->reject(fn ($w) => $w->email === $changeRequest->requester_email)->count()
        : 0;
    // Going Live without an address sends an "it's live" email with nothing to click.
    $hasPublishedUrl = $isContent && $changeRequest->allSites()
        ->contains(fn ($site) => filled($changeRequest->publishedFor($site->id)['published_url'] ?? null));

    $reasoned = \App\Models\ChangeRequest::REASONED_CLOSING_STATUSES;
    $stepFor = fn (string $status) => match (true) {
        $status === 'duplicate' => 'duplicate',
        in_array($status, $reasoned, true) => 'reason',
        $status === 'on_hold' => 'hold',
        $status === 'scheduled' => 'scheduled',
        $status === 'done' && $isContent && ! $hasPublishedUrl => 'live',
        default => null,
    };
    // The current status is only offered again when picking it changes something:
    // a new date, or a new reason for the hold.
    $options = collect($changeRequest->statusOptions())
        ->reject(fn ($s) => $s === $changeRequest->status && ! in_array($s, ['scheduled', 'on_hold'], true));
    $closing = array_merge($reasoned, ['cancelled']);
    [$moving, $closers] = $options->partition(fn ($s) => ! in_array($s, $closing, true));

    $label = fn (string $s) => \App\Models\ChangeRequest::statusLabel($s, $changeRequest->request_type);
    $emailNote = $requesterName ? 'Emails '.$requesterName : 'No email — no requester';
    $liveNote = $liveWatchers > 0 ? ($requesterName ? 'Emails '.$requesterName.' and ' : 'Emails ').$liveWatchers.' '.str('person')->plural($liveWatchers).' following it' : null;
    // Sent back with an error: reopen the step for the status that was picked.
    $openStep = $errors->hasAny(['duplicate_of', 'rejection_reason', 'hold_reason', 'scheduled_date']) && old('status')
        ? $stepFor(old('status'))
        : null;
@endphp
<div class="relative" data-status-menu>
    <button type="button" class="btn btn-secondary btn-sm" data-status-toggle aria-haspopup="true" aria-expanded="{{ $openStep ? 'true' : 'false' }}">
        Change status
        <svg class="size-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6"/></svg>
    </button>

    <form method="POST" action="{{ route('admin.requests.status', $changeRequest) }}" id="statusForm"
        class="menu right-0 w-80 {{ $openStep ? '' : 'hidden' }}" data-open-step="{{ $openStep }}">
        @csrf @method('PATCH')
        <input type="hidden" name="status" id="statusSelect" value="{{ old('status', $changeRequest->status) }}">

        <div data-step-list @if($openStep) hidden @endif>
            <p class="menu-note">Now: <span class="font-[550] text-ink-2">{{ $label($changeRequest->status) }}</span></p>
            @foreach([$moving, $closers] as $group)
                @if($group->isNotEmpty())
                    @unless($loop->first) <div class="menu-rule"></div> @endunless
                    @foreach($group as $status)
                        @php
                            $blocked = $blockReason !== null && in_array($status, \App\Models\ChangeRequest::POST_REFERRED_STATUSES);
                            $step = $stepFor($status);
                        @endphp
                        <button type="button" class="menu-item {{ in_array($status, $closing, true) ? 'text-urgent' : '' }}"
                            data-status="{{ $status }}" @if($step) data-step="{{ $step }}" @endif @disabled($blocked)>
                            <span class="flex-1">{{ $label($status) }}{{ $step ? '…' : '' }}</span>
                            @if($blocked)
                                <span class="text-xs text-ink-3">{{ $blockReason }}</span>
                            @elseif($status === $changeRequest->status)
                                <span class="text-xs text-ink-3">{{ $status === 'scheduled' ? 'change the date' : 'change the reason' }}</span>
                            @elseif($status === 'done' && $liveNote)
                                <span class="text-xs text-ink-3">{{ $liveWatchers }} following</span>
                            @endif
                        </button>
                    @endforeach
                @endif
            @endforeach
            <div class="menu-rule"></div>
            {{-- Every status change is emailed, so say to whom before it happens. --}}
            <p class="menu-note" id="statusEmailNote">{{ $emailNote }}. Statuses marked … ask for a reason or a date first.</p>
        </div>

        <div data-step="duplicate" class="space-y-2 p-2.5" @unless($openStep === 'duplicate') hidden @endunless>
            <label for="duplicateOf" class="field-label">Duplicate of (reference, required)</label>
            <input type="text" name="duplicate_of" id="duplicateOf" value="{{ old('duplicate_of', $changeRequest->duplicateOf?->reference) }}"
                placeholder="WCR-…" autocomplete="off" class="field-input">
            @error('duplicate_of') <p class="field-error">{{ $message }}</p> @enderror
        </div>

        <div data-step="reason" class="space-y-2 p-2.5" @unless(in_array($openStep, ['reason', 'duplicate'], true)) hidden @endunless>
            <label for="rejectionReason" class="field-label">
                Reason (required){{ $requesterName ? ' — sent to the requester' : '' }}
            </label>
            <p id="reasonHint" class="field-help" hidden></p>
            <textarea name="rejection_reason" id="rejectionReason" rows="3" class="field-input">{{ old('rejection_reason') }}</textarea>
            @error('rejection_reason') <p class="field-error">{{ $message }}</p> @enderror
        </div>

        <div data-step="hold" class="space-y-2 p-2.5" @unless($openStep === 'hold') hidden @endunless>
            <label for="holdReason" class="field-label">Why is it on hold?</label>
            <p class="field-help">Required.{{ $requesterName ? ' This is emailed to '.$requesterName.', and the turnaround clock pauses.' : ' The turnaround clock pauses.' }}</p>
            <textarea name="hold_reason" id="holdReason" rows="3" class="field-input">{{ old('hold_reason', $changeRequest->status === 'on_hold' ? $changeRequest->hold_reason : null) }}</textarea>
            @error('hold_reason') <p class="field-error">{{ $message }}</p> @enderror
        </div>

        <div data-step="scheduled" class="space-y-2 p-2.5" @unless($openStep === 'scheduled') hidden @endunless>
            <label for="scheduledDate" class="field-label">Scheduled for (required)</label>
            {{-- Disabled unless Scheduled is being picked. A request that was once
                 scheduled keeps its old date, and a past date fails the min check
                 even while hidden, so the browser refused to submit any other
                 status change without saying why. --}}
            <input type="date" name="scheduled_date" id="scheduledDate" min="{{ now()->format('Y-m-d') }}"
                value="{{ old('scheduled_date', $changeRequest->scheduled_date?->isBefore(today()) ? null : $changeRequest->scheduled_date?->format('Y-m-d')) }}"
                {{ $changeRequest->status === 'scheduled' || $openStep === 'scheduled' ? '' : 'disabled' }}
                class="field-input">
            @error('scheduled_date') <p class="field-error">{{ $message }}</p> @enderror
        </div>

        @if($isContent && ! $hasPublishedUrl)
        <div data-step="live" class="p-2.5" hidden>
            <p id="noPublishedUrlWarning" class="rounded-[10px] bg-you-soft p-2.5 text-xs text-you">
                No live address recorded yet, so the "it's live" email will have no link. Add where it went live on The work tab first.
            </p>
        </div>
        @endif

        <div data-step-actions class="flex items-center justify-between gap-2 px-2.5 pb-2.5" @unless($openStep) hidden @endunless>
            <span class="text-xs text-ink-3" data-step-note data-base="{{ $emailNote }}" data-live="{{ $liveNote }}">{{ $emailNote }}</span>
            <span class="flex shrink-0 gap-2">
                <button type="button" class="btn btn-ghost btn-sm" data-step-back>Back</button>
                <button type="submit" class="btn btn-primary btn-sm" data-step-submit>{{ $openStep ? $label(old('status', $changeRequest->status)) : 'Change' }}</button>
            </span>
        </div>
    </form>
</div>

<script>
(function () {
    var root = document.querySelector('[data-status-menu]');
    if (!root) return;
    var toggle = root.querySelector('[data-status-toggle]');
    var form = root.querySelector('#statusForm');
    var input = form.querySelector('#statusSelect');
    var list = form.querySelector('[data-step-list]');
    var actions = form.querySelector('[data-step-actions]');
    var submit = form.querySelector('[data-step-submit]');
    var note = form.querySelector('[data-step-note]');
    var current = input.value;
    var hints = {
        cant_reproduce: 'Say what you tried, so they can tell us if they see it again.',
        working_as_intended: 'Explain why it works this way. Without it, this reads as being brushed off.',
        duplicate: 'They can follow the original request instead.'
    };

    function steps(name) {
        // Duplicate asks for the original and a reason.
        var shown = name === 'duplicate' ? ['duplicate', 'reason'] : (name ? [name] : []);
        form.querySelectorAll('div[data-step]').forEach(function (s) {
            var on = shown.indexOf(s.dataset.step) !== -1;
            s.hidden = !on;
            s.querySelectorAll('input, textarea').forEach(function (f) {
                if (f.type === 'hidden') return;
                f.required = on;
                if (f.name === 'scheduled_date') f.disabled = !on && current !== 'scheduled';
            });
        });
        list.hidden = !!name;
        actions.hidden = !name;
    }

    function open(on) {
        form.classList.toggle('hidden', !on);
        toggle.setAttribute('aria-expanded', on ? 'true' : 'false');
        if (!on) { steps(null); input.value = current; }
    }

    toggle.addEventListener('click', function () { open(form.classList.contains('hidden')); });
    document.addEventListener('click', function (e) { if (!root.contains(e.target)) open(false); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !form.classList.contains('hidden')) { open(false); toggle.focus(); } });

    form.querySelectorAll('[data-status]').forEach(function (b) {
        b.addEventListener('click', function () {
            input.value = b.dataset.status;
            if (!b.dataset.step) { form.requestSubmit ? form.requestSubmit() : form.submit(); return; }
            var hint = form.querySelector('#reasonHint');
            hint.textContent = hints[b.dataset.status] || '';
            hint.hidden = !hints[b.dataset.status];
            submit.textContent = b.querySelector('span').textContent.replace('…', '');
            note.textContent = (b.dataset.status === 'done' && note.dataset.live) ? note.dataset.live : note.dataset.base;
            steps(b.dataset.step);
            var first = form.querySelector('div[data-step]:not([hidden]) input:not([type=hidden]), div[data-step]:not([hidden]) textarea');
            if (first) first.focus();
        });
    });

    form.querySelector('[data-step-back]').addEventListener('click', function () { steps(null); input.value = current; });
})();
</script>
