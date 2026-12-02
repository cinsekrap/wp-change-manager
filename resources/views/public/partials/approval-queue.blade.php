@if(!empty($queue))
<div class="mt-10 text-left">
    <h3 class="card-title mb-3">
        You have {{ count($queue) }} other request{{ count($queue) !== 1 ? 's' : '' }} awaiting your approval
    </h3>
    <div class="space-y-2">
        @foreach($queue as $item)
        <a href="{{ $item['url'] }}" class="block rounded-2xl bg-white px-4 py-3 shadow-card hover:ring-1 hover:ring-primary/30">
            <div class="flex items-center justify-between">
                <div>
                    <span class="tnum text-sm font-semibold text-primary">{{ $item['reference'] }}</span>
                    <span class="text-sm text-ink-3 ml-2">{{ $item['site_name'] }}</span>
                </div>
                <svg class="w-4 h-4 text-ink-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
            </div>
            <p class="text-xs text-ink-3 mt-0.5 truncate">{{ $item['page_title'] }}</p>
        </a>
        @endforeach
    </div>
</div>
@endif
