{{-- What has happened: notes, status changes, approvals and email, merged. --}}
@php
    $currentHash = $changeRequest->isContentRequest() ? $changeRequest->draftContentHash() : null;
    // The email log is for super admins; everyone else sees the row unlinked.
    $canSeeEmailLog = auth()->user()?->isSuperAdmin() ?? false;
@endphp
<div class="card card-body">
    <h2 class="card-title mb-4">Activity</h2>

    <div class="relative">
        <div class="absolute left-3.5 top-2 bottom-2 w-px bg-line"></div>

        <div class="space-y-4">
            @forelse($activities as $activity)
            <div class="relative flex items-start space-x-3 pl-1">
                @if($activity->type === 'created')
                    <div class="flex-shrink-0 w-6 h-6 rounded-full bg-done-soft flex items-center justify-center ring-4 ring-white z-10">
                        <div class="w-2 h-2 rounded-full bg-done"></div>
                    </div>
                    <div class="flex-1 min-w-0">
                        <p class="text-sm text-ink"><span class="font-medium">{{ $activity->user }}</span> submitted this request</p>
                        <p class="text-xs text-ink-3 mt-0.5">{{ $activity->date->format('d M Y H:i') }} &middot; {{ $activity->date->diffForHumans() }}</p>
                    </div>
                @elseif($activity->type === 'status')
                    <div class="flex-shrink-0 w-6 h-6 rounded-full bg-you-soft flex items-center justify-center ring-4 ring-white z-10">
                        <div class="w-2 h-2 rounded-full bg-you"></div>
                    </div>
                    <div class="flex-1 min-w-0">
                        <p class="text-sm text-ink">
                            <span class="font-medium">{{ $activity->user }}</span> changed status
                            @include('partials.status-badge', ['status' => $activity->old_status, 'requestType' => $changeRequest->request_type])
                            <span class="text-ink-3 mx-0.5">&rarr;</span>
                            @include('partials.status-badge', ['status' => $activity->new_status, 'requestType' => $changeRequest->request_type])
                        </p>
                        <p class="text-xs text-ink-3 mt-0.5">{{ $activity->date->format('d M Y H:i') }} &middot; {{ $activity->date->diffForHumans() }}</p>
                    </div>
                @elseif($activity->type === 'approval')
                    @php
                        // Asking for changes keeps the work going, so it isn't
                        // shown as a rejection; only declining ends a request.
                        $approved = $activity->approval_status === 'approved';
                        $declined = $activity->approval_status === 'declined';
                        $isContent = $changeRequest->isContentRequest();
                        $ring = $approved ? 'bg-done-soft' : ($declined ? 'bg-urgent-soft' : 'bg-you-soft');
                        $dot = $approved ? 'bg-done' : ($declined ? 'bg-urgent' : 'bg-you');
                        // Content approval is of one version of the copy, so say which.
                        $verb = match (true) {
                            $approved && $isContent && ($activity->content_hash ?? null) => $activity->content_hash === $currentHash ? 'approved this version' : 'approved an earlier version',
                            $approved => 'approved this request',
                            $declined => 'declined this request',
                            default => 'asked for changes',
                        };
                    @endphp
                    <div class="flex-shrink-0 w-6 h-6 rounded-full {{ $ring }} flex items-center justify-center ring-4 ring-white z-10">
                        <div class="w-2 h-2 rounded-full {{ $dot }}"></div>
                    </div>
                    <div class="flex-1 min-w-0">
                        <p class="text-sm text-ink">
                            <span class="font-medium">{{ $activity->user }}</span>
                            {{ $verb }}
                        </p>
                        @if($activity->notes)
                            <p class="text-xs text-ink-2 mt-0.5">{{ $activity->notes }}</p>
                        @endif
                        <p class="text-xs text-ink-3 mt-0.5">{{ $activity->date->format('d M Y H:i') }} &middot; {{ $activity->date->diffForHumans() }}@if($activity->recorded_by ?? null) &middot; recorded by {{ $activity->recorded_by }}@endif</p>
                    </div>
                @elseif($activity->type === 'override')
                    <div class="flex-shrink-0 w-6 h-6 rounded-full bg-you-soft flex items-center justify-center ring-4 ring-white z-10">
                        <div class="w-2 h-2 rounded-full bg-you"></div>
                    </div>
                    <div class="flex-1 min-w-0">
                        <p class="text-sm text-ink"><span class="font-medium">{{ $activity->user }}</span> overrode the approval gate</p>
                        <p class="text-xs text-ink-3 mt-0.5">{{ $activity->date->format('d M Y H:i') }} &middot; {{ $activity->date->diffForHumans() }}</p>
                    </div>
                @elseif($activity->type === 'email')
                    <div class="flex-shrink-0 w-6 h-6 rounded-full bg-wait-soft flex items-center justify-center ring-4 ring-white z-10">
                        <svg class="w-3 h-3 text-wait" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                    </div>
                    <div class="flex-1 min-w-0">
                        <p class="text-sm text-ink">
                            @if($canSeeEmailLog && ($activity->id ?? null))
                                <a href="{{ route('admin.settings.email-log.show', $activity->id) }}" target="_blank"
                                   class="font-medium text-primary underline decoration-primary/30 underline-offset-2 hover:decoration-current">{{ $activity->subject }}</a>
                            @else
                                <span class="font-medium">{{ $activity->subject }}</span>
                            @endif
                            <span class="text-ink-3">&rarr;</span> {{ $activity->recipient }}
                            @if($activity->status === 'failed')
                                <span class="text-xs text-urgent font-medium ml-1">Failed</span>
                            @endif
                        </p>
                        <p class="text-xs text-ink-3 mt-0.5">{{ $activity->date->format('d M Y H:i') }} &middot; {{ $activity->date->diffForHumans() }}</p>
                    </div>
                @elseif($activity->type === 'note')
                    <div class="flex-shrink-0 w-6 h-6 rounded-full bg-sunk flex items-center justify-center ring-4 ring-white z-10">
                        <div class="w-2 h-2 rounded-full bg-ink-3"></div>
                    </div>
                    <div class="flex-1 min-w-0">
                        <p class="text-sm text-ink">{{ $activity->note }}</p>
                        <p class="text-xs text-ink-3 mt-0.5"><span class="font-medium">{{ $activity->user }}</span> &middot; {{ $activity->date->format('d M Y H:i') }} &middot; {{ $activity->date->diffForHumans() }}</p>
                    </div>
                @endif
            </div>
            @empty
            <p class="text-sm text-ink-3 pl-1">No activity recorded.</p>
            @endforelse
        </div>
    </div>

</div>
