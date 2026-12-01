{{-- Bugs and ideas, step 3: what's wrong, or what the idea is. The two share a
     panel; the kind chosen at step 2 decides which questions show. --}}
<div class="card card-body wizard-step hidden" data-step="9" data-panel="issue">
    <h2 id="issueHeading" class="text-xl font-bold text-gray-900 mb-2">Tell us what's wrong</h2>
    <p id="issueIntro" class="text-sm text-gray-500 mb-6">The more we know about what happened, the quicker we can find it.</p>

    <div class="space-y-6">
        <div>
            <label for="issueSummary" id="issueSummaryLabel" class="field-label">What's wrong, in a sentence? <span class="text-red-500">*</span></label>
            <p class="field-help">This becomes the title we use for it.</p>
            <input type="text" id="issueSummary" maxlength="200" class="field-input"
                placeholder="e.g. The referral form goes blank when I press Submit">
        </div>

        {{-- A bug --}}
        <div id="issueBugFields" class="space-y-6">
            <div>
                <label for="bugWhatHappened" class="field-label">What did you do, and what happened? <span class="text-red-500">*</span></label>
                <p class="field-help">Step by step, if you can. For example: I filled in the referral form, pressed Submit, and the page went blank.</p>
                <textarea id="bugWhatHappened" rows="4" class="field-input"></textarea>
            </div>

            <div>
                <label for="bugExpected" class="field-label">What should have happened? <span class="text-red-500">*</span></label>
                <p class="field-help">It may seem obvious, but it often tells us where the problem is.</p>
                <textarea id="bugExpected" rows="2" class="field-input"
                    placeholder="e.g. A page saying the referral had been sent"></textarea>
            </div>

            <fieldset>
                <legend class="field-label">Does it happen every time? <span class="text-red-500">*</span></legend>
                <div id="bugFrequency" class="flex flex-wrap gap-x-6 gap-y-2 mt-1">
                    @foreach (config('issues.frequency') as $value => $label)
                        <label class="flex items-center space-x-2 cursor-pointer">
                            <input type="radio" name="bug_frequency" value="{{ $value }}" class="h-4 w-4 text-primary border-gray-300">
                            <span class="text-sm text-gray-700">{{ $label }}</span>
                        </label>
                    @endforeach
                </div>
            </fieldset>

            <fieldset>
                <legend class="field-label">Who does it affect? <span class="text-red-500">*</span></legend>
                <div id="bugAffects" class="flex flex-wrap gap-x-6 gap-y-2 mt-1">
                    @foreach (config('issues.affects') as $value => $label)
                        <label class="flex items-center space-x-2 cursor-pointer">
                            <input type="radio" name="bug_affects" value="{{ $value }}" class="h-4 w-4 text-primary border-gray-300">
                            <span class="text-sm text-gray-700">{{ $label }}</span>
                        </label>
                    @endforeach
                </div>
            </fieldset>
        </div>

        {{-- An idea --}}
        <div id="issueIdeaFields" class="hidden space-y-6">
            <div>
                <label for="ideaProblem" class="field-label">What problem would it solve? <span class="text-red-500">*</span></label>
                <p class="field-help">Tell us the need rather than the solution: "families can't find clinic times on their phone" helps us more than "add a calendar".</p>
                <textarea id="ideaProblem" rows="4" class="field-input"></textarea>
            </div>

            <div>
                <span id="ideaAudienceLabel" class="field-label">Who would use it? <span class="text-red-500">*</span></span>
                <div id="ideaAudience" class="flex flex-wrap gap-2 mt-1" role="group" aria-labelledby="ideaAudienceLabel">
                    @foreach (config('issues.audience') as $value => $label)
                        <label class="cursor-pointer">
                            <input type="checkbox" class="sr-only peer idea-audience" value="{{ $value }}">
                            <span class="audience-chip inline-block text-sm px-4 py-2 rounded-full bg-gray-100 text-gray-700 peer-focus-visible:ring-2 peer-focus-visible:ring-primary peer-focus-visible:ring-offset-2">{{ $label }}</span>
                        </label>
                    @endforeach
                </div>
            </div>

            <div>
                <label for="ideaWorkaround" class="field-label">How do people manage today? <span class="text-gray-500">(optional)</span></label>
                <p class="field-help">The workaround tells us how much it matters.</p>
                <textarea id="ideaWorkaround" rows="2" class="field-input"></textarea>
            </div>

            <div>
                <label for="ideaDriver" class="field-label">What's driving it? <span class="text-gray-500">(optional)</span></label>
                <p class="field-help">A campaign, a service change or a deadline, for example.</p>
                <input type="text" id="ideaDriver" class="field-input">
            </div>
        </div>
    </div>
</div>
