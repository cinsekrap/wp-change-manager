{{-- What has happened: notes, status changes, approvals and email, merged. --}}
@php
    $currentHash = $changeRequest->isContentRequest() ? $changeRequest->draftContentHash() : null;
    // The email log is for super admins; everyone else sees the row unlinked.
    $canSeeEmailLog = auth()->user()?->isSuperAdmin() ?? false;
@endphp
<div class="card card-body">
    <h2 class="card-title mb-4">Activity</h2>

    <div class="relative">
        <div class="absolute left-3.5 top-2 bottom-2 w-px bg-gray-200"></div>

        <div class="space-y-4">
            @forelse($activities as $activity)
            <div class="relative flex items-start space-x-3 pl-1">
                @if($activity->type === 'created')
                    <div class="flex-shrink-0 w-6 h-6 rounded-full bg-primary/20 flex items-center justify-center ring-4 ring-white z-10">
                        <div class="w-2 h-2 rounded-full bg-primary"></div>
                    </div>
                    <div class="flex-1 min-w-0">
                        <p class="text-sm text-gray-700"><span class="font-medium">{{ $activity->user }}</span> submitted this request</p>
                        <p class="text-xs text-gray-400 mt-0.5">{{ $activity->date->format('d M Y H:i') }} &middot; {{ $activity->date->diffForHumans() }}</p>
                    </div>
                @elseif($activity->type === 'status')
                    <div class="flex-shrink-0 w-6 h-6 rounded-full bg-amber-100 flex items-center justify-center ring-4 ring-white z-10">
                        <div class="w-2 h-2 rounded-full bg-amber-500"></div>
                    </div>
                    <div class="flex-1 min-w-0">
                        <p class="text-sm text-gray-700">
                            <span class="font-medium">{{ $activity->user }}</span> changed status
                            @include('partials.status-badge', ['status' => $activity->old_status, 'requestType' => $changeRequest->request_type])
                            <span class="text-gray-400 mx-0.5">&rarr;</span>
                            @include('partials.status-badge', ['status' => $activity->new_status, 'requestType' => $changeRequest->request_type])
                        </p>
                        <p class="text-xs text-gray-400 mt-0.5">{{ $activity->date->format('d M Y H:i') }} &middot; {{ $activity->date->diffForHumans() }}</p>
                    </div>
                @elseif($activity->type === 'approval')
                    @php
                        // A clinician who says no to content has asked for changes:
                        // the work goes on, so it isn't shown as a rejection.
                        $approved = $activity->approval_status === 'approved';
                        $isContent = $changeRequest->isContentRequest();
                        $ring = $approved ? 'bg-green-100' : ($isContent ? 'bg-amber-100' : 'bg-red-100');
                        $dot = $approved ? 'bg-green-500' : ($isContent ? 'bg-amber-500' : 'bg-red-500');
                        // Content approval is of one version of the copy, so say which.
                        $verb = match (true) {
                            $approved && $isContent && ($activity->content_hash ?? null) => $activity->content_hash === $currentHash ? 'approved this version' : 'approved an earlier version',
                            $approved => 'approved this request',
                            $isContent => 'asked for changes',
                            default => 'rejected this request',
                        };
                    @endphp
                    <div class="flex-shrink-0 w-6 h-6 rounded-full {{ $ring }} flex items-center justify-center ring-4 ring-white z-10">
                        <div class="w-2 h-2 rounded-full {{ $dot }}"></div>
                    </div>
                    <div class="flex-1 min-w-0">
                        <p class="text-sm text-gray-700">
                            <span class="font-medium">{{ $activity->user }}</span>
                            {{ $verb }}
                        </p>
                        @if($activity->notes)
                            <p class="text-xs text-gray-500 mt-0.5">{{ $activity->notes }}</p>
                        @endif
                        <p class="text-xs text-gray-400 mt-0.5">{{ $activity->date->format('d M Y H:i') }} &middot; {{ $activity->date->diffForHumans() }}@if($activity->recorded_by ?? null) &middot; recorded by {{ $activity->recorded_by }}@endif</p>
                    </div>
                @elseif($activity->type === 'override')
                    <div class="flex-shrink-0 w-6 h-6 rounded-full bg-amber-100 flex items-center justify-center ring-4 ring-white z-10">
                        <div class="w-2 h-2 rounded-full bg-amber-500"></div>
                    </div>
                    <div class="flex-1 min-w-0">
                        <p class="text-sm text-gray-700"><span class="font-medium">{{ $activity->user }}</span> overrode the approval gate</p>
                        <p class="text-xs text-gray-400 mt-0.5">{{ $activity->date->format('d M Y H:i') }} &middot; {{ $activity->date->diffForHumans() }}</p>
                    </div>
                @elseif($activity->type === 'email')
                    <div class="flex-shrink-0 w-6 h-6 rounded-full bg-blue-100 flex items-center justify-center ring-4 ring-white z-10">
                        <svg class="w-3 h-3 text-blue-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                    </div>
                    <div class="flex-1 min-w-0">
                        <p class="text-sm text-gray-700">
                            @if($canSeeEmailLog && ($activity->id ?? null))
                                <a href="{{ route('admin.settings.email-log.show', $activity->id) }}" target="_blank"
                                   class="font-medium text-primary underline decoration-primary/30 underline-offset-2 hover:decoration-current">{{ $activity->subject }}</a>
                            @else
                                <span class="font-medium">{{ $activity->subject }}</span>
                            @endif
                            <span class="text-gray-400">&rarr;</span> {{ $activity->recipient }}
                            @if($activity->status === 'failed')
                                <span class="text-xs text-red-500 font-medium ml-1">Failed</span>
                            @endif
                        </p>
                        <p class="text-xs text-gray-400 mt-0.5">{{ $activity->date->format('d M Y H:i') }} &middot; {{ $activity->date->diffForHumans() }}</p>
                    </div>
                @elseif($activity->type === 'note')
                    <div class="flex-shrink-0 w-6 h-6 rounded-full bg-gray-100 flex items-center justify-center ring-4 ring-white z-10">
                        <div class="w-2 h-2 rounded-full bg-gray-400"></div>
                    </div>
                    <div class="flex-1 min-w-0">
                        <p class="text-sm text-gray-700">{{ $activity->note }}</p>
                        <p class="text-xs text-gray-400 mt-0.5"><span class="font-medium">{{ $activity->user }}</span> &middot; {{ $activity->date->format('d M Y H:i') }} &middot; {{ $activity->date->diffForHumans() }}</p>
                    </div>
                @endif
            </div>
            @empty
            <p class="text-sm text-gray-400 pl-1">No activity recorded.</p>
            @endforelse
        </div>
    </div>

</div>
