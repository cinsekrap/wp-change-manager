{{-- Ticked off by what ACME Change can see for itself: refreshed every few seconds. --}}
@php $next = collect($steps)->search(fn ($s) => ! $s['done']); @endphp
@if($next === false)
    <div class="card card-body mb-4 border-primary/40 bg-primary/5">
        <p class="font-medium text-ink">{{ $site->name }} is set up.</p>
        <p class="text-sm text-ink-3 mt-1">Approved changes for this website now appear in its WordPress under Tools › ACME Change, and are ticked off here as editors make them.</p>
    </div>
@endif
<ol class="space-y-3">
    @foreach($steps as $i => $step)
        @php $current = $next === $i; @endphp
        <li class="card card-body flex gap-4 {{ $current ? 'ring-2 ring-primary' : '' }} {{ $step['done'] ? 'opacity-90' : '' }}">
            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-sm font-semibold {{ $step['done'] ? 'bg-primary text-white' : ($current ? 'border-2 border-primary text-primary' : 'border border-line text-ink-3') }}" aria-hidden="true">
                @if($step['done'])
                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="3"><path d="M4 10l4 4 8-8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                @else
                    {{ $i + 1 }}
                @endif
            </span>
            <div class="min-w-0 flex-1">
                <h2 class="font-semibold text-ink">
                    {{ $step['title'] }}
                    <span class="sr-only">{{ $step['done'] ? '(done)' : ($current ? '(do this next)' : '(not done yet)') }}</span>
                </h2>
                <p class="text-sm text-ink-3 mt-1">{{ $step['body'] }}</p>
                @if(! empty($step['problems']))
                    <ul class="mt-2 list-disc pl-5 text-sm text-red-600">
                        @foreach($step['problems'] as $problem)
                            <li>{{ $problem }}</li>
                        @endforeach
                    </ul>
                @endif
                @if(! empty($step['action']) && ! $step['done'])
                    <a href="{{ $step['action']['url'] }}" class="btn {{ $current ? 'btn-primary' : 'btn-secondary' }} btn-sm mt-3"
                        @if($step['action']['external']) target="_blank" rel="noopener" @endif>{{ $step['action']['label'] }}</a>
                @endif
            </div>
        </li>
    @endforeach
</ol>
