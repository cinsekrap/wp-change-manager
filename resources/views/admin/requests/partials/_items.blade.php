{{-- Line items --}}
<div class="space-y-4">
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
    @endphp

    {{-- Progress is in the facts strip above; the list is the work. --}}
    <h2 class="sr-only">Change items ({{ $totalItems }})</h2>

    @if($allTurnedDown)
    <div class="card card-body bg-you-soft" id="close-request">
        <p class="text-sm font-semibold text-you">Every item is marked not done</p>
        <p class="text-sm text-ink-2 mt-1">The request is still open. Close it as Done if the requester's need was met another way, or decline it with a reason. Either way, {{ $changeRequest->requester_name ?: 'the requester' }} is emailed.</p>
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

    <div class="space-y-3.5">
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
            $chip = ['add' => ['chip-done', 'Add'], 'delete' => ['chip-urgent', 'Remove']][$item->action_type] ?? ['chip-wait', ucfirst($item->action_type)];
            $seg = fn (bool $on, string $tone) => 'seg-item px-2.5 py-[5px] text-xs '.($on ? 'is-on '.$tone : '');
        @endphp
        <div class="card card-body space-y-3.5 {{ in_array($item->status, ['done', 'not_done'], true) ? 'opacity-70' : '' }}" data-item="{{ $item->id }}">
            <div class="flex flex-wrap items-center gap-2.5">
                <span class="tnum text-[13px] font-semibold text-ink-3">{{ $index + 1 }}</span>
                <span class="chip {{ $chip[0] }}">{{ $chip[1] }}</span>
                <span class="flex-1 font-[650]">{{ $item->content_area }}</span>
                <div class="seg p-0.5" role="group" aria-label="Item {{ $index + 1 }} progress">
                    <form method="POST" action="{{ route('admin.requests.items.status', [$changeRequest, $item]) }}">
                        @csrf @method('PATCH')
                        <input type="hidden" name="status" value="in_progress">
                        <button type="submit" title="In progress" aria-label="Item {{ $index + 1 }}: in progress" aria-pressed="{{ $item->status === 'in_progress' ? 'true' : 'false' }}"
                            class="{{ $seg($item->status === 'in_progress', 'text-wait') }}">In progress</button>
                    </form>
                    <form method="POST" action="{{ route('admin.requests.items.status', [$changeRequest, $item]) }}"
                        @if($isLastOpen && $canResolveItems) data-confirm="Complete request and email requester?" @endif>
                        @csrf @method('PATCH')
                        <input type="hidden" name="status" value="done">
                        <button type="submit" title="{{ $doneTitle }}" aria-label="Item {{ $index + 1 }}: {{ $doneTitle }}" aria-pressed="{{ $item->status === 'done' ? 'true' : 'false' }}" {{ $canResolveItems ? '' : 'disabled' }}
                            class="{{ $seg($item->status === 'done', 'text-done') }} {{ $canResolveItems ? '' : 'opacity-40 cursor-not-allowed' }}">Done</button>
                    </form>
                    <form method="POST" action="{{ route('admin.requests.items.status', [$changeRequest, $item]) }}"
                        @if($completesOnNotDone && $canResolveItems) data-confirm="Mark not done, complete request and email requester?" @endif>
                        @csrf @method('PATCH')
                        <input type="hidden" name="status" value="not_done">
                        <button type="submit" title="{{ $notDoneTitle }}" aria-label="Item {{ $index + 1 }}: {{ $notDoneTitle }}" aria-pressed="{{ $item->status === 'not_done' ? 'true' : 'false' }}" {{ $canResolveItems ? '' : 'disabled' }}
                            class="{{ $seg($item->status === 'not_done', 'text-urgent') }} {{ $canResolveItems ? '' : 'opacity-40 cursor-not-allowed' }}">Not done</button>
                    </form>
                </div>
            </div>

            @if($item->action_type === 'change' && $item->current_content)
                {{-- What changes, marked up, beside the full new text to copy. --}}
                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="rounded-xl bg-sunk px-3.5 py-3">
                    <p class="text-xs font-semibold text-ink-3 mb-1">What changes</p>
                    <p class="text-[15px] whitespace-pre-wrap leading-relaxed">{!! \App\Support\WordDiff::toHtml($item->current_content, $item->description) !!}</p>
                </div>
                    <div class="rounded-xl bg-done-soft px-3.5 py-3">
                    <p class="text-xs font-semibold text-done mb-1">Should say</p>
                    <p class="text-[15px] whitespace-pre-wrap leading-relaxed">{{ $item->description }}</p>
                </div>
                </div>
            @elseif($item->action_type === 'change')
                {{-- Legacy change with no captured current content --}}
                <div class="rounded-xl bg-done-soft px-3.5 py-3">
                    <p class="text-xs font-semibold text-done mb-1">Requested change</p>
                    <p class="text-[15px] whitespace-pre-wrap leading-relaxed">{{ $item->description }}</p>
                </div>
            @elseif($item->action_type === 'delete')
                <div class="rounded-xl bg-urgent-soft px-3.5 py-3">
                    <p class="text-xs font-semibold text-urgent mb-1">Content to remove</p>
                    <p class="text-[15px] whitespace-pre-wrap leading-relaxed">{{ $item->description }}</p>
                </div>
                @if($item->current_content)
                    <p class="text-sm text-ink-2"><span class="font-medium">Reason:</span> {{ $item->current_content }}</p>
                @endif
            @elseif($item->action_type === 'add')
                <div class="rounded-xl bg-done-soft px-3.5 py-3">
                    <p class="text-xs font-semibold text-done mb-1">New content</p>
                    <p class="text-[15px] whitespace-pre-wrap leading-relaxed">{{ $item->description }}</p>
                </div>
            @else
                <p class="text-[15px] whitespace-pre-wrap">{{ $item->description }}</p>
            @endif

            @if($item->files->isNotEmpty())
            <div class="pt-3 border-t border-line-soft">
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
