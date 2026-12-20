{{-- A change to a shared need, made on every website in its group that has
     it. Done once it's been made on all of them. --}}
@php $rows = $changeRequest->groupWebsites(); $group = $changeRequest->site?->group; @endphp
<div id="group-websites" class="card card-body space-y-3 text-[13px]">
    <div>
        <p class="group-label">Websites</p>
        <p class="mt-1 text-ink-3">This need is shared{{ $group ? ' across '.$group->name : '' }}, so the change is made on each website below. WordPress ticks each one off as the change is made there, or tick it here. The request is done once every website has it.</p>
    </div>
    <ul class="space-y-2">
        @foreach($rows as $row)
        {{-- The buttons drop under the website's name when there isn't room, and a
             confirmation's message wraps inside the card: in a fixed-width column
             beside the name it ran off the edge and squeezed the name to a word a line. --}}
        <li class="flex flex-wrap items-start justify-between gap-x-3 gap-y-2">
            <div class="min-w-[8rem] flex-1">
                <div class="font-medium text-ink">{{ $row['site']?->name }}</div>
                <a href="{{ \App\Support\SafeUrl::for($row['page_url']) ?? '#' }}" target="_blank" rel="noopener" class="block truncate text-primary hover:underline">{{ parse_url($row['page_url'], PHP_URL_PATH) }}</a>
                @if($row['applied_at'])
                    <div class="text-xs text-ink-3">Done {{ $row['applied_at']->format('j M, H:i') }}</div>
                @endif
            </div>
            <div class="flex max-w-full flex-wrap items-center justify-end gap-2">
                {{-- Unticking only changes ACME Change's record: the website keeps the change. --}}
                <form method="POST" action="{{ route('admin.requests.group-websites', $changeRequest) }}"
                    @if($row['applied_at']) data-confirm="Mark {{ $row['site']?->name }} as not done yet? This only changes ACME Change's record. It doesn't undo the change on the website: do that in WordPress if it needs undoing." @endif>
                    @csrf @method('PATCH')
                    <input type="hidden" name="site_id" value="{{ $row['site']?->id }}">
                    <input type="hidden" name="action" value="{{ $row['applied_at'] ? 'not_applied' : 'applied' }}">
                    <button type="submit" class="btn btn-sm {{ $row['applied_at'] ? 'btn-secondary' : 'btn-primary' }}">{{ $row['applied_at'] ? 'Mark not done' : 'Mark done' }}</button>
                </form>
                @if(! $loop->first && ! $row['applied_at'])
                <form method="POST" action="{{ route('admin.requests.group-websites', $changeRequest) }}" data-confirm="Take {{ $row['site']?->name }} off this request? Only do this if that website doesn't need the change.">
                    @csrf @method('PATCH')
                    <input type="hidden" name="site_id" value="{{ $row['site']?->id }}">
                    <input type="hidden" name="action" value="remove">
                    <button type="submit" class="text-red-500 hover:text-red-700 px-1" aria-label="Take {{ $row['site']?->name }} off this request">&times;</button>
                </form>
                @endif
            </div>
        </li>
        @endforeach
    </ul>
</div>
