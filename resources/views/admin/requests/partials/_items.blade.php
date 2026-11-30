{{-- Line items --}}
<div class="card card-body">
    @php
        $totalItems = $changeRequest->items->count();
        $doneItems = $changeRequest->items->where('status', 'done')->count();
        $allDone = $totalItems > 0 && $doneItems === $totalItems;
        // Items can't be resolved until approvals are satisfied (or overridden).
        $canResolveItems = $changeRequest->canMovePastReferred();
        // Resolving the last open item closes the request and emails the
        // requester when anything was done, so its buttons say so and confirm.
        $openItems = $changeRequest->items->whereNotIn('status', ['done', 'not_done']);
        $lastOpenId = $changeRequest->isActive() && $openItems->count() === 1 ? $openItems->first()->id : null;
        // All turned down: nothing closes by itself, so someone has to decide.
        $allTurnedDown = $changeRequest->isActive() && $totalItems > 0
            && $changeRequest->items->where('status', 'not_done')->count() === $totalItems;
        $itemStatusColors = [
            'in_progress' => 'bg-primary',
            'done' => 'bg-emerald-500',
            'not_done' => 'bg-red-500',
        ];
    @endphp

    <div class="flex items-center justify-between mb-4">
        <h2 class="card-title">Change Items ({{ $totalItems }})</h2>
        @if($totalItems > 0)
        <div class="flex items-center space-x-3">
            <span class="text-sm text-gray-500">{{ $doneItems }} of {{ $totalItems }} {{ Str::plural('item', $totalItems) }} completed</span>
            <div class="w-24 h-2 bg-gray-200 rounded-full overflow-hidden">
                <div class="h-full rounded-full {{ $allDone ? 'bg-emerald-500' : 'bg-primary' }} transition-all" style="width: {{ round(($doneItems / $totalItems) * 100) }}%"></div>
            </div>
        </div>
        @endif
    </div>

    @if($allTurnedDown)
    <div class="mb-4 p-4 bg-amber-50 border border-amber-200 rounded-lg" id="close-request">
        <p class="text-sm font-semibold text-amber-800">Every item is marked not done</p>
        <p class="text-sm text-amber-700 mt-1">The request is still open. Close it as Done if the requester's need was met another way, or decline it with a reason. Either way, {{ $changeRequest->requester_name ?: 'the requester' }} is emailed.</p>
        <div class="mt-3 flex flex-wrap items-start gap-3">
            @if($canResolveItems)
            <form method="POST" action="{{ route('admin.requests.status', $changeRequest) }}"
                data-confirm="Mark the request done and email {{ $changeRequest->requester_name ?: 'the requester' }}?">
                @csrf @method('PATCH')
                <input type="hidden" name="status" value="done">
                <button type="submit" class="btn btn-secondary">Mark request done</button>
            </form>
            @endif
            <form method="POST" action="{{ route('admin.requests.status', $changeRequest) }}" class="flex-1 min-w-64">
                @csrf @method('PATCH')
                <input type="hidden" name="status" value="declined">
                <label for="declineReason" class="sr-only">Reason for declining</label>
                <textarea name="rejection_reason" id="declineReason" rows="2" required
                    placeholder="Why it's declined — this is emailed to the requester"
                    class="field-input mb-2">{{ old('rejection_reason') }}</textarea>
                <button type="submit" class="btn btn-danger">Decline request</button>
            </form>
        </div>
    </div>
    @endif

    <div class="space-y-4">
        @foreach($changeRequest->items as $index => $item)
        @php
            $isLastOpen = $item->id === $lastOpenId;
            // Not done on the last open item still completes the request when
            // another item was done.
            $completesOnNotDone = $isLastOpen
                && $changeRequest->items->where('id', '!=', $item->id)->where('status', 'done')->isNotEmpty();
            $doneTitle = ! $canResolveItems ? 'Approvals required before items can be marked done'
                : ($isLastOpen ? 'Complete request and email requester' : 'Done');
            $notDoneTitle = ! $canResolveItems ? 'Approvals required before items can be marked not done'
                : ($completesOnNotDone ? 'Not done, and complete request and email requester' : 'Not done');
            $borderColor = match($item->action_type) {
                'add' => 'border-green-200',
                'delete' => 'border-red-200',
                default => 'border-gray-200',
            };
        @endphp
        <div class="border {{ $borderColor }} rounded-lg p-4">
            <div class="flex items-center justify-between mb-3">
                <div class="flex items-center space-x-3">
                    <span class="flex items-center space-x-1.5">
                        <span class="w-2 h-2 rounded-full {{ $itemStatusColors[$item->status] ?? 'bg-gray-400' }}"></span>
                        <span class="text-sm font-medium text-gray-500">#{{ $index + 1 }}</span>
                    </span>
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium
                        {{ $item->action_type === 'add' ? 'bg-green-100 text-green-800' : ($item->action_type === 'delete' ? 'bg-red-100 text-red-800' : 'bg-gray-100 text-gray-700') }}">
                        {{ ucfirst($item->action_type) }}
                    </span>
                    @if($item->content_area)
                        <span class="text-sm text-gray-500">{{ $item->content_area }}</span>
                    @endif
                </div>
                <div class="flex items-center space-x-1 flex-shrink-0">
                    {{-- In Progress --}}
                    <form method="POST" action="{{ route('admin.requests.items.status', [$changeRequest, $item]) }}" class="inline">
                        @csrf @method('PATCH')
                        <input type="hidden" name="status" value="in_progress">
                        <button type="submit" title="In progress" aria-label="Item {{ $index + 1 }}: in progress"
                            class="w-7 h-7 rounded-full flex items-center justify-center transition-colors {{ $item->status === 'in_progress' ? 'bg-primary text-white' : 'bg-gray-100 text-gray-400 hover:bg-primary/10 hover:text-primary' }}">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        </button>
                    </form>
                    {{-- Done --}}
                    <form method="POST" action="{{ route('admin.requests.items.status', [$changeRequest, $item]) }}" class="inline"
                        @if($isLastOpen && $canResolveItems) data-confirm="Complete request and email requester?" @endif>
                        @csrf @method('PATCH')
                        <input type="hidden" name="status" value="done">
                        <button type="submit" title="{{ $doneTitle }}" aria-label="Item {{ $index + 1 }}: {{ $doneTitle }}" {{ $canResolveItems ? '' : 'disabled' }}
                            class="w-7 h-7 rounded-full flex items-center justify-center transition-colors {{ $item->status === 'done' ? 'bg-emerald-500 text-white' : 'bg-gray-100 text-gray-400 hover:bg-emerald-50 hover:text-emerald-600' }} {{ $canResolveItems ? '' : 'opacity-40 cursor-not-allowed' }}">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                        </button>
                    </form>
                    {{-- Not Done --}}
                    <form method="POST" action="{{ route('admin.requests.items.status', [$changeRequest, $item]) }}" class="inline"
                        @if($completesOnNotDone && $canResolveItems) data-confirm="Mark not done, complete request and email requester?" @endif>
                        @csrf @method('PATCH')
                        <input type="hidden" name="status" value="not_done">
                        <button type="submit" title="{{ $notDoneTitle }}" aria-label="Item {{ $index + 1 }}: {{ $notDoneTitle }}" {{ $canResolveItems ? '' : 'disabled' }}
                            class="w-7 h-7 rounded-full flex items-center justify-center transition-colors {{ $item->status === 'not_done' ? 'bg-red-500 text-white' : 'bg-gray-100 text-gray-400 hover:bg-red-50 hover:text-red-600' }} {{ $canResolveItems ? '' : 'opacity-40 cursor-not-allowed' }}">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </form>
                </div>
            </div>

            @if($item->action_type === 'change' && $item->current_content)
                {{-- Change: inline diff is the primary view; full updated text below for copying --}}
                <div class="space-y-2">
                    <div class="p-3 bg-gray-50 border border-gray-200 rounded-lg">
                        <p class="text-xs font-medium text-gray-500 mb-1">Requested change</p>
                        <p class="text-sm text-gray-800 whitespace-pre-wrap leading-relaxed">{!! \App\Support\WordDiff::toHtml($item->current_content, $item->description) !!}</p>
                    </div>
                    <div class="p-3 bg-green-50 border border-green-200 rounded-lg">
                        <p class="text-xs font-medium text-green-700 mb-1">Updated content</p>
                        <p class="text-sm text-gray-700 whitespace-pre-wrap">{{ $item->description }}</p>
                    </div>
                </div>
            @elseif($item->action_type === 'change')
                {{-- Legacy change with no captured current content --}}
                <div class="p-3 bg-green-50 border border-green-200 rounded-lg">
                    <p class="text-xs font-medium text-green-700 mb-1">Requested change</p>
                    <p class="text-sm text-gray-700 whitespace-pre-wrap">{{ $item->description }}</p>
                </div>
            @elseif($item->action_type === 'delete')
                {{-- Delete: show what's being removed --}}
                <div class="p-3 bg-red-50 border border-red-200 rounded-lg">
                    <p class="text-xs font-medium text-red-700 mb-1">Content to remove</p>
                    <p class="text-sm text-gray-700 whitespace-pre-wrap">{{ $item->description }}</p>
                </div>
                @if($item->current_content)
                    <p class="mt-2 text-sm text-gray-500"><span class="font-medium">Reason:</span> {{ $item->current_content }}</p>
                @endif
            @elseif($item->action_type === 'add')
                {{-- Add: show what's being added --}}
                <div class="p-3 bg-green-50 border border-green-200 rounded-lg">
                    <p class="text-xs font-medium text-green-700 mb-1">New content</p>
                    <p class="text-sm text-gray-700 whitespace-pre-wrap">{{ $item->description }}</p>
                </div>
            @else
                {{-- Fallback: plain text --}}
                <p class="text-sm text-gray-700 whitespace-pre-wrap">{{ $item->description }}</p>
            @endif

            @if($item->files->isNotEmpty())
            <div class="mt-3 pt-3 border-t border-gray-100">
                <p class="field-help font-medium">Attachments:</p>
                <div class="space-y-1">
                    @foreach($item->files as $file)
                    <div class="mb-2">
                        @if($file->purged_at)
                        <span class="flex items-center text-sm text-gray-400">
                            <svg class="w-4 h-4 mr-1 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                            </svg>
                            <span class="line-through">{{ $file->original_filename }}</span>
                            <span class="ml-1 text-xs">(removed {{ $file->purged_at->format('j M Y') }} after the request was closed)</span>
                        </span>
                        @else
                        <a href="{{ route('admin.requests.download', [$changeRequest, $file]) }}"
                           class="flex items-center text-sm font-medium text-primary hover:underline underline-offset-2">
                            <svg class="w-4 h-4 mr-1 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                            </svg>
                            {{ $file->original_filename }}
                            <span class="ml-1 text-gray-400 text-xs">({{ number_format($file->file_size / 1024, 0) }}KB)</span>
                        </a>
                        @endif
                        @if($file->title)
                            <p class="text-sm font-medium text-gray-700 ml-5">{{ $file->title }}</p>
                        @endif
                        @if($file->description)
                            <p class="text-xs text-gray-500 ml-5">{{ $file->description }}</p>
                        @endif
                    </div>
                    @endforeach
                </div>
            </div>
            @endif
        </div>
        @endforeach
    </div>
</div>
