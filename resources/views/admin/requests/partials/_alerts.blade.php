@if($changeRequest->isFromDriftCheck())
    @php
        $driftFindings = $changeRequest->driftFindings()->with('sharedPage.group')->get();
        $driftGroup = $driftFindings->first()?->sharedPage?->group;
        $driftSections = $driftFindings->pluck('section')->unique()->values();
        $driftOpen = ! in_array($changeRequest->status, \App\Models\ChangeRequest::TERMINAL_STATUSES, true);
    @endphp
    {{-- A request nobody asked for: say where it came from and what to do with it. --}}
    <div class="mb-6 p-4 bg-wait-soft rounded-xl flex items-start space-x-3" data-drift-banner>
        <svg class="w-6 h-6 text-wait flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
        </svg>
        <div class="min-w-0">
            <p class="text-sm font-semibold text-wait">Opened by the drift check: this need says different things on different websites</p>
            <p class="text-sm text-wait mt-1">
                Nobody asked for this. The weekly check found that
                @if($driftSections->isNotEmpty())
                    <strong>{{ $driftSections->implode(', ', ' and ') }}</strong>
                @else
                    a shared section
                @endif
                @if($driftGroup) isn't the same on every {{ $driftGroup->name }} website @else isn't the same on every website in its group @endif
                that has <strong>{{ $changeRequest->page_title }}</strong>. The changes below copy the most common wording, and the first note shows what each website says now.
            </p>
            @if($driftOpen)
            <ul class="text-sm text-wait mt-2 list-disc pl-5 space-y-0.5">
                @if($changeRequest->isPreApprovedByDriftCheck())
                    <li><strong>No approval needed:</strong> that wording is already live, and approved, on the other websites. It's ready to make: on a website with the WordPress plugin, it's waiting in Tools › ACME Change.</li>
                @elseif($changeRequest->approvers->isNotEmpty())
                    <li><strong>It's gone for approval</strong> because the wording was edited, so it's no longer the wording already live elsewhere.</li>
                @else
                    <li><strong>It needs approval:</strong> the wording was edited, so it's no longer the wording already live elsewhere. Send it for approval as usual.</li>
                @endif
                <li>If another website's version is the right one, decline this and raise a change request for the other websites; it goes through approval as usual.</li>
                <li>If the websites are meant to differ, decline this and mark the difference as intended
                    @if($driftGroup)
                        on <a href="{{ route('admin.site-groups.show', $driftGroup) }}#differences" class="font-semibold underline">the {{ $driftGroup->name }} group's page</a>,
                    @endif
                    so it isn't reported again.</li>
            </ul>
            @endif
        </div>
    </div>
@endif
@if($changeRequest->status === 'requested')
    @php
        $allPassed = collect($changeRequest->check_answers ?? [])->every(fn($a) => !empty($a['pass']));
        $siteRequiresApproval = $changeRequest->site?->requires_approval ?? false;
    @endphp
    @if(!$allPassed)
        <div class="mb-6 p-4 bg-you-soft rounded-xl flex items-start space-x-3">
            <svg class="w-6 h-6 text-you flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M10.29 3.86l-8.58 14.86A1 1 0 002.56 20h18.88a1 1 0 00.85-1.28L13.71 3.86a1 1 0 00-1.42 0z"/>
            </svg>
            <div>
                <p class="text-sm font-semibold text-you">Pre-submission checks did not all pass</p>
                <p class="text-sm text-you mt-1">This request has not been automatically sent for approval. Review the pre-submission checks below and decide whether to send for approval or decline.</p>
            </div>
        </div>
    @elseif($siteRequiresApproval)
        <div class="mb-6 p-4 bg-wait-soft rounded-xl flex items-start space-x-3">
            <svg class="w-6 h-6 text-wait flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
            </svg>
            <div>
                <p class="text-sm font-semibold text-wait">This site requires manual approval for all requests</p>
                <p class="text-sm text-wait mt-1">Review the request and send for approval when ready, or decline if not appropriate.</p>
            </div>
        </div>
    @endif
@endif
