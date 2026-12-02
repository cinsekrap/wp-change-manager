{{-- Approvals — collapsible. Open whenever someone is still to answer or has
     said no, so whoever is holding things up is in plain sight. --}}
@php
    $isContent = $changeRequest->isContentRequest();
    $isClosed = in_array($changeRequest->status, \App\Models\ChangeRequest::TERMINAL_STATUSES);
    $hasRejection = $changeRequest->approvers->contains(fn ($a) => $a->status === 'rejected');
    $needsClinician = $isContent && !$isClosed && $changeRequest->approvers->isEmpty() && !$changeRequest->approval_overridden;
    // Emailing the approvers lives with them, not with the status.
    $unasked = $changeRequest->approvers->filter(fn ($a) => $a->awaitingEmail());
    $siteApprovers = collect($changeRequest->site?->default_approvers ?? []);
    $addsSiteApprovers = !$isContent && $changeRequest->approvers->isEmpty() && $siteApprovers->isNotEmpty();
    $sendable = $isContent
        ? in_array($changeRequest->status, ['in_progress', 'awaiting_approval']) && !$changeRequest->approval_overridden
            && $unasked->isNotEmpty() && filled($changeRequest->draft_content)
        : in_array($changeRequest->status, ['requested', 'requires_referral']) && ($addsSiteApprovers || $unasked->isNotEmpty());
    $approvalsOpen = $sendable
        || $changeRequest->approvers->contains(fn ($a) => $a->status !== 'approved')
        || ($needsClinician && in_array($changeRequest->status, ['in_progress', 'awaiting_approval']))
        || $errors->has('responded_at');
