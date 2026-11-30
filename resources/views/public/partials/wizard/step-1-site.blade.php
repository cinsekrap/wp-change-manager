{{-- Step 1: Select site --}}
<div class="card card-body wizard-step" data-step="1" data-panel="site">
    <h2 id="siteHeading" class="text-xl font-bold text-gray-900 mb-2">Select a website</h2>
    <p id="siteIntro" class="text-sm text-gray-500 mb-4">Choose the website you'd like to request a change for.</p>

    <input type="hidden" id="siteSelect" value="">
    {{-- A combobox: type to filter, arrow keys to move, Enter to choose. --}}
    <div class="relative" id="siteDropdown">
        <input type="text" id="siteSearch" placeholder="Start typing to search..." autocomplete="off"
            role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="siteOptions"
            aria-labelledby="siteHeading" aria-describedby="siteIntro"
            class="field-input">
        <div id="siteOptions" role="listbox" aria-label="Websites" class="hidden absolute z-10 mt-1 w-full bg-white border border-gray-200 rounded-lg shadow-lg max-h-60 overflow-y-auto">
            @foreach($sites as $site)
            <div class="site-option px-3 py-2 cursor-pointer hover:bg-primary/10 text-sm transition-colors" role="option" aria-selected="false"
                id="site-option-{{ $site->id }}" data-value="{{ $site->id }}" data-domain="{{ $site->domain }}" data-label="{{ $site->name }} ({{ $site->domain }})">
                <span class="font-medium text-gray-900">{{ $site->name }}</span>
                <span class="text-gray-500 ml-1">{{ $site->domain }}</span>
            </div>
            @endforeach
        </div>
        <p id="siteNoMatch" class="hidden absolute z-10 mt-1 w-full bg-white border border-gray-200 rounded-lg shadow-lg px-3 py-2 text-sm text-gray-500">No websites match that.</p>
    </div>
    <p id="siteStatus" class="sr-only" role="status"></p>

</div>
