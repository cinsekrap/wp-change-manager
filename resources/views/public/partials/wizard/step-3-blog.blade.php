{{-- A blog post, on a site with a content designer: the finished post. It goes
     into the content design queue as it is, with no brief and no approval. --}}
<div class="card card-body wizard-step hidden" data-step="11" data-panel="blog">
    <h2 class="text-[22px] font-[680] tracking-[-0.015em] text-ink mb-2">Your post</h2>
    <p class="text-sm text-ink-3 mb-6">A content designer will read it, tidy it up if it needs it, and publish it on the blog.</p>

    <div class="space-y-6">
        <div>
            <label for="blogTitle" class="field-label">Title <span class="text-urgent">*</span></label>
            <input type="text" id="blogTitle" maxlength="200" autocomplete="off" class="field-input"
                placeholder="e.g. Our new podiatry clinic opens in March">
        </div>

        <div>
            <label for="blogBody" class="field-label">The post</label>
            <p id="blogBodyHelp" class="field-help">Paste or type it here. If it's in a document, attach that below instead.</p>
            <textarea id="blogBody" rows="14" aria-describedby="blogBodyHelp" class="field-input"></textarea>
        </div>

        {{-- Switched off under Configuration › File uploads: hidden, not removed, so the form's script still finds it. --}}
        <div @unless(\App\Support\UploadRules::allowsUploads('blog')) class="hidden" @endunless>
            <span id="blogUploadLabel" class="field-label">Pictures or a document <span class="text-ink-3">(optional)</span></span>
            <p class="field-help">Pictures to go with the post, or the post itself as a document.</p>

            <div id="blogDropzone" class="border-2 border-dashed border-line rounded-lg p-6 text-center bg-white">
                <p class="text-sm text-ink-3 mb-2">Drop files here, or</p>
                <label class="btn btn-secondary cursor-pointer">
                    Choose a file
                    <input type="file" id="blogFileInput" class="sr-only" multiple aria-labelledby="blogUploadLabel"
                        accept="{{ \App\Support\UploadRules::accept('blog') }}">
                </label>
                <p class="text-xs text-ink-3 mt-2">{{ \App\Support\UploadRules::summary('blog') }}, 5 files max.</p>
            </div>

            <div id="blogFileList" class="mt-3 space-y-2" aria-live="polite"></div>
            <p id="blogFileError" class="hidden mt-2 text-xs text-urgent"></p>
        </div>
    </div>
</div>