@endphp
<div class="card" id="approvalsCard">
    <button type="button" onclick="this.nextElementSibling.classList.toggle('hidden'); this.querySelector('.chevron').classList.toggle('rotate-180'); this.setAttribute('aria-expanded', this.getAttribute('aria-expanded') === 'true' ? 'false' : 'true')"
        aria-expanded="{{ $approvalsOpen ? 'true' : 'false' }}" aria-controls="approvalsBody"
        class="w-full flex items-center justify-between p-4 text-left hover:bg-gray-50 transition-colors">
        <div class="flex items-center space-x-2">
            <span class="text-sm font-semibold text-gray-700">{{ $isContent ? 'Clinical approval' : 'Approvals' }}</span>
            @if($changeRequest->approval_overridden)
                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-amber-100 text-amber-700">Overridden</span>
            @elseif($changeRequest->approvers->isNotEmpty())
                @if($isContent && $changeRequest->isCopySignedOff())
                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-700">Approved</span>
                @elseif(!$isContent && $changeRequest->approvalsAllApproved())
                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-700">All approved</span>
                @elseif($isContent && $hasRejection)
                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-amber-100 text-amber-700">Changes asked for</span>
                @elseif($changeRequest->approvalsComplete())
                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-700">Has rejections</span>
                @else
                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-yellow-100 text-yellow-700">Pending</span>
                @endif
            @elseif($needsClinician)
                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-amber-100 text-amber-700">Needed</span>
            @else
                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-500">None</span>
            @endif
        </div>
        <svg class="chevron w-4 h-4 text-gray-400 transition-transform {{ $approvalsOpen ? 'rotate-180' : '' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
        </svg>
    </button>

    <div id="approvalsBody" class="{{ $approvalsOpen ? '' : 'hidden' }} border-t border-gray-100 p-4">
        @error('responded_at')
            <p class="field-error mb-3">{{ $message }}</p>
        @enderror

        @if($sendable)
            @php $unaskedNames = $unasked->map(fn ($a) => $a->displayName())->join(', ', ' and '); @endphp
            <form method="POST" action="{{ route('admin.requests.send-approval', $changeRequest) }}" class="mb-4"
                  data-confirm="{{ $isContent
                      ? 'Email '.$unaskedNames.' asking them to sign off the copy as it stands?'
                      : ($addsSiteApprovers
                          ? 'This adds the site\'s approvers ('.$siteApprovers->pluck('name')->implode(', ').') and emails those with an address. Continue?'
                          : 'Email '.$unaskedNames.' asking for approval?') }}">
                @csrf
                <button type="submit" class="w-full bg-amber-500 text-white px-4 py-2 rounded-lg hover:bg-amber-600 text-sm font-medium transition-colors">
                    @if($isContent)
                        Email the copy for approval ({{ $unasked->count() }})
                    @elseif($addsSiteApprovers)
                        Add site approvers and email them
                    @else
                        Email approvers ({{ $unasked->count() }})
                    @endif
                </button>
            </form>
        @endif

        @if($changeRequest->approval_overridden)
        <div class="mb-3 p-2.5 bg-amber-50 border border-amber-200 rounded-lg" data-override-note>
            <p class="text-xs font-medium text-amber-800">
                @if($isContent)
                    Approved without a clinician by {{ $changeRequest->approvalOverriddenByUser->name ?? 'a super admin' }}
                @else
                    Approval gate overridden by {{ $changeRequest->approvalOverriddenByUser->name ?? 'a super admin' }}
                @endif
            </p>
            <p class="text-xs text-amber-600 mt-0.5">
                {{ $changeRequest->approval_overridden_at?->format('d M Y H:i') }}
            </p>
            @if($isContent)
                <p class="text-xs text-amber-700 mt-1">No clinician is needed for it to go live. Adding an approver clears the override.</p>
            @endif
        </div>
        @endif

        {{-- Existing approvers --}}
        @if($changeRequest->approvers->isNotEmpty())
        @php
            $grouped = $changeRequest->approvers->whereNotNull('group')->groupBy('group');
            $ungrouped = $changeRequest->approvers->whereNull('group');
        @endphp
        <div class="space-y-3 mb-4">
            {{-- Grouped approvers --}}
            @foreach($grouped as $groupName => $members)
            @php
                $groupApproved = $members->contains(fn($a) => $a->status === 'approved');
                $groupRejected = $members->contains(fn($a) => $a->status === 'rejected');
            @endphp
            <div class="border border-gray-200 rounded-lg overflow-hidden">
                <div class="flex items-center justify-between px-3 py-2 bg-gray-50">
                    <span class="text-xs font-semibold text-gray-600">{{ $groupName }}</span>
                    @if($groupApproved)
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-700">Satisfied</span>
                    @elseif($groupRejected)
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-700">Rejected</span>
                    @else
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-yellow-100 text-yellow-700">Pending</span>
                    @endif
                </div>
                <div class="divide-y divide-gray-100">
                    @foreach($members as $approver)
                    <div class="px-3 py-2">
                        <div class="flex items-center justify-between">
                            <div>
                                <span class="text-sm font-medium text-gray-900">{{ $approver->name }}</span>
                                @if($approver->email)
                                    <span class="text-xs text-gray-400 ml-1">{{ $approver->email }}</span>
                                @endif
                            </div>
                            @if($approver->status === 'approved')
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-700">Approved</span>
                            @elseif($approver->status === 'rejected')
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-700">Rejected</span>
                            @elseif($groupApproved)
                                <span class="text-xs text-gray-400">Not required</span>
                            @else
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-yellow-100 text-yellow-700">Pending</span>
                            @endif
                        </div>

                        @include('admin.requests.partials._approver-details', ['canDecide' => !$groupApproved])
                    </div>
                    @endforeach
                </div>
            </div>
            @endforeach

            {{-- Individual approvers --}}
            @foreach($ungrouped as $approver)
            <div class="border border-gray-200 rounded-lg p-3">
                <div class="flex items-center justify-between mb-1">
                    <div>
                        <span class="text-sm font-medium text-gray-900">{{ $approver->name }}</span>
                        @if($approver->email)
                            <span class="text-xs text-gray-400 ml-1">{{ $approver->email }}</span>
                        @endif
                    </div>
                    @if($approver->isPending())
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-yellow-100 text-yellow-700">Pending</span>
                    @elseif($approver->status === 'approved')
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-700">Approved</span>
                    @elseif($isContent)
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-amber-100 text-amber-700">Asked for changes</span>
                    @else
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-700">Rejected</span>
                    @endif
                </div>

                @include('admin.requests.partials._approver-details', ['canDecide' => true])
            </div>
            @endforeach
        </div>
        @elseif($isContent && $changeRequest->approval_overridden)
            <p class="text-sm text-gray-600 mb-4">No clinical approver.</p>
        @elseif($isContent)
            <p class="text-sm text-gray-600 mb-4">No clinical approver yet. This can't be approved or go live until a clinician signs off the copy.</p>
        @else
            <p class="text-sm text-gray-400 mb-4">No approvers added. Status can progress freely.</p>
        @endif

        @php
            $pendingCount = $changeRequest->approvers->where('status', 'pending')->count();
            // Told about an override only if they were sent something to decide.
            $toNotify = $changeRequest->approvers->filter(fn ($a) => $a->isOutForDecision() && $a->email)->count();
            // Content without a sign-off on this copy is gated even with nobody
            // pending; the override is how an exception gets recorded.
            $canOverride = $pendingCount > 0 || ($isContent && !$isClosed && !$changeRequest->canMovePastReferred());
        @endphp
        @if(auth()->user()->isSuperAdmin() && !$changeRequest->approval_overridden && $pendingCount > 0)
        <div class="border-t border-gray-100 pt-3 mb-3">
            <form method="POST" action="{{ route('admin.requests.override-approvals', $changeRequest) }}"
                  data-confirm="This will override the approval gate{{ $toNotify ? ' and notify '.$toNotify.' pending '.str('approver')->plural($toNotify) : '' }}. Continue?">
                @csrf
                <button type="submit" class="override-btn w-full relative overflow-hidden text-white px-4 py-2 rounded-lg text-sm font-medium bg-amber-500 transition-all duration-300">
                    <span class="relative">Override Approvals</span>
                </button>
                <style>.override-btn:hover{background:repeating-linear-gradient(-45deg,#f59e0b,#f59e0b 10px,#1a1a1a 10px,#1a1a1a 20px);text-shadow:0 1px 2px rgba(0,0,0,.5)}</style>
            </form>
        </div>
        @endif

        {{-- Add approver form. Not offered on a closed request: nobody should be
             asked to decide something that has already been decided. --}}
        @if($isClosed)
        <p class="border-t border-gray-100 pt-3 text-xs text-gray-500">
            This request is {{ \App\Models\ChangeRequest::statusLabel($changeRequest->status, $changeRequest->request_type) }}. Change its status to ask
            someone for approval.
        </p>
        @elseif($isContent)
        {{-- Clinical sign-off names someone from the managed list, not free text. --}}
        @php
            $clinicalApprovers = \App\Models\ClinicalApprover::byTopic(\App\Models\ClinicalApprover::active()->get());
            $hasCopy = filled($changeRequest->draft_content);
            // Someone already on this request can't be added twice; shown but
            // not choosable, so the list still says who has been asked.
            $alreadyAsked = $changeRequest->approvers->pluck('email')->filter()->map(fn ($e) => strtolower($e))->all();
        @endphp
        <form method="POST" action="{{ route('admin.requests.approvers.add', $changeRequest) }}" class="border-t border-gray-100 pt-3">
            @csrf
            <p class="field-help font-medium">Ask a clinical approver</p>

            @if($clinicalApprovers->isEmpty())
                <p class="text-xs text-amber-700 bg-amber-50 border border-amber-200 rounded-lg p-2">
                    No clinical approvers set up yet.
                    <a href="{{ route('admin.clinical-approvers.index') }}" class="underline">Add one</a> before sending this for approval.
                </p>
            @else
                <select name="clinical_approver_id" id="clinicalApproverSelect" required aria-label="Clinical approver"
                    class="field-input">
                    <option value="">Choose an approver...</option>
                    @foreach($clinicalApprovers as $ca)
                        @php $asked = in_array(strtolower($ca->email), $alreadyAsked, true); @endphp
                        <option value="{{ $ca->id }}" data-expertise="{{ $ca->areas_of_expertise }}" @disabled($asked)>{{ $ca->pickerLabel() }}{{ $asked ? ' (already asked)' : '' }}</option>
                    @endforeach
                </select>

                {{-- Their expertise, so the designer can tell this is the right person to ask. --}}
                <p id="clinicalApproverExpertise" class="hidden mt-2 text-xs text-gray-500 bg-gray-100 rounded-lg p-2"></p>

                <button type="submit" class="btn btn-primary btn-sm mt-2 w-full">{{ $hasCopy ? 'Add and email the copy' : 'Add approver' }}</button>
                <p class="mt-1 text-xs text-gray-500">
                    {{ $hasCopy ? 'They are emailed a link to approve the copy as it stands now.' : 'They are emailed once there is copy to send for approval.' }}
                </p>

                <script>
                (function () {
                    var select = document.getElementById('clinicalApproverSelect');
                    var note = document.getElementById('clinicalApproverExpertise');
                    if (!select || !note) return;
                    select.addEventListener('change', function () {
                        var expertise = this.selectedOptions[0] ? this.selectedOptions[0].dataset.expertise : '';
                        note.textContent = expertise ? 'Areas of expertise: ' + expertise : 'No areas of expertise recorded for this approver.';
                        note.classList.toggle('hidden', !this.value);
                    });
                })();
                </script>
            @endif
        </form>
        @else
        <form method="POST" action="{{ route('admin.requests.approvers.add', $changeRequest) }}" class="border-t border-gray-100 pt-3">
            @csrf
            <p class="field-help font-medium">Add approver</p>
            <div class="space-y-2">
                <input type="text" name="name" required placeholder="Name" aria-label="Approver name" class="field-input">
                <input type="email" name="email" id="approverEmailInput" placeholder="Email (optional)" aria-label="Approver email" class="field-input">
                <input type="text" name="group" placeholder="Group (optional)" aria-label="Approver group" list="existingGroups" class="field-input">
                @if($changeRequest->approvers->whereNotNull('group')->isNotEmpty())
                <datalist id="existingGroups">
                    @foreach($changeRequest->approvers->whereNotNull('group')->pluck('group')->unique() as $g)
                        <option value="{{ $g }}">
                    @endforeach
                </datalist>
                @endif
                <button type="submit" id="addApproverButton" class="btn btn-primary btn-sm w-full">Add approver</button>
                <p id="addApproverHelp" class="text-xs text-gray-500">Without an email, follow up with them yourself and record their answer here.</p>
            </div>
            <script>
            (function () {
                var email = document.getElementById('approverEmailInput');
                var button = document.getElementById('addApproverButton');
                var help = document.getElementById('addApproverHelp');
                if (!email || !button || !help) return;
                function sync() {
                    var has = email.value.trim() !== '';
                    button.textContent = has ? 'Add and email' : 'Add approver';
                    help.textContent = has
                        ? 'They are emailed a link to approve straight away.'
                        : 'Without an email, follow up with them yourself and record their answer here.';
                }
                email.addEventListener('input', sync);
                sync();
            })();
            </script>
        </form>
        @endif

        {{-- Content with nobody pending but no sign-off on this copy. Asking a
             clinician is the way forward; this is the recorded exception. --}}
        @if(auth()->user()->isSuperAdmin() && !$changeRequest->approval_overridden && $pendingCount === 0 && $canOverride)
        <form method="POST" action="{{ route('admin.requests.override-approvals', $changeRequest) }}" class="border-t border-gray-100 pt-3 mt-3"
              data-confirm="This lets it be approved and go live without a clinician signing off this copy. Your name is recorded. Continue?">
            @csrf
            <button type="submit" class="text-xs text-amber-700 hover:text-amber-900 underline">Override: approve without a clinician</button>
        </form>
        @endif
    </div>
</div>

<script>
// A decision's button says what recording it will do. Choosing a "no" that
// declines the request (or returns content to the designer) also asks for a
// second click, through the inline confirm.
(function () {
    document.querySelectorAll('[data-decision-form]').forEach(function (form) {
        var select = form.querySelector('select[name="status"]');
        var button = form.querySelector('[data-decision-button]');
        var help = form.querySelector('[data-decision-help]');
        if (!select || !button || !help) return;
        function sync() {
            var rejected = select.value === 'rejected';
            button.textContent = rejected ? form.dataset.rejectLabel
                : (select.value === 'approved' ? 'Record approval' : 'Record decision');
            help.textContent = rejected ? form.dataset.rejectHelp : '';
            help.classList.toggle('hidden', !rejected);
            if (rejected && form.dataset.rejectConfirm) {
                form.dataset.confirm = form.dataset.rejectConfirm;
            } else {
                delete form.dataset.confirm;
            }
            var pending = form.querySelector('.inline-confirm');
            if (pending) { pending.remove(); button.classList.remove('hidden'); }
        }
        select.addEventListener('change', sync);
        sync();
    });
})();
</script>
