{{-- Where you are, as six named steps. The names follow the lane picked at
     step 2; the script relabels them. --}}
<nav class="mb-6" aria-label="Progress">
    <p class="sr-only"><span id="stepLabel">Step 1 of 6</span>: <span id="stepTitle">Select site</span></p>
    <ol class="flex flex-wrap gap-1 sm:gap-1.5" aria-hidden="true">
        @foreach(['Select site', "What you're working on", 'Describe changes', 'Check questions', 'Your details', 'Review & submit'] as $i => $title)
        <li data-step-chip="{{ $i + 1 }}" data-state="{{ $i === 0 ? 'now' : 'next' }}"
            class="group inline-flex items-center gap-1.5 rounded-full bg-white py-1 pl-1 pr-1 sm:pr-3 data-[state=now]:pr-3 text-[13px] font-[550] text-ink-3 shadow-card
                   data-[state=now]:bg-ink data-[state=now]:text-white data-[state=now]:shadow-none
                   data-[state=done]:bg-done-soft data-[state=done]:text-done data-[state=done]:shadow-none">
            <span class="grid size-5 place-items-center rounded-full bg-sunk text-[11px] tnum group-data-[state=now]:bg-white/20 group-data-[state=done]:bg-white/70">{{ $i + 1 }}</span>
            <span data-step-chip-title class="hidden sm:inline group-data-[state=now]:inline">{{ $title }}</span>
        </li>
        @endforeach
    </ol>
    {{-- Kept for the script, which still sets its width. --}}
    <div id="progressBar" hidden></div>
</nav>
