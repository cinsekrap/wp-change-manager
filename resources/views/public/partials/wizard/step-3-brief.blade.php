{{-- Content lane, step 3: the brief. Replaces "what changes do you need?" for new content. --}}
<div class="card card-body wizard-step hidden" data-step="7" data-panel="brief">
    <h2 class="text-[22px] font-[680] tracking-[-0.015em] text-ink mb-2">Tell us about the content</h2>
    <p class="text-sm text-ink-3 mb-6">You don't need to write it — that's our job. We need to understand what it's for.</p>

    <div class="space-y-6">

        <div>
            <label for="briefAchieve" class="field-label">What is this trying to achieve? <span class="text-urgent">*</span></label>
            <p class="field-help">What should be different once it's published? If nothing would change, it might not need to exist.</p>
            <textarea id="briefAchieve" rows="3" placeholder="e.g. People referred to us keep ringing to ask what happens at the first appointment..."
                class="field-input"></textarea>
        </div>

        <div>
            <span id="briefAudienceLabel" class="field-label">Who is it for? <span class="text-urgent">*</span></span>
            <p class="field-help">Pick everyone it genuinely has to serve — this usually changes how it's written.</p>
            <div id="briefAudience" class="flex flex-wrap gap-2" role="group" aria-labelledby="briefAudienceLabel">
                @foreach (config('content-audiences') as $value => $label)
                    <label class="cursor-pointer">
                        <input type="checkbox" class="sr-only peer brief-audience" value="{{ $value }}">
                        <span class="audience-chip inline-block text-sm px-4 py-2 rounded-full bg-sunk text-ink-2 peer-focus-visible:ring-2 peer-focus-visible:ring-primary peer-focus-visible:ring-offset-2">{{ $label }}</span>
                    </label>
                @endforeach
            </div>
        </div>

        <div>
            <label for="briefKnowOrDo" class="field-label">What do you want them to know, or do? <span class="text-urgent">*</span></label>
            <p class="field-help">The one or two things that matter most. We'll build the content around them.</p>
            <textarea id="briefKnowOrDo" rows="2"
                class="field-input"></textarea>
        </div>

        <div>
            <label for="briefMeasure" class="field-label">How will we know it worked? <span class="text-ink-3">(optional)</span></label>
            <p class="field-help">Even a rough measure helps us write to a purpose — and tells us later whether it landed.</p>
            <input type="text" id="briefMeasure" placeholder="e.g. Fewer &quot;what happens next&quot; calls to the single point of access"
                class="field-input">
        </div>

        <div class="p-4 bg-sunk rounded-lg">
            <span id="briefExistsLabel" class="field-label">Does something like this already exist? <span class="text-urgent">*</span></span>
            <p class="text-xs text-ink-3 mb-3">On any of our sites, or as a leaflet or document. We'd rather improve one thing than publish a second version of it.</p>
            <div id="briefExistsGroup" class="flex flex-wrap gap-5 mb-3" role="radiogroup" aria-labelledby="briefExistsLabel">
                @foreach (['yes' => 'Yes, something similar', 'no' => 'No', 'not_sure' => 'Not sure'] as $value => $label)
                    <label class="flex items-center space-x-2 cursor-pointer">
                        <input type="radio" name="brief_exists" value="{{ $value }}" class="h-4 w-4 text-primary border-line">
                        <span class="text-sm text-ink-2">{{ $label }}</span>
                    </label>
                @endforeach
            </div>
            <div id="briefDuplicateMatches" class="hidden mb-3 p-3 bg-white border border-line rounded-lg">
                <p class="text-xs font-semibold text-ink-2 mb-2">Already on our list — is one of these what you mean?</p>
                <div id="briefDuplicateList" class="space-y-1"></div>
            </div>
            <div id="briefExistsDetailWrap" class="hidden">
                <label for="briefExistsDetail" class="field-label">Where is it?</label>
                <input type="text" id="briefExistsDetail" placeholder="A link or a description is fine."
                    class="field-input bg-white">
            </div>
        </div>

        {{-- One uploader doing both jobs: evidence for "it already exists", and
             anything else worth reading first. The prompt changes with the answer above. --}}
        {{-- Switched off under Configuration › File uploads: hidden, not removed, so the form's script still finds it. --}}
        <div @unless(\App\Support\UploadRules::allowsUploads('brief')) class="hidden" @endunless>
            <span class="field-label">Anything we should read first? <span class="text-ink-3">(optional)</span></span>
            <p id="briefUploadHelp" class="field-help">Draft wording, a service spec, or the leaflet you're replacing.</p>

            <div id="briefDropzone" class="border-2 border-dashed border-line rounded-lg p-6 text-center bg-white">
                <p class="text-sm text-ink-3 mb-2">Drop files here, or</p>
                <label class="btn btn-secondary cursor-pointer">
                    Choose a file
                    <input type="file" id="briefFileInput" class="sr-only" multiple
                        accept="{{ \App\Support\UploadRules::accept('brief') }}">
                </label>
                <p class="text-xs text-ink-3 mt-2">{{ \App\Support\UploadRules::summary('brief') }}, 5 files max.</p>
            </div>

            <div id="briefFileList" class="mt-3 space-y-2" aria-live="polite"></div>
            <p id="briefFileError" class="hidden mt-2 text-xs text-urgent"></p>
        </div>

    </div>
</div>
