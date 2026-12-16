{{-- Step 2: which lane, and for a change, which page. --}}
<div class="card card-body wizard-step hidden" data-step="2" data-panel="page">

    <div class="flex items-center gap-2 mb-5 pb-4 border-b border-line-soft">
        <span class="text-sm text-ink-3">Site</span>
        <span id="step2SiteChip" class="inline-flex items-center gap-2 bg-sunk px-3 py-1 rounded-full text-sm font-semibold text-ink-2"></span>
        <button type="button" id="step2ChangeSite" class="text-sm text-primary underline">Change</button>
    </div>

    <h2 class="text-[22px] font-[680] tracking-[-0.015em] text-ink mb-4">What do you need?</h2>

    {{-- Each option is worded so that something wrong on a page reads as a page
         fix, never as something broken: a broken report skips approval. --}}
    <div class="grid grid-cols-1 gap-3 mb-6">
        <label class="lane-option flex items-center gap-4 p-5 border border-line rounded-2xl bg-white cursor-pointer transition-colors hover:border-primary/40 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-primary has-[:focus-visible]:ring-offset-2" data-lane="change">
            <input type="radio" name="wizard_lane" value="change" class="sr-only">
            <span class="type-icon type-change size-11 shrink-0 rounded-xl"><svg class="size-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7" d="M11 4H4a2 2 0 00-2 2v14a2 2 0 002 2h14a2 2 0 002-2v-7"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7" d="M18.5 2.5a2.12 2.12 0 013 3L12 15l-4 1 1-4z"/></svg></span>
            <span class="min-w-0">
            <span class="block text-[17px] font-[650] text-ink lane-title mb-0.5">Fix or update a page</span>
            <span class="block text-sm text-ink-3">Something on a page is wrong, out of date or missing: a phone number, opening times, wording, a link or a picture.</span>
            </span>
        </label>

        <label class="lane-option flex items-center gap-4 p-5 border border-line rounded-2xl bg-white cursor-pointer transition-colors hover:border-primary/40 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-primary has-[:focus-visible]:ring-offset-2" data-lane="content">
            <input type="radio" name="wizard_lane" value="content" class="sr-only">
            <span class="type-icon type-content size-11 shrink-0 rounded-xl"><svg class="size-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7" d="M12 5v14M5 12h14"/></svg></span>
            <span class="min-w-0">
            <span class="block text-[17px] font-[650] text-ink lane-title mb-0.5">Add something new</span>
            <span id="laneContentDesc" class="block text-sm text-ink-3">A page or content that doesn't exist yet, for this website or to be used across several.</span>
            </span>
        </label>

        {{-- Only for a site with a blog. --}}
        <label id="laneBlogCard" class="lane-option hidden flex items-center gap-4 p-5 border border-line rounded-2xl bg-white cursor-pointer transition-colors hover:border-primary/40 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-primary has-[:focus-visible]:ring-offset-2" data-lane="blog">
            <input type="radio" name="wizard_lane" value="blog" class="sr-only">
            <span class="type-icon type-content size-11 shrink-0 rounded-xl"><svg class="size-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7" d="M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z"/></svg></span>
            <span class="min-w-0">
            <span class="block text-[17px] font-[650] text-ink lane-title mb-0.5">Submit a blog post</span>
            <span class="block text-sm text-ink-3">You've written a post for this website's blog.</span>
            </span>
        </label>

        <label class="lane-option flex items-center gap-4 p-5 border border-line rounded-2xl bg-white cursor-pointer transition-colors hover:border-primary/40 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-primary has-[:focus-visible]:ring-offset-2" data-lane="issue">
            <input type="radio" name="wizard_lane" value="issue" class="sr-only">
            <span class="type-icon type-bug size-11 shrink-0 rounded-xl"><svg class="size-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7" d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg></span>
            <span class="min-w-0">
            <span class="block text-[17px] font-[650] text-ink lane-title mb-0.5">Report something that's broken</span>
            <span class="block text-sm text-ink-3">A form won't send, a page won't load, or a button or search doesn't work.</span>
            </span>
        </label>

        {{-- Ideas are rarer than the three above, so they get a quiet line rather than a card. --}}
        <label class="lane-option-quiet flex items-center gap-2 px-5 py-3 border border-transparent rounded-2xl cursor-pointer text-sm text-ink-3 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-primary has-[:focus-visible]:ring-offset-2" data-lane="idea">
            <input type="radio" name="wizard_lane" value="idea" class="sr-only">
            <span>Have an idea to make the website better? <span class="lane-title text-primary underline decoration-primary/30 underline-offset-2">Suggest an improvement</span></span>
        </label>
    </div>

    {{-- Something broken: one question first, because wrong information on a
         page is a page fix that has to go through approval. --}}
    <div id="brokenCheck" class="hidden mb-6">
        <p id="brokenCheckLabel" class="field-label">Is it the information on the page that's wrong, like the words, a number or a picture? <span class="text-urgent">*</span></p>
        <div id="brokenCheckGroup" class="grid grid-cols-1 gap-3 mt-2" role="radiogroup" aria-labelledby="brokenCheckLabel">
            <label class="broken-check-option flex items-start gap-3 p-4 border border-line rounded-2xl bg-white cursor-pointer transition-colors hover:border-primary/40">
                <input type="radio" name="broken_check" value="content" class="mt-1 h-4 w-4 text-primary border-line">
                <span>
                    <span class="block text-sm font-semibold text-ink">Yes, so it's a page fix</span>
                    <span class="block text-xs text-ink-3 mt-1">We'll take you to choose the page.</span>
                </span>
            </label>
            <label class="broken-check-option flex items-start gap-3 p-4 border border-line rounded-2xl bg-white cursor-pointer transition-colors hover:border-primary/40">
                <input type="radio" name="broken_check" value="fault" class="mt-1 h-4 w-4 text-primary border-line">
                <span>
                    <span class="block text-sm font-semibold text-ink">No, something doesn't work</span>
                    <span class="block text-xs text-ink-3 mt-1">A form, button, search or page that isn't working as it should.</span>
                </span>
            </label>
        </div>
    </div>

    {{-- Shown when the question above moves someone to a page fix. --}}
    <p id="switchedToFix" class="hidden mb-4 p-4 bg-sunk rounded-2xl text-sm text-ink-2" role="status"></p>

    {{-- Change lane: the page picker --}}
    <div id="lanePickerWrap" class="hidden">
        <div id="cptTabs" class="flex flex-wrap gap-2 mb-4" role="group" aria-label="Filter pages by type"></div>

        <div id="pageSearchWrap" class="mb-4">
            <input type="text" id="pageSearch" placeholder="Search pages..." aria-label="Search pages" aria-controls="pageList"
                class="field-input">
        </div>

        {{-- Page rows are radio buttons, so arrow keys move between them and screen readers announce the choice. --}}
        <div id="pageList" role="radiogroup" aria-label="Choose the page to change" class="max-h-64 overflow-y-auto border border-line rounded-lg divide-y divide-line-soft"></div>
        <p id="pageListStatus" class="sr-only" role="status"></p>

        {{-- The sitemap can miss pages. Rather than pick the nearest one, paste its address. --}}
        <div id="pageNotListed" class="mt-3">
            <button type="button" id="pageUrlToggle" aria-expanded="false" aria-controls="pageUrlWrap"
                class="text-sm text-primary underline decoration-primary/30 underline-offset-2 hover:decoration-current">Can't find it? Paste the page address</button>
            <div id="pageUrlWrap" class="hidden mt-3 p-4 bg-sunk border border-line rounded-lg">
                <label for="pageUrlInput" class="field-label">Page address</label>
                <p id="pageUrlHelp" class="field-help">Open the page in your browser and copy the address from the top of the window. It must be a page on <span class="page-url-domain font-medium"></span>.</p>
                <input type="url" id="pageUrlInput" inputmode="url" autocomplete="off" placeholder="https://" aria-describedby="pageUrlHelp"
                    class="field-input bg-white">
                <p class="mt-3 text-sm text-ink-2">
                    {{-- No address here: the alert inbox is internal and was never
                         chosen to be published on a public page. --}}
                    Still stuck? Contact the web team.
                </p>
            </div>
        </div>

        <div id="blockedCptMessage" class="hidden mt-4 p-5 bg-you-soft border-2 border-you/30 rounded-xl">
            <div class="flex items-start space-x-3">
                <svg class="w-6 h-6 text-you flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <div>
                    <p class="text-sm font-semibold text-you mb-2">Requests are not available for this content type</p>
                    <div id="blockedCptText" class="text-sm text-you prose prose-sm max-w-none"></div>
                </div>
            </div>
        </div>

        <div id="selfServiceCptMessage" class="hidden mt-4">
            <div class="p-5 bg-wait-soft rounded-2xl">
                <div class="flex items-start space-x-3">
                    <svg class="w-6 h-6 text-wait flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <div>
                        <div id="selfServiceCptText" class="text-sm text-wait prose prose-sm max-w-none mb-2"></div>
                        <p class="text-sm text-wait">If you need access, complete the form below.</p>
                    </div>
                </div>
            </div>

            <div class="mt-4 p-5 bg-white border-2 border-wait/30 rounded-xl">
                <h3 class="text-sm font-bold text-ink mb-1">Request access</h3>
                <p class="text-xs text-ink-3 mb-4">If you need access to manage this content, tell us why and we'll review your request.</p>

                <div class="space-y-3">
                    <div>
                        <label for="ssReason" class="block text-xs font-medium text-ink-2 mb-1">Reason for needing access <span class="text-urgent">*</span></label>
                        <textarea id="ssReason" rows="3" placeholder="Describe why you need access to manage this content..."
                            class="field-input"></textarea>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="ssName" class="block text-xs font-medium text-ink-2 mb-1">Your name <span class="text-urgent">*</span></label>
                            <input type="text" id="ssName" class="field-input">
                        </div>
                        <div>
                            <label for="ssEmail" class="block text-xs font-medium text-ink-2 mb-1">Your email <span class="text-urgent">*</span></label>
                            <input type="email" id="ssEmail" class="field-input">
                        </div>
                    </div>

                    <div class="pt-3 border-t border-line-soft">
                        <div class="flex items-center justify-between mb-1">
                            <h4 class="text-xs font-bold text-ink">Who needs access?</h4>
                            <button type="button" id="ssSameAsMe" class="text-xs text-primary underline decoration-primary/30 underline-offset-2 hover:decoration-current">Same as me</button>
                        </div>
                        <p class="text-xs text-ink-3 mb-3">This person will receive the training email and be given access — it can be you or someone else.</p>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label for="ssAccessName" class="block text-xs font-medium text-ink-2 mb-1">Their name <span class="text-urgent">*</span></label>
                                <input type="text" id="ssAccessName" class="field-input">
                            </div>
                            <div>
                                <label for="ssAccessEmail" class="block text-xs font-medium text-ink-2 mb-1">Their email <span class="text-urgent">*</span></label>
                                <input type="email" id="ssAccessEmail" class="field-input">
                            </div>
                        </div>
                    </div>
                    <div id="ssError" class="hidden p-3 bg-urgent-soft border border-urgent/30 text-urgent text-sm rounded-lg"></div>
                    <div id="ssSuccess" class="hidden p-3 bg-done-soft border border-done/30 text-done text-sm rounded-lg"></div>
                    <button type="button" id="ssSubmitBtn" class="btn btn-primary" disabled>
                        Request access
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- A new page on a site with no content designer: the requester writes the
         copy, so it goes as a change request for a page that doesn't exist yet. --}}
    <div id="laneNewPage" class="hidden space-y-4">
        {{-- A blog post on such a site is the same thing: a new page of the blog's
             type, whose words the requester has written. The script swaps the wording. --}}
        <div class="rounded-2xl bg-sunk p-5 text-sm text-ink-2">
            <p id="newPageIntroTitle" class="font-semibold text-ink">A new page, in your words</p>
            <p id="newPageIntroText" class="mt-1">This website doesn't have a content designer, so you write the copy. Say what kind of page it is and give it a title; next, you'll add the copy for each part of the page.</p>
        </div>
        <div id="newPageCptWrap">
            <label for="newPageCpt" class="field-label">What kind of page is it? <span class="text-urgent">*</span></label>
            <select id="newPageCpt" class="field-input"><option value="">Choose…</option></select>
        </div>
        <div>
            <label for="newPageTitle" id="newPageTitleLabel" class="field-label">Page title <span class="text-urgent">*</span></label>
            <input type="text" id="newPageTitle" maxlength="200" autocomplete="off" placeholder="For example, Our podiatry clinic" class="field-input">
        </div>
    </div>

    {{-- Content lane: what's coming, so a new piece of content reads as a conversation
         with a content designer rather than a form that ends in a page title. --}}
    <div id="laneContentPreview" class="hidden p-5 bg-sunk rounded-2xl">
        <p class="text-sm font-semibold text-ink mb-3">What happens next</p>
        <ol class="space-y-2 text-sm text-ink-2">
            <li><strong class="font-semibold text-ink">3. A short brief.</strong> What the content is trying to achieve, who it's for, and what you want them to know or do.</li>
            <li><strong class="font-semibold text-ink">4. What job it does and where it lives.</strong> Pick the job it does for the reader. This site is suggested as its home; you can change that, or say it's needed on others too.</li>
            <li><strong class="font-semibold text-ink">5. Your details</strong>, then review and send. A content designer picks it up from there.</li>
        </ol>
        @if($contentWaitDays)
        <p class="text-sm font-semibold text-ink mt-3 pt-3 border-t border-line">
            The wait for new content is currently around {{ $contentWaitDays }} {{ Str::plural('day', $contentWaitDays) }}.
        </p>
        @endif
        <p class="text-sm text-ink-2 mt-3 pt-3 border-t border-line">You won't be asked to write a page title or decide on a format. Whether it becomes a page, a leaflet or a section of an existing page is ours to work out from the brief.</p>
    </div>
</div>
