{{-- Navigation buttons --}}
<div class="flex flex-col-reverse sm:flex-row sm:justify-between gap-3 mt-6">
    <button type="button" id="prevBtn" class="btn btn-secondary hidden">
        &larr; Back
    </button>
    <div class="sm:ml-auto" id="navButtonGroup">
        <div class="flex flex-col-reverse sm:flex-row gap-3">
            {{-- Shown after "Edit" on the review step, so one fix doesn't mean clicking Next through everything again. --}}
            <button type="button" id="reviewBtn" class="btn btn-secondary hidden w-full sm:w-auto">
                Back to review
            </button>
            {{-- Next stays enabled: clicking it says what's missing rather than greying out silently. --}}
            <button type="button" id="nextBtn" class="btn btn-primary w-full sm:w-auto">
                Next &rarr;
            </button>
            <button type="button" id="submitBtn" class="btn btn-primary hidden w-full sm:w-auto">
                Submit request
            </button>
        </div>
    </div>
</div>

{{-- Announces what's stopping the wizard moving on; the inline messages say it visibly. --}}
<p id="wizardAnnounce" class="sr-only" role="status" aria-live="polite"></p>

{{-- Governance acknowledgement, shown when leaving step 2 on the change lane. New
     content has no gate: its brief already asks whether something similar exists. --}}
<div id="governanceGate" class="hidden mt-4 p-4 bg-white border border-gray-200 border-l-4 border-l-primary rounded-lg">
    <h3 class="text-sm font-semibold text-gray-900">Before you continue</h3>
    <p class="mt-1 text-sm text-gray-600">Website changes are a managed process. Every request is reviewed and approved before anything goes live, so it's important your request is accurate.</p>

    {{-- The page being confirmed, so nobody ticks "this is the right page" blind. --}}
    <div id="govPage" class="mt-3 p-3 bg-gray-50 border border-gray-200 rounded-lg">
        <p class="text-xs text-gray-500">The page you chose</p>
        <p id="govPageTitle" class="text-sm font-semibold text-gray-900 break-words"></p>
        <a id="govPageLink" href="#" target="_blank" rel="noopener noreferrer" class="text-sm text-primary underline decoration-primary/30 underline-offset-2 hover:decoration-current">Open the page in a new tab</a>
    </div>

    <div id="govExistingChecks" class="mt-3 space-y-2">
        <label class="flex items-start space-x-2 cursor-pointer">
            <input type="checkbox" class="gov-check mt-0.5 h-4 w-4 text-primary border-gray-300 rounded accent-primary">
            <span class="text-sm text-gray-700">This is the page I want to change. If it wasn't in the list, I pasted its address rather than picking another page.</span>
        </label>
        <label class="flex items-start space-x-2 cursor-pointer">
            <input type="checkbox" class="gov-check mt-0.5 h-4 w-4 text-primary border-gray-300 rounded accent-primary">
            <span class="text-sm text-gray-700">I'm asking for changes to this existing page, not for new content. <span class="text-gray-500">(Need something new? Go back and choose &ldquo;Something new&rdquo;.)</span></span>
        </label>
    </div>

    <div class="mt-4 flex flex-col-reverse sm:flex-row sm:justify-between gap-3">
        <button type="button" id="govBack" class="btn btn-secondary">
            &larr; Back to page
        </button>
        <button type="button" id="govContinue" class="btn btn-primary" disabled>
            Continue &rarr;
        </button>
    </div>
</div>

{{-- Reading age warning (shown when advancing past step 3 with high reading age) --}}
<div id="readingAgeWarning" class="hidden mt-4 p-4 bg-amber-50 border border-amber-200 rounded-lg">
    <div class="flex gap-3">
        <svg class="w-5 h-5 text-amber-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
        <div class="flex-1">
            {{-- High absolute reading age --}}
            <div id="readingAgeHighSection" class="hidden">
                <p class="text-sm font-medium text-amber-800">Reading age is high on the following fields:</p>
                <ul id="readingAgeWarningList" class="mt-1 text-sm text-amber-700 list-disc list-inside"></ul>
                <p class="mt-2 text-xs text-amber-600">Consider simplifying the language so it can be understood by a wider audience. You can use the <a href="https://readability.ncldata.dev/" target="_blank" rel="noopener noreferrer" class="underline font-medium text-amber-700 hover:text-amber-900">NHS Medical Document Readability Tool</a> to work on your text.</p>
            </div>
            {{-- Reading age increased by the change --}}
            <div id="readingAgeIncreaseSection" class="hidden">
                <p class="text-sm font-medium text-amber-800">Your changes increase the reading age:</p>
                <ul id="readingAgeIncreaseList" class="mt-1 text-sm text-amber-700 list-disc list-inside"></ul>
                <p class="mt-2 text-xs text-amber-600">Are you sure these changes are needed? Rewording to sound more formal often raises the reading age without changing the meaning &mdash; which makes the content harder for people to understand.</p>
            </div>
            <div class="mt-3 text-right">
                <button type="button" id="readingAgeSubmitAnyway" class="btn btn-sm border border-amber-300 bg-white text-amber-800 hover:bg-amber-100">Continue anyway &rarr;</button>
            </div>
        </div>
    </div>
</div>
