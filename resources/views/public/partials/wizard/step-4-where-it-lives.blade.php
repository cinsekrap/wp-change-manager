{{-- Content lane, step 4: what kind of content it is, and where it needs to appear. --}}
<div class="card card-body wizard-step hidden" data-step="8" data-panel="where">
    <h2 class="text-[22px] font-[680] tracking-[-0.015em] text-ink mb-2">What it is, and where it lives</h2>
    <p class="text-sm text-ink-3 mb-6">Two things left: the job this content does, and where it needs to appear.</p>

    <div class="pb-6 mb-6 border-b border-line-soft">
        <span id="contentTypeLabel" class="field-label">What kind of content is this? <span class="text-urgent">*</span></span>
        <p class="text-xs text-ink-3 mb-3">Not what it looks like — what job it does for the person reading it.</p>

        <div id="contentTypeOptions" class="space-y-2" role="radiogroup" aria-labelledby="contentTypeLabel">
            @foreach ($contentTypes as $key => $type)
                <label class="content-type-option flex items-start gap-3 p-4 border border-line rounded-lg cursor-pointer">
                    <input type="radio" name="content_type" value="{{ $key }}" class="mt-1 h-4 w-4 text-primary border-line">
                    {{-- The team's own tag for each type (Need, Self help and so on) stays in
                         the admin: it means nothing to a requester and squeezed the labels on phones. --}}
                    <span class="flex-1">
                        <span class="content-type-label block text-sm font-semibold text-ink">{{ $type['label'] }}</span>
                        <span class="block text-xs text-ink-3 mt-1">{{ $type['help'] }}</span>
                    </span>
                </label>
            @endforeach
        </div>

        <p class="text-xs text-ink-3 mt-3">Pick the main one. If it honestly does two of these jobs, that's usually a sign it should be two pieces of content — your content designer will talk to you about it rather than sending you back here.</p>
    </div>

    <div class="mb-6">
        <label for="contentHomeSite" class="field-label">Its main home <span class="text-urgent">*</span></label>
        <p id="contentHomeHelp" class="field-help">Where it gets written, reviewed and kept up to date. This starts as the website you picked at step 1; change it if this isn't really its home.</p>
        <select id="contentHomeSite" aria-describedby="contentHomeHelp" class="field-input bg-white">
            @foreach($sites as $site)
                <option value="{{ $site->id }}">{{ $site->name }} ({{ $site->domain }})</option>
            @endforeach
        </select>
    </div>

    {{-- A need goes live on every website in the group that shares needs, so
         those start ticked: leaving them out is the exception, not adding them. --}}
    <div id="groupSitesBlock" class="hidden mb-6">
        <span id="groupSitesLabel" class="field-label">Goes live on every <span data-group-name></span> website</span>
        <p class="text-xs text-ink-3 mb-3"><span data-group-name></span> websites share their needs, so this goes on each of them as well as its main home. Untick any website that won't have this need.</p>
        <div id="groupSites" class="space-y-2" role="group" aria-labelledby="groupSitesLabel"></div>
    </div>

    <div class="mb-6">
        <span id="additionalSitesLabel" class="field-label"><span data-other-label>Might also work on</span> <span class="text-ink-3">(optional)</span></span>
        <p class="text-xs text-ink-3 mb-3">Could this content work on another website too?</p>
        <div id="additionalSites" class="space-y-2" role="group" aria-labelledby="additionalSitesLabel"></div>
    </div>

    <div id="sharedContentNotice" class="hidden p-4 bg-wait-soft rounded-2xl">
        <p class="text-sm font-semibold text-wait mb-1">This will be shared content</p>
        <p class="text-sm text-wait">Written once and published to <span id="sharedSiteCount">2</span> sites. Our content designer will check whether any site needs its own version — local contact details or service names often differ even when the rest is identical.</p>
    </div>
</div>
