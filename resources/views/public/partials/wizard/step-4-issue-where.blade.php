{{-- Bugs and ideas, step 4: where it is, and anything that helps us see it. --}}
<div class="card card-body wizard-step hidden" data-step="10" data-panel="issue-where">
    <h2 class="text-xl font-bold text-gray-900 mb-2">Where is it?</h2>
    <p id="issueWhereIntro" class="text-sm text-gray-500 mb-6">So we can see it for ourselves.</p>

    <div class="space-y-6">
        <fieldset>
            <legend class="field-label">Where on <span class="issue-site-name"></span>? <span class="text-red-500">*</span></legend>
            <div id="issueWhereGroup" class="space-y-2 mt-1">
                <label class="flex items-center space-x-2 cursor-pointer">
                    <input type="radio" name="issue_where" value="page" class="h-4 w-4 text-primary border-gray-300">
                    <span class="text-sm text-gray-700">On a particular page</span>
                </label>
                <label class="flex items-center space-x-2 cursor-pointer">
                    <input type="radio" name="issue_where" value="site" class="h-4 w-4 text-primary border-gray-300">
                    <span class="text-sm text-gray-700">Across the whole site</span>
                </label>
            </div>
            <div id="issueUrlWrap" class="hidden mt-3">
                <label for="issueUrlInput" class="field-label">Page address</label>
                <p class="field-help">Copy it from your browser's address bar.</p>
                <input type="url" id="issueUrlInput" inputmode="url" autocomplete="off" placeholder="https://" class="field-input">
            </div>
        </fieldset>

        {{-- A bug --}}
        <div id="issueBugExtras" class="space-y-6">
            <fieldset>
                <legend class="field-label">What were you using? <span class="text-gray-500">(optional)</span></legend>
                <p id="bugDeviceHelp" class="field-help">We've filled this in from the browser you're using now. Change it if you saw the problem somewhere else, such as on your phone.</p>
                <div id="bugDevice" class="flex flex-wrap gap-x-6 gap-y-2 mt-1 mb-3">
                    @foreach (config('issues.device') as $value => $label)
                        <label class="flex items-center space-x-2 cursor-pointer">
                            <input type="radio" name="bug_device" value="{{ $value }}" class="h-4 w-4 text-primary border-gray-300">
                            <span class="text-sm text-gray-700">{{ $label }}</span>
                        </label>
                    @endforeach
                </div>
                <label for="bugBrowser" class="block text-xs font-medium text-gray-500 mb-1">Browser</label>
                <input type="text" id="bugBrowser" maxlength="100" class="field-input" placeholder="e.g. Chrome on Windows">
            </fieldset>

            <div>
                <label for="bugErrorMessage" class="field-label">Did you see an error message? <span class="text-gray-500">(optional)</span></label>
                <p class="field-help">Copy the exact words if you can.</p>
                <textarea id="bugErrorMessage" rows="2" class="field-input"></textarea>
            </div>
        </div>

        {{-- An idea --}}
        <div id="issueIdeaExtras" class="hidden">
            <label for="ideaExampleUrl" class="field-label">An example you like <span class="text-gray-500">(optional)</span></label>
            <p class="field-help">A link to another website that does this well.</p>
            <input type="url" id="ideaExampleUrl" inputmode="url" autocomplete="off" placeholder="https://" class="field-input">
        </div>

        <div>
            <span id="issueUploadLabel" class="field-label">A screenshot or video <span class="text-gray-500">(optional, but it helps most)</span></span>
            <p id="issueUploadHelp" class="field-help">A picture of what you saw saves more back-and-forth than anything else.</p>

            <div id="issueDropzone" class="border-2 border-dashed border-gray-200 rounded-lg p-6 text-center bg-white">
                <p class="text-sm text-gray-500 mb-2">Drop files here, or</p>
                <label class="btn btn-secondary cursor-pointer">
                    Choose a file
                    <input type="file" id="issueFileInput" class="sr-only" multiple
                        accept=".jpg,.jpeg,.png,.gif,.pdf,.doc,.docx,.xls,.xlsx,.pptx,.mp4,.mov,.webm,.avi">
                </label>
                <p class="text-xs text-gray-500 mt-2">Images, documents and video up to 128MB each, 5 files max.</p>
            </div>

            <div id="issueFileList" class="mt-3 space-y-2" aria-live="polite"></div>
            <p id="issueFileError" class="hidden mt-2 text-xs text-red-600"></p>
        </div>
    </div>
</div>
