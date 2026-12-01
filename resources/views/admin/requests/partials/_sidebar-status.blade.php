{{-- Status + Priority + Assignment combined card --}}
<div class="card card-body">
    <h2 class="text-sm font-semibold text-gray-900 mb-3">Status & Priority</h2>
    @php
        $isContent = $changeRequest->isContentRequest();
        // Why the option is unavailable, said in a way that reads after the
        // status name. "Approved (approvals required)" described the rule
        // rather than the situation, and read like a contradiction.
        $blockReason = $changeRequest->approvalBlockReason();
        $requesterName = $changeRequest->requester_email ? ($changeRequest->requester_name ?: $changeRequest->requester_email) : null;
        // Content going live also tells everyone following it.
        $liveWatchers = $isContent
            ? $changeRequest->watchers()->confirmed()->get()->reject(fn ($w) => $w->email === $changeRequest->requester_email)->count()
            : 0;
        // Where it went live, on any of its sites. Going Live without one sends
        // an "it's live" email with nothing to click.
        $hasPublishedUrl = $isContent && $changeRequest->allSites()
            ->contains(fn ($site) => filled($changeRequest->publishedFor($site->id)['published_url'] ?? null));
    @endphp
    <form method="POST" action="{{ route('admin.requests.status', $changeRequest) }}" id="statusForm">
        @csrf @method('PATCH')
        <select name="status" id="statusSelect" onchange="toggleReasonField()" aria-label="Status" class="field-input mb-2">
            @foreach($changeRequest->statusOptions() as $status)
                @php $blocked = $blockReason !== null && in_array($status, \App\Models\ChangeRequest::POST_REFERRED_STATUSES); @endphp
                <option value="{{ $status }}" {{ $changeRequest->status === $status ? 'selected' : '' }} {{ $blocked ? 'disabled' : '' }}>
                    {{ \App\Models\ChangeRequest::statusLabel($status, $changeRequest->request_type) }}{{ $blocked ? ' — '.$blockReason : '' }}
                </option>
            @endforeach
        </select>
        <div id="duplicateField" class="hidden mb-2">
            <label for="duplicateOf" class="block text-xs font-medium text-gray-500 mb-1">Duplicate of (reference, required)</label>
            <input type="text" name="duplicate_of" id="duplicateOf" value="{{ old('duplicate_of', $changeRequest->duplicateOf?->reference) }}"
                placeholder="WCR-…" autocomplete="off" class="field-input">
            @error('duplicate_of') <p class="field-error">{{ $message }}</p> @enderror
        </div>
        <div id="reasonField" class="hidden mb-2">
            <label for="rejectionReason" class="block text-xs font-medium text-gray-500 mb-1">
                Reason (required){{ $requesterName ? ' — sent to the requester' : '' }}
            </label>
            <p id="reasonHint" class="hidden mb-1 text-xs text-gray-500"></p>
            <textarea name="rejection_reason" id="rejectionReason" rows="2"
                class="field-input">{{ old('rejection_reason') }}</textarea>
            @error('rejection_reason') <p class="field-error">{{ $message }}</p> @enderror
        </div>
        <div id="holdReasonField" class="hidden mb-2">
            <textarea name="hold_reason" rows="2" aria-label="Reason for hold" placeholder="Reason for hold (required){{ $requesterName ? ' — this is emailed to the requester' : '' }}..."
                class="field-input">{{ old('hold_reason') }}</textarea>
            @error('hold_reason') <p class="field-error">{{ $message }}</p> @enderror
        </div>
        <div id="scheduledField" class="hidden mb-2">
            <label class="block text-xs font-medium text-gray-500 mb-1">Scheduled for (required)</label>
            {{-- Disabled unless Scheduled is chosen. A request that was once
                 scheduled keeps its old date, and a past date fails the min
                 check even while hidden, so the browser refused to submit any
                 other status change without saying why. --}}
            <input type="date" name="scheduled_date" min="{{ now()->format('Y-m-d') }}"
                value="{{ old('scheduled_date', $changeRequest->scheduled_date?->isBefore(today()) ? null : $changeRequest->scheduled_date?->format('Y-m-d')) }}"
                {{ $changeRequest->status === 'scheduled' ? '' : 'disabled' }}
                class="field-input">
            @error('scheduled_date') <p class="field-error">{{ $message }}</p> @enderror
        </div>
        @if($isContent && !$hasPublishedUrl)
        <p id="noPublishedUrlWarning" class="hidden mb-2 p-2 text-xs text-amber-800 bg-amber-50 border border-amber-200 rounded-lg">
            No live address recorded yet, so the "it's live" email will have no link. Add where it went live on The work tab first.
        </p>
        @endif
        <button type="submit" class="btn btn-primary w-full">Update Status</button>
        {{-- Every status change is emailed, so say to whom before it happens. --}}
        <p id="statusEmailNote" class="mt-1.5 text-xs text-gray-500"
           data-base="{{ $requesterName ? 'Emails '.$requesterName : 'No email — no requester' }}"
           data-live="{{ $liveWatchers > 0 ? ($requesterName ? 'Emails '.$requesterName.' and ' : 'Emails ').$liveWatchers.' '.str('person')->plural($liveWatchers).' following it' : '' }}">
            {{ $requesterName ? 'Emails '.$requesterName : 'No email — no requester' }}
        </p>
        @if($changeRequest->status !== 'awaiting_user' && $requesterName && $changeRequest->isActive())
        <p class="mt-1 text-xs text-gray-500">Waiting on them for an answer? Use "Send as a question" under Notes and questions.</p>
        @endif
    </form>
    <script>
    function toggleReasonField() {
        var val = document.getElementById('statusSelect').value;
        var reasoned = @json(\App\Models\ChangeRequest::REASONED_CLOSING_STATUSES);
        var showReason = reasoned.indexOf(val) !== -1;
        document.getElementById('reasonField').classList.toggle('hidden', !showReason);
        // What the reason has to explain, for the statuses that most need one.
        var reasonHints = {
            cant_reproduce: 'Say what you tried, so they can tell us if they see it again.',
            working_as_intended: 'Explain why it works this way. Without it, this reads as being brushed off.',
            duplicate: 'They can follow the original request instead.'
        };
        var hint = document.getElementById('reasonHint');
        hint.textContent = reasonHints[val] || '';
        hint.classList.toggle('hidden', !reasonHints[val]);
        var duplicateField = document.getElementById('duplicateField');
        duplicateField.classList.toggle('hidden', val !== 'duplicate');
        duplicateField.querySelector('input').required = val === 'duplicate';

        var showHoldReason = val === 'on_hold';
        document.getElementById('holdReasonField').classList.toggle('hidden', !showHoldReason);

        var showScheduled = val === 'scheduled';
        var scheduledField = document.getElementById('scheduledField');
        scheduledField.classList.toggle('hidden', !showScheduled);
        var scheduledInput = scheduledField.querySelector('input[name="scheduled_date"]');
        scheduledInput.required = showScheduled;
        scheduledInput.disabled = !showScheduled;

        // A warning, not a block: some content is published without a page of its own.
        var noUrl = document.getElementById('noPublishedUrlWarning');
        if (noUrl) noUrl.classList.toggle('hidden', val !== 'done');

        var note = document.getElementById('statusEmailNote');
        note.textContent = (val === 'done' && note.dataset.live) ? note.dataset.live : note.dataset.base;
    }
    toggleReasonField();
    </script>

    @if($changeRequest->status === 'duplicate' && $changeRequest->duplicateOf)
    <p class="mt-2 text-sm text-gray-700">
        Duplicate of <a href="{{ route('admin.requests.show', $changeRequest->duplicateOf) }}" class="text-primary hover:underline font-medium">{{ $changeRequest->duplicateOf->reference }}</a>
        <span class="text-gray-500">— {{ $changeRequest->duplicateOf->subjectDescription() }}</span>
    </p>
    @endif

    @if($changeRequest->rejection_reason && in_array($changeRequest->status, \App\Models\ChangeRequest::REASONED_CLOSING_STATUSES))
    <div class="mt-2 p-2.5 bg-red-50 border border-red-200 rounded-lg">
        <p class="text-xs font-medium text-red-700 mb-0.5">Reason</p>
        <p class="text-sm text-red-800">{{ $changeRequest->rejection_reason }}</p>
    </div>
    @endif

    @if($changeRequest->hold_reason && $changeRequest->status === 'on_hold')
    <div class="mt-2 p-2.5 bg-amber-50 border border-amber-200 rounded-lg">
        <p class="text-xs font-medium text-amber-700 mb-0.5">On hold{{ $changeRequest->previous_status ? ' (was ' . ucfirst(str_replace('_', ' ', $changeRequest->previous_status)) . ')' : '' }}</p>
        <p class="text-sm text-amber-800">{{ $changeRequest->hold_reason }}</p>
    </div>
    @endif

    {{-- What we asked, while we are waiting on the answer. Asking is done from
         the work tab; this is the state it leaves behind. --}}
    @if($changeRequest->status === 'awaiting_user')
    <div class="mt-3 pt-3 border-t border-gray-100">
        <div class="p-2.5 bg-blue-50 border border-blue-200 rounded-lg">
            <p class="text-xs font-medium text-blue-700 mb-0.5">Waiting on the requester{{ $changeRequest->clarification_requested_at ? ' since ' . $changeRequest->clarification_requested_at->format('j M') : '' }}</p>
            @if($changeRequest->clarification_message)
            <p class="text-sm text-blue-800">{{ $changeRequest->clarification_message }}</p>
            @endif
        </div>
    </div>
    @endif

    {{-- Send for approval: only for approvers not yet asked about this version,
         since adding someone with an email asks them straight away. Content
         never reaches 'requested' — it starts at 'suggested' — so it has its
         own window, which also covers asking again after a revision. --}}
    @php
        $unasked = $changeRequest->approvers->filter(fn ($a) => $a->awaitingEmail());
        $unaskedNames = $unasked->pluck('name')->implode(', ');
    @endphp
    @if($isContent && in_array($changeRequest->status, ['in_progress', 'awaiting_approval']) && !$changeRequest->approval_overridden)
        @if($changeRequest->approvers->isEmpty())
            <div class="mt-3 pt-3 border-t border-gray-100">
                <p class="text-xs text-gray-600 mb-2">Next: a clinician has to sign off the copy before it can be approved.</p>
                <button type="button" class="btn btn-secondary w-full" onclick="openClinicalApproverPicker()">
                    Choose a clinical approver
                </button>
                <script>
                function openClinicalApproverPicker() {
                    var card = document.getElementById('approvalsCard');
                    var body = document.getElementById('approvalsBody');
                    if (!card) return;
                    if (body && body.classList.contains('hidden')) card.querySelector('button').click();
                    card.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    var select = document.getElementById('clinicalApproverSelect');
                    if (select) select.focus();
                }
                </script>
            </div>
        @elseif($unasked->isNotEmpty() && filled($changeRequest->draft_content))
            <div class="mt-3 pt-3 border-t border-gray-100">
                <form method="POST" action="{{ route('admin.requests.send-approval', $changeRequest) }}"
                      data-confirm="Email {{ $unaskedNames }} asking them to approve the copy as it stands?">
                    @csrf
                    <button type="submit" class="w-full bg-amber-500 text-white px-4 py-2 rounded-lg hover:bg-amber-600 text-sm font-medium transition-colors">
                        Email the copy for approval ({{ $unasked->count() }})
                    </button>
                </form>
            </div>
        @endif
    @elseif(!$isContent && !$changeRequest->isIssue() && in_array($changeRequest->status, ['requested', 'requires_referral']))
        @php
            $siteApprovers = collect($changeRequest->site?->default_approvers ?? []);
            $addsSiteApprovers = $changeRequest->approvers->isEmpty() && $siteApprovers->isNotEmpty();
        @endphp
        @if($addsSiteApprovers || $unasked->isNotEmpty())
            <div class="mt-3 pt-3 border-t border-gray-100">
                <form method="POST" action="{{ route('admin.requests.send-approval', $changeRequest) }}"
                      data-confirm="{{ $addsSiteApprovers
                          ? 'This adds the site\'s approvers ('.$siteApprovers->pluck('name')->implode(', ').') and emails those with an address. Continue?'
                          : 'Email '.$unaskedNames.' asking for approval?' }}">
                    @csrf
                    <button type="submit" class="w-full bg-amber-500 text-white px-4 py-2 rounded-lg hover:bg-amber-600 text-sm font-medium transition-colors">
                        {{ $addsSiteApprovers ? 'Add site approvers and email them' : 'Email approvers ('.$unasked->count().')' }}
                    </button>
                </form>
            </div>
        @endif
    @endif

    {{-- Priority --}}
    <div class="mt-3 pt-3 border-t border-gray-100">
        <div class="flex items-center justify-between mb-2">
            <span class="text-xs font-medium text-gray-500">Priority</span>
            @include('admin.partials.priority-badge', ['priority' => $changeRequest->priority ?? 'normal'])
        </div>
        <form method="POST" action="{{ route('admin.requests.priority', $changeRequest) }}">
            @csrf @method('PATCH')
            <select name="priority" onchange="this.form.submit()"
                class="field-input">
                @foreach(\App\Models\ChangeRequest::PRIORITIES as $p)
                    <option value="{{ $p }}" {{ ($changeRequest->priority ?? 'normal') === $p ? 'selected' : '' }}>{{ ucfirst($p) }}</option>
                @endforeach
            </select>
        </form>
    </div>

    {{-- Assignment inline --}}
    <div class="mt-3 pt-3 border-t border-gray-100">
        <div class="flex items-center justify-between mb-2">
            <span class="text-xs font-medium text-gray-500">Assigned to</span>
            @if($changeRequest->assignee)
                <div class="flex items-center space-x-1.5">
                    <span class="inline-flex items-center justify-center w-5 h-5 rounded-full bg-primary/10 text-primary text-[10px] font-semibold flex-shrink-0">{{ strtoupper(substr($changeRequest->assignee->name, 0, 1)) }}</span>
                    <span class="text-xs font-medium text-gray-700">{{ $changeRequest->assignee->name }}</span>
                </div>
            @else
                <span class="text-xs text-gray-400">Unassigned</span>
            @endif
        </div>
        <form method="POST" action="{{ route('admin.requests.assign', $changeRequest) }}">
            @csrf @method('PATCH')
            <select name="assigned_to" onchange="this.form.submit()"
                class="field-input">
                <option value="">Unassigned</option>
                @foreach($adminUsers as $admin)
                    <option value="{{ $admin->id }}" {{ $changeRequest->assigned_to == $admin->id ? 'selected' : '' }}>{{ $admin->name }}</option>
                @endforeach
            </select>
        </form>
    </div>
</div>
