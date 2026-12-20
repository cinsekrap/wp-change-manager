<script>
(function() {
    const STORAGE_KEY = 'acme_change_wizard';
    const cptTypesData = @json($cptTypes->keyBy('slug'));
    // Where to turn when the wizard can't help. No address: the only one in
    // settings is the internal alert inbox, which isn't meant for the public.
    function contactSentence() {
        return 'Contact the web team.';
    }

    // What each uploader takes, set under Configuration › File uploads. The
    // server checks again; this just saves a wasted upload.
    const uploadRules = @json(\App\Support\UploadRules::forScript());

    function esc(str) {
        const d = document.createElement('div');
        d.textContent = str || '';
        return d.innerHTML;
    }

    // Word-level inline diff between current and updated text. Mirrors the
    // server-side App\Support\WordDiff so the live preview matches the admin view.
    function wordDiffHtml(oldStr, newStr) {
        // Must match App\Support\WordDiff::normalize() so the preview agrees
        // with the admin view for Word / rich-editor pastes.
        const normalize = s => (s || '')
            .replace(/\r\n?/g, '\n')
            .replace(/ /g, ' ')
            .replace(/[‘’]/g, "'")
            .replace(/[“”]/g, '"');
        const tokenize = s => (normalize(s).match(/\s+|\S+/g) || []);
        const a = tokenize(oldStr), b = tokenize(newStr);
        const n = a.length, m = b.length;
        // LCS table
        const lcs = Array.from({ length: n + 1 }, () => new Array(m + 1).fill(0));
        for (let i = n - 1; i >= 0; i--) {
            for (let j = m - 1; j >= 0; j--) {
                lcs[i][j] = a[i] === b[j] ? lcs[i + 1][j + 1] + 1 : Math.max(lcs[i + 1][j], lcs[i][j + 1]);
            }
        }
        const ops = [];
        let i = 0, j = 0;
        while (i < n && j < m) {
            if (a[i] === b[j]) { ops.push(['eq', a[i]]); i++; j++; }
            else if (lcs[i + 1][j] >= lcs[i][j + 1]) { ops.push(['del', a[i]]); i++; }
            else { ops.push(['ins', b[j]]); j++; }
        }
        while (i < n) { ops.push(['del', a[i]]); i++; }
        while (j < m) { ops.push(['ins', b[j]]); j++; }

        // Same as WordDiff::render(): each changed phrase is one highlight, and a
        // space between two changes belongs to both, so the gaps between new
        // words don't look doubled.
        let out = '', k = 0;
        while (k < ops.length) {
            if (ops[k][0] === 'eq') { out += esc(ops[k][1]); k++; continue; }
            let del = '', ins = '';
            for (; k < ops.length; k++) {
                const [op, t] = ops[k];
                if (op === 'del') del += t;
                else if (op === 'ins') ins += t;
                else if (t.trim() === '' && k + 1 < ops.length && ops[k + 1][0] !== 'eq') { del += t; ins += t; }
                else break;
            }
            const hasIns = ins.trim() !== '';
            if (del.trim() !== '') {
                out += `<del class="bg-urgent-soft text-urgent line-through rounded px-0.5 mr-1">${esc(del.trim())}</del>`;
            }
            if (hasIns) {
                const m2 = ins.match(/^(\s*)([\s\S]*?)(\s*)$/);
                out += esc(m2[1]) + `<ins class="bg-done-soft text-done no-underline rounded px-0.5">${esc(m2[2])}</ins>` + esc(m2[3]);
            } else {
                out += esc(ins);
            }
        }
        return out;
    }

    function stripTags(str) {
        return str ? str.replace(/<[^>]*>/g, '') : str;
    }

    function countWords(str) {
        if (!str || !str.trim()) return 0;
        return str.trim().split(/\s+/).length;
    }

    function countSyllables(word) {
        word = word.toLowerCase().replace(/[^a-z]/g, '');
        if (!word) return 1;
        if (word.length <= 3) return 1;
        word = word.replace(/(?:[^laeiouy]es|ed|[^laeiouy]e)$/, '');
        word = word.replace(/^y/, '');
        const matches = word.match(/[aeiouy]{1,2}/g);
        return matches ? Math.max(matches.length, 1) : 1;
    }

    function calculateReadingAge(text, minWords = 30) {
        if (!text || !text.trim()) return null;
        const words = text.trim().split(/\s+/).filter(w => w.length > 0);
        if (words.length < minWords) return null;
        const sentences = text.split(/[.!?]+/).filter(s => s.trim().length > 0);
        const sentenceCount = Math.max(sentences.length, 1);
        let totalSyllables = 0;
        words.forEach(w => { totalSyllables += countSyllables(w); });
        const gradeLevel = 0.39 * (words.length / sentenceCount) + 11.8 * (totalSyllables / words.length) - 15.59;
        return Math.max(Math.round(gradeLevel + 5), 5);
    }

    function readingAgeBadgeHtml(age) {
        if (age === null) return '<span class="text-ink-3">Reading age: not enough text</span>';
        let colour, dotColour;
        if (age <= 11) { colour = 'text-done'; dotColour = 'bg-done-bar'; }
        else if (age <= 13) { colour = 'text-you'; dotColour = 'bg-you'; }
        else { colour = 'text-urgent'; dotColour = 'bg-urgent'; }
        return `<span class="${colour} font-medium inline-flex items-center gap-1.5"><span class="w-2 h-2 rounded-full ${dotColour} inline-block"></span>Reading age: ${age}</span>`;
    }

    let readingAgeBypass = false;

    function checkReadingAgeFields() {
        const offending = [];
        document.querySelectorAll('.structured-field[data-reading-age="1"]').forEach(field => {
            const input = field.querySelector('.area-form-fields .sf-input');
            if (input && input.value) {
                const age = calculateReadingAge(input.value);
                if (age !== null && age > 13) {
                    offending.push({ name: field.dataset.areaName, age });
                }
            }
        });
        return offending;
    }

    // Change items whose updated text reads OLDER than the current content —
    // i.e. the edit raised the reading age (often a purely stylistic reword).
    function checkReadingAgeIncreaseFields() {
        const increased = [];
        const COMPARISON_MIN_WORDS = 10; // softer floor than the absolute check (30)
        const consider = (name, currentText, newText) => {
            const from = calculateReadingAge(currentText, COMPARISON_MIN_WORDS);
            const to = calculateReadingAge(newText, COMPARISON_MIN_WORDS);
            if (from !== null && to !== null && to > from) {
                increased.push({ name: name || 'this change', from, to });
            }
        };
        // Structured single-field changes
        document.querySelectorAll('.structured-field').forEach(field => {
            if (field.dataset.actionType !== 'change') return;
            const cur = field.querySelector('.area-form-fields .sf-current');
            const inp = field.querySelector('.area-form-fields .sf-input');
            if (cur && inp) consider(field.dataset.areaName, cur.value, inp.value);
        });
        // Generic line items
        document.querySelectorAll('.line-item').forEach((item, i) => {
            const action = item.querySelector('.action-type:checked');
            if (!action || action.value !== 'change') return;
            const cur = item.querySelector('.item-current');
            const inp = item.querySelector('.item-description');
            const name = item.querySelector('.content-area')?.value || `Change #${i + 1}`;
            if (cur && inp) consider(name, cur.value, inp.value);
        });
        return increased;
    }

    function getCurrentCptSlug() {
        if (newPage) return document.getElementById('newPageCpt').value || null;
        if (selectedPage) return selectedPage.cpt_slug;
        // If a CPT tab is selected but no page yet, use the tab's CPT
        if (selectedCpt) return selectedCpt;
        return null;
    }

    function getCurrentCptRequestMode() {
        const slug = getCurrentCptSlug();
        if (!slug || !cptTypesData[slug]) return 'normal';
        return cptTypesData[slug].request_mode || 'normal';
    }

    function isCurrentCptBlocked() {
        return getCurrentCptRequestMode() === 'blocked';
    }

    function isCurrentCptSelfService() {
        return getCurrentCptRequestMode() === 'self_service';
    }

    function getModeMessage() {
        const slug = getCurrentCptSlug();
        if (!slug || !cptTypesData[slug]) return '';
        return cptTypesData[slug].mode_message || '';
    }

    function updateBlockedState() {
        const mode = getCurrentCptRequestMode();
        const blockedEl = document.getElementById('blockedCptMessage');
        const blockedTextEl = document.getElementById('blockedCptText');
        const selfServiceEl = document.getElementById('selfServiceCptMessage');
        const selfServiceTextEl = document.getElementById('selfServiceCptText');

        // Hide both by default
        blockedEl.classList.add('hidden');
        selfServiceEl.classList.add('hidden');

        if (mode === 'blocked') {
            blockedTextEl.textContent = getModeMessage() || 'Requests cannot be submitted for this content type.';
            blockedEl.classList.remove('hidden');
        } else if (mode === 'self_service') {
            selfServiceTextEl.textContent = getModeMessage() || 'This content type is managed via a self-service tool.';
            selfServiceEl.classList.remove('hidden');
            initSelfServiceForm();
        }

        // Self-service requests don't involve a page, so the page browser is
        // noise — hide it and surface the access form directly. Keep the
        // new-page section if that's how the user reached self-service mode.
        const selfService = mode === 'self_service';
        document.getElementById('pageSearchWrap').classList.toggle('hidden', selfService);
        document.getElementById('pageList').classList.toggle('hidden', selfService);

        syncNavForAccessForm();
        checkStepValid();
    }

    // The access form has its own button. Next beside it competed with it
    // (Next could never work there), so it steps aside while the form shows;
    // Back stays, as the way out of a content type chosen by mistake.
    function syncNavForAccessForm() {
        const accessForm = currentStep === 2 && lane === 'change' && !newPage && isCurrentCptSelfService();
        // The gate and the reading-age warning carry their own buttons too.
        const gateOpen = !document.getElementById('governanceGate').classList.contains('hidden');
        const paused = gateOpen || !document.getElementById('readingAgeWarning').classList.contains('hidden');
        document.getElementById('navButtonGroup').classList.toggle('hidden', accessForm || paused);
        // The gate has its own "Back to page"; two back buttons is one too many.
        document.getElementById('prevBtn').classList.toggle('hidden', gateOpen || currentStep === 1);
    }

    function initSelfServiceForm() {
        const ssName = document.getElementById('ssName');
        const ssEmail = document.getElementById('ssEmail');
        const ssReason = document.getElementById('ssReason');
        const ssAccessName = document.getElementById('ssAccessName');
        const ssAccessEmail = document.getElementById('ssAccessEmail');
        const ssSameAsMe = document.getElementById('ssSameAsMe');
        const ssBtn = document.getElementById('ssSubmitBtn');

        function checkSsValid() {
            const valid = ssName.value.trim() !== '' && ssEmail.value.trim() !== '' && ssEmail.value.includes('@') && ssReason.value.trim() !== ''
                && ssAccessName.value.trim() !== '' && ssAccessEmail.value.trim() !== '' && ssAccessEmail.value.includes('@');
            ssBtn.disabled = !valid;
        }

        [ssName, ssEmail, ssReason, ssAccessName, ssAccessEmail].forEach(el => {
            el.removeEventListener('input', checkSsValid);
            el.addEventListener('input', checkSsValid);
        });

        function copyRequesterToRecipient() {
            ssAccessName.value = ssName.value;
            ssAccessEmail.value = ssEmail.value;
            checkSsValid();
        }
        ssSameAsMe.removeEventListener('click', copyRequesterToRecipient);
        ssSameAsMe.addEventListener('click', copyRequesterToRecipient);

        // Pre-fill from stored requester details if available
        const storedName = document.getElementById('requesterName').value;
        const storedEmail = document.getElementById('requesterEmail').value;
        if (storedName && !ssName.value) ssName.value = storedName;
        if (storedEmail && !ssEmail.value) ssEmail.value = storedEmail;
        checkSsValid();
    }

    /**
     * Returns the raw content_areas from form_config for the current CPT.
     * May be an array of strings (legacy) or array of objects (rich).
     */
    function getContentAreas() {
        const slug = getCurrentCptSlug();
        if (!slug || !cptTypesData[slug]) return [];
        const config = cptTypesData[slug].form_config;
        if (!config || !config.content_areas) return [];
        return config.content_areas;
    }

    /**
     * Determine if the current CPT has rich (structured) content areas.
     * Rich = array of objects with a "type" property.
     * Legacy = array of strings.
     */
    function hasRichContentAreas() {
        const areas = getContentAreas();
        if (areas.length === 0) return false;
        return typeof areas[0] === 'object' && areas[0] !== null && 'type' in areas[0];
    }

    /**
     * For the legacy generic flow: return just the area names (strings).
     */
    function getContentAreaNames() {
        const areas = getContentAreas();
        if (areas.length === 0) return [];
        // Legacy format: already strings
        if (typeof areas[0] === 'string') return areas;
        // Rich format: extract names
        return areas.map(a => a.name);
    }

    function buildContentAreaField(container, existingValue) {
        const areas = getContentAreaNames();
        // Remove any existing input/select after the label
        const label = container.querySelector('label');
        const existing = container.querySelector('input.content-area, select.content-area');
        if (existing) existing.remove();

        if (areas.length > 0) {
            const select = document.createElement('select');
            select.className = 'content-area w-full px-3 py-2 border border-line rounded-lg text-sm focus:ring-2 focus:ring-primary/15 focus:border-primary';
            let html = '<option value="">Select content area...</option>';
            areas.forEach(area => {
                const selected = existingValue === area ? ' selected' : '';
                html += `<option value="${esc(area)}"${selected}>${esc(area)}</option>`;
            });
            select.innerHTML = html;
            container.appendChild(select);
        } else {
            const input = document.createElement('input');
            input.type = 'text';
            input.className = 'content-area w-full px-3 py-2 border border-line rounded-lg text-sm focus:ring-2 focus:ring-primary/15 focus:border-primary';
            input.placeholder = 'e.g. Main content, Sidebar, Hero image...';
            if (existingValue) input.value = existingValue;
            container.appendChild(input);
        }

        const field = container.querySelector('.content-area');
        const owner = container.closest('.line-item');
        if (label && field && owner && owner.dataset.itemId) {
            field.id = `${owner.dataset.itemId}-area`;
            label.htmlFor = field.id;
        }
    }

    function refreshAllContentAreaFields() {
        document.querySelectorAll('.line-item').forEach(item => {
            const container = item.querySelector('.content-area-container');
            const existingField = container.querySelector('.content-area');
            const currentValue = existingField ? existingField.value : '';
            buildContentAreaField(container, currentValue);
        });
    }

    // ---- Structured form helpers ----
    let structuredUploadedFiles = {}; // keyed by area index

    function buildStructuredForm() {
        const accordion = document.getElementById('areaAccordion');
        accordion.innerHTML = '';
        Object.values(structuredUploadedFiles).forEach(discardUploads);
        structuredUploadedFiles = {};

        const areas = getContentAreas();
        if (areas.length === 0) return;

        areas.forEach((area, idx) => {
            const areaObj = typeof area === 'string'
                ? { name: area, type: 'textarea', required: false, help: '', placeholder: '', options: [], word_limit: null, sub_fields: [], reading_age: true }
                : area;

            const typeLabels = { text: 'Text', textarea: 'Text', richtext: 'Rich text', select: 'Dropdown', checkbox: 'Checkbox', date: 'Date', file: 'File upload', group: 'Group' };
            const typeLabel = typeLabels[areaObj.type] || areaObj.type;

            // Accordion item wrapper
            const wrapper = document.createElement('div');
            wrapper.className = 'area-accordion-item';
            wrapper.dataset.areaIdx = idx;

            // Checkbox header row
            const header = document.createElement('label');
            header.className = 'flex items-center space-x-3 p-3 border border-line rounded-lg cursor-pointer hover:bg-sunk transition-colors';
            header.innerHTML = `<input type="checkbox" class="area-checkbox h-4 w-4 text-primary border-line rounded accent-primary" data-area-idx="${idx}">` +
                `<span class="flex-1"><span class="text-sm font-medium text-ink">${esc(areaObj.name)}</span>` +
                `<span class="ml-2 text-xs text-ink-3">${esc(typeLabel)}</span></span>` +
                `<span class="area-reach hidden text-xs text-ink-3" data-area-name="${esc(areaObj.name)}"></span>`;

            // Collapsible panel (hidden by default)
            const panel = document.createElement('div');
            panel.className = 'area-accordion-panel hidden mt-1 ml-4 border-l-2 border-primary/20 pl-4';

            const checkbox = header.querySelector('.area-checkbox');
            checkbox.addEventListener('change', function() {
                if (this.checked) {
                    header.classList.remove('border-line');
                    header.classList.add('border-primary', 'bg-primary/5');
                    buildAreaForm(areaObj, idx, panel);
                    panel.classList.remove('hidden');
                } else {
                    header.classList.remove('border-primary', 'bg-primary/5');
                    header.classList.add('border-line');
                    removeAreaForm(idx);
                    panel.classList.add('hidden');
                }
                checkStepValid();
            });

            wrapper.appendChild(header);
            wrapper.appendChild(panel);
            accordion.appendChild(wrapper);
        });
    }

    function removeAreaForm(idx) {
        const wrapper = document.querySelector(`#areaAccordion .area-accordion-item[data-area-idx="${idx}"]`);
        if (wrapper) {
            const panel = wrapper.querySelector('.area-accordion-panel');
            if (panel) panel.innerHTML = '';
        }
        discardUploads(structuredUploadedFiles[idx]);
        delete structuredUploadedFiles[idx];
    }

    function buildAreaForm(area, idx, panel) {
        // Clear panel content before rebuilding
        if (panel) panel.innerHTML = '';

        const container = panel || document.querySelector(`#areaAccordion .area-accordion-item[data-area-idx="${idx}"] .area-accordion-panel`);
        const card = document.createElement('div');
        card.className = 'structured-field border-2 border-line shadow-sm rounded-lg p-5 transition-colors';
        card.dataset.areaIndex = idx;
        card.dataset.areaName = area.name;
        card.dataset.areaType = area.type || 'textarea';
        card.dataset.areaRequired = area.required ? '1' : '0';
        card.dataset.areaRepeatable = area.repeatable ? '1' : '0';
        card.dataset.actionType = '';
        if (area.word_limit) card.dataset.wordLimit = area.word_limit;
        if ((area.reading_age ?? true) && ['textarea', 'richtext'].includes(area.type || 'textarea')) card.dataset.readingAge = '1';

        let html = '';
        if (area.help) {
            html += `<div class="mb-4 flex gap-2.5 p-3 bg-you-soft border border-you/30 rounded-lg">`;
            html += `<svg class="w-5 h-5 text-you shrink-0 mt-0.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9.663 17h4.673M12 3v1m6.364 1.636l-.707.707M21 12h-1M4 12H3m3.343-5.657l-.707-.707m2.828 9.9a5 5 0 117.072 0l-.548.547A3.374 3.374 0 0014 18.469V19a2 2 0 11-4 0v-.531c0-.895-.356-1.754-.988-2.386l-.548-.547z"/></svg>`;
            html += `<p class="text-sm text-you">${esc(area.help)}</p>`;
            html += `</div>`;
        }

        // Action type selector — depends on context
        const isNewPage = newPage; // a new page's sections are all new copy
        const allowAdd = area.allow_add !== false; // default true if not set

        if (isNewPage) {
            // New page — everything is "add", no picker needed
            html += `<input type="hidden" class="area-action-preset" value="add">`;
        } else {
            html += `<div class="mb-4 pt-3 border-t border-line-soft">`;
            html += `<p class="field-help font-medium">What do you want to do?</p>`;
            html += `<div class="flex flex-wrap gap-2" role="group" aria-label="What do you want to do with ${esc(area.name)}?">`;
            if (allowAdd) {
                html += `<button type="button" class="area-action-btn px-3 py-1 text-xs font-medium rounded-full border-2 border-done/30 text-done hover:bg-done-soft transition-colors" data-action="add">Add</button>`;
            }
            html += `<button type="button" class="area-action-btn px-3 py-1 text-xs font-medium rounded-full border-2 border-line text-ink-2 hover:bg-sunk transition-colors" data-action="change">Change</button>`;
            html += `<button type="button" class="area-action-btn px-3 py-1 text-xs font-medium rounded-full border-2 border-urgent/30 text-urgent hover:bg-urgent-soft transition-colors" data-action="delete">Delete</button>`;
            html += `</div>`;
            html += `</div>`;
        }

        // Placeholder for fields
        html += `<div class="area-form-fields"></div>`;

        card.innerHTML = html;

        // Insert card into its accordion panel
        container.appendChild(card);

        // Attach action button listeners
        card.querySelectorAll('.area-action-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                const action = this.dataset.action;
                card.dataset.actionType = action;

                // Update button styles — reset all, then highlight selected
                card.querySelectorAll('.area-action-btn').forEach(b => {
                    b.classList.remove('bg-done-bar', 'text-white', 'border-done',
                                       'bg-ink', 'border-ink',
                                       'bg-urgent', 'border-urgent');
                    // Reset to default styles
                    const a = b.dataset.action;
                    if (a === 'add') { b.className = 'area-action-btn px-3 py-1 text-xs font-medium rounded-full border-2 border-done/30 text-done hover:bg-done-soft transition-colors'; }
                    else if (a === 'change') { b.className = 'area-action-btn px-3 py-1 text-xs font-medium rounded-full border-2 border-line text-ink-2 hover:bg-sunk transition-colors'; }
                    else if (a === 'delete') { b.className = 'area-action-btn px-3 py-1 text-xs font-medium rounded-full border-2 border-urgent/30 text-urgent hover:bg-urgent-soft transition-colors'; }
                });

                // Fill selected button
                if (action === 'add') {
                    this.className = 'area-action-btn px-3 py-1 text-xs font-medium rounded-full border-2 border-done bg-done-bar text-white transition-colors';
                    card.classList.remove('border-line', 'border-line', 'border-urgent/30');
                    card.classList.add('border-done/30');
                } else if (action === 'change') {
                    this.className = 'area-action-btn px-3 py-1 text-xs font-medium rounded-full border-2 border-ink bg-ink text-white transition-colors';
                    card.classList.remove('border-line', 'border-done/30', 'border-urgent/30');
                    card.classList.add('border-line');
                } else if (action === 'delete') {
                    this.className = 'area-action-btn px-3 py-1 text-xs font-medium rounded-full border-2 border-urgent bg-urgent text-white transition-colors';
                    card.classList.remove('border-line', 'border-done/30', 'border-line');
                    card.classList.add('border-urgent/30');
                }
                // Colour alone shouldn't be the only sign of which one is chosen.
                card.querySelectorAll('.area-action-btn').forEach(b => b.setAttribute('aria-pressed', b === this ? 'true' : 'false'));

                renderAreaFields(card, area, action);
                checkStepValid();
            });
        });
        card.querySelectorAll('.area-action-btn').forEach(b => b.setAttribute('aria-pressed', 'false'));

        // For new pages, auto-trigger "add" action immediately
        const preset = card.querySelector('.area-action-preset');
        if (preset) {
            card.dataset.actionType = 'add';
            card.classList.add('border-done/30');
            renderAreaFields(card, area, 'add');
        }
    }

    // Ties each bare label in a rendered block to the control that follows it,
    // so screen readers name the fields the script draws.
    let tiedLabelSeq = 0;
    function tieLabels(scope) {
        const controls = [...scope.querySelectorAll('input:not([type="hidden"]), textarea, select')];
        scope.querySelectorAll('label').forEach(label => {
            if (label.htmlFor || label.querySelector('input, textarea, select')) return;
            const control = controls.find(c => label.compareDocumentPosition(c) & Node.DOCUMENT_POSITION_FOLLOWING);
            if (!control) return;
            if (!control.id) control.id = 'wizard-field-' + (++tiedLabelSeq);
            label.htmlFor = control.id;
        });
    }

    // A page address someone can open: sitemap entries can be relative.
    function pageHref(url) {
        if (!url) return null;
        if (/^https?:\/\//i.test(url)) return url;
        const domain = selectedSiteDomain();
        if (url.startsWith('/') && domain) return `https://${domain}${url}`;
        return null;
    }

    function selectedSiteDomain() {
        const opt = document.querySelector(`.site-option[data-value="${document.getElementById('siteSelect').value}"]`);
        return opt ? (opt.dataset.domain || '') : '';
    }

    function openPageLinkHtml() {
        return `<a href="#" target="_blank" rel="noopener noreferrer" class="open-page-link hidden text-xs text-primary underline decoration-primary/30 underline-offset-2 hover:decoration-current">Open this page in a new tab</a>`;
    }

    function currentContentLabelHtml() {
        return `<div class="flex flex-wrap items-baseline justify-between gap-x-3 mb-1">` +
            `<label class="block text-xs font-medium text-ink-2">What's currently on the page?</label>${openPageLinkHtml()}</div>`;
    }

    // Points every "Open this page" link at the chosen page, so the current
    // wording can be copied from it rather than retyped from memory.
    function refreshOpenPageLinks() {
        const href = pageHref(selectedPage && selectedPage.url);
        document.querySelectorAll('.open-page-link').forEach(a => {
            a.classList.toggle('hidden', !href);
            if (href) a.href = href;
            else a.removeAttribute('href');
        });
    }

    function renderAreaFields(card, area, action) {
        const fieldsContainer = card.querySelector('.area-form-fields');
        fieldsContainer.innerHTML = '';
        const idx = parseInt(card.dataset.areaIndex);
        // Switching action redraws the fields, file list included, so files
        // uploaded under the old action would otherwise be sent unseen.
        discardUploads(structuredUploadedFiles[idx]);
        delete structuredUploadedFiles[idx];
        const inputClass = 'w-full px-3 py-2 border border-line rounded-lg text-sm focus:ring-2 focus:ring-primary/15 focus:border-primary';
        const areaObj = typeof area === 'string'
            ? { name: area, type: 'textarea', required: false, help: '', placeholder: '', options: [], word_limit: null, sub_fields: [], repeatable: false, reading_age: true }
            : area;

        // Repeatable group: delegate to dedicated renderer
        if (areaObj.type === 'group' && areaObj.repeatable && action !== 'delete') {
            renderRepeatableGroup(fieldsContainer, areaObj, action, idx);
            return;
        }

        let fieldHtml = '';

        if (action === 'delete') {
            // Delete: what should be removed + optional reason
            fieldHtml += `<label class="field-label">What should be removed? <span class="text-urgent">*</span></label>`;
            fieldHtml += `<p class="field-help">Copy/paste the content or describe what needs to be removed.</p>`;
            fieldHtml += `<textarea class="sf-input ${inputClass}" rows="4" placeholder="Paste or describe the content to remove..."></textarea>`;
            fieldHtml += `<label class="field-label mt-3">Reason for removal <span class="text-ink-3 font-normal">(optional)</span></label>`;
            fieldHtml += `<input type="text" class="sf-delete-reason ${inputClass}" placeholder="e.g. Outdated, no longer relevant...">`;

            fieldsContainer.innerHTML = fieldHtml;
            tieLabels(fieldsContainer);
            fieldsContainer.querySelectorAll('input, textarea').forEach(el => {
                el.addEventListener('input', checkStepValid);
            });
            const liveEntries = liveFor(areaObj.name);
            if (Array.isArray(liveEntries) && liveEntries.length) {
                const input = fieldsContainer.querySelector('.sf-input');
                fieldsContainer.prepend(entryPicker(liveEntries, (entry) => fillCurrent(input, entryText(entry)), 'Which one should go?'));
            }
            return;
        }

        if (action === 'change') {
            // Change: "current content" box + typed field for new content
            if (areaObj.type === 'group') {
                fieldHtml += `<div class="mb-3 p-3 bg-sunk border-2 border-line rounded-lg">`;
                fieldHtml += currentContentLabelHtml();
                fieldHtml += `<textarea class="sf-current ${inputClass} bg-white" rows="2" placeholder="Describe what's currently on the page..."></textarea>`;
                fieldHtml += `</div>`;
                fieldHtml += `<div class="p-3 bg-done-soft border-2 border-done/30 rounded-lg space-y-3">`;
                fieldHtml += `<p class="block text-xs font-medium text-done mb-1">What should it be?</p>`;
                (areaObj.sub_fields || []).forEach(sf => {
                    fieldHtml += `<div>`;
                    fieldHtml += `<label class="block text-xs font-medium text-ink-2 mb-1">${esc(sf.name)}</label>`;
                    if (sf.type === 'textarea') {
                        fieldHtml += `<textarea class="sf-group-input ${inputClass} bg-white" data-sf-name="${esc(sf.name)}" rows="3" placeholder="${esc(sf.placeholder || '')}"></textarea>`;
                    } else {
                        fieldHtml += `<input type="text" class="sf-group-input ${inputClass} bg-white" data-sf-name="${esc(sf.name)}" placeholder="${esc(sf.placeholder || '')}">`;
                    }
                    fieldHtml += `</div>`;
                });
                fieldHtml += `</div>`;
            } else {
                fieldHtml += `<div class="mb-3 p-3 bg-sunk border-2 border-line rounded-lg">`;
                fieldHtml += currentContentLabelHtml();
                fieldHtml += `<textarea class="sf-current ${inputClass} bg-white" rows="2" placeholder="Paste or describe what's currently on the page..."></textarea>`;
                fieldHtml += `</div>`;
                fieldHtml += `<div class="p-3 bg-done-soft border-2 border-done/30 rounded-lg">`;
                fieldHtml += `<label class="block text-xs font-medium text-done mb-1">What should it be?</label>`;
                fieldHtml += renderTypedField(areaObj, inputClass, true);
                fieldHtml += `</div>`;
                fieldHtml += `<div class="sf-diff-container mt-3">`;
                fieldHtml += `<p class="block text-xs font-medium text-ink-3 mb-1">Preview of your changes</p>`;
                fieldHtml += `<div class="sf-diff-preview text-sm text-ink whitespace-pre-wrap leading-relaxed p-3 bg-sunk border border-line rounded-lg min-h-[2.5rem]"></div>`;
                fieldHtml += `</div>`;
            }
        } else {
            // Add: just the typed field
            if (areaObj.type === 'group') {
                fieldHtml += `<div class="border-2 border-line rounded-lg p-4 space-y-3 sf-group-card">`;
                (areaObj.sub_fields || []).forEach(sf => {
                    fieldHtml += `<div>`;
                    fieldHtml += `<label class="block text-xs font-medium text-ink-2 mb-1">${esc(sf.name)}</label>`;
                    if (sf.type === 'textarea') {
                        fieldHtml += `<textarea class="sf-group-input ${inputClass}" data-sf-name="${esc(sf.name)}" rows="3" placeholder="${esc(sf.placeholder || '')}"></textarea>`;
                    } else {
                        fieldHtml += `<input type="text" class="sf-group-input ${inputClass}" data-sf-name="${esc(sf.name)}" placeholder="${esc(sf.placeholder || '')}">`;
                    }
                    fieldHtml += `</div>`;
                });
                fieldHtml += `</div>`;
            } else {
                fieldHtml += renderTypedField(areaObj, inputClass, false);
            }
        }

        fieldsContainer.innerHTML = fieldHtml;
        tieLabels(fieldsContainer);
        refreshOpenPageLinks();

        // Attach validation listeners
        fieldsContainer.querySelectorAll('.sf-input').forEach(input => {
            if (input.tagName === 'SELECT' || input.type === 'checkbox') {
                input.addEventListener('change', checkStepValid);
            } else {
                input.addEventListener('input', checkStepValid);
            }
        });

        fieldsContainer.querySelectorAll('.sf-current').forEach(el => {
            el.addEventListener('input', checkStepValid);
        });

        // Single-field change: auto-seed the new value from current + live diff
        const sfDiffPreview = fieldsContainer.querySelector('.sf-diff-preview');
        const sfCurrent = fieldsContainer.querySelector('.sf-current');
        const sfNew = fieldsContainer.querySelector('.sf-input');
        if (sfDiffPreview && sfCurrent && sfNew) {
            let sfPrevCurrent = '';
            const refreshSfDiff = () => { sfDiffPreview.innerHTML = wordDiffHtml(sfCurrent.value, sfNew.value); };
            sfCurrent.addEventListener('input', function() {
                if (sfNew.value === '' || sfNew.value === sfPrevCurrent) {
                    sfNew.value = sfCurrent.value;
                }
                sfPrevCurrent = sfCurrent.value;
                refreshSfDiff();
            });
            sfNew.addEventListener('input', refreshSfDiff);
        }

        // Start from what the page says now.
        if (action === 'change') {
            const live = liveFor(areaObj.name);
            const current = fieldsContainer.querySelector('.sf-current');
            if (current && typeof live === 'string' && areaObj.type !== 'group') {
                fillCurrent(current, live);
            } else if (current && live && typeof live === 'object' && !Array.isArray(live) && areaObj.type === 'group') {
                fillCurrent(current, entryText(live));
                fieldsContainer.querySelectorAll('.sf-group-input').forEach(gi => { gi.value = live[gi.dataset.sfName] || ''; });
            }
        }

        fieldsContainer.querySelectorAll('.sf-group-input').forEach(gInput => {
            gInput.addEventListener('input', checkStepValid);
        });

        fieldsContainer.querySelectorAll('.sf-delete-reason').forEach(el => {
            el.addEventListener('input', checkStepValid);
        });

        // Word counter listener
        const wordCounter = fieldsContainer.querySelector('.sf-word-counter');
        const mainInput = fieldsContainer.querySelector('.sf-input');
        if (wordCounter && mainInput) {
            mainInput.addEventListener('input', function() {
                const wc = countWords(this.value);
                const limit = parseInt(wordCounter.dataset.limit);
                wordCounter.textContent = wc + ' / ' + limit + ' words';
                if (wc > limit) {
                    wordCounter.classList.remove('text-ink-3');
                    wordCounter.classList.add('text-urgent', 'font-medium');
                } else {
                    wordCounter.classList.remove('text-urgent', 'font-medium');
                    wordCounter.classList.add('text-ink-3');
                }
            });
        }

        // Reading age listener
        const readingAgeBadge = fieldsContainer.querySelector('.sf-reading-age-badge');
        const readingAgeInput = readingAgeBadge ? (fieldsContainer.querySelector('.sf-input')) : null;
        if (readingAgeBadge && readingAgeInput) {
            readingAgeInput.addEventListener('input', function() {
                const age = calculateReadingAge(this.value);
                readingAgeBadge.innerHTML = readingAgeBadgeHtml(age);
            });
        }

        // File upload for structured fields
        const fileInput = fieldsContainer.querySelector('.sf-file-input');
        if (fileInput) {
            structuredUploadedFiles[idx] = structuredUploadedFiles[idx] || [];
            fileInput.addEventListener('change', function() {
                handleStructuredFileUpload(this, idx);
            });
        }
    }

    /**
     * Render a repeatable group field (multiple instances of sub-fields).
     */
    function renderRepeatableGroup(fieldsContainer, areaObj, action, areaIndex) {
        const inputClass = 'w-full px-3 py-2 border border-line rounded-lg text-sm focus:ring-2 focus:ring-primary/15 focus:border-primary';
        let instanceCount = 0;

        const instancesContainer = document.createElement('div');
        instancesContainer.className = 'sf-instances space-y-3';
        fieldsContainer.appendChild(instancesContainer);

        function renumberInstances() {
            const instances = instancesContainer.querySelectorAll('.sf-group-instance');
            instances.forEach((inst, i) => {
                const label = inst.querySelector('.sf-instance-number');
                if (label) label.textContent = '#' + (i + 1);
                inst.dataset.instance = i + 1;
                // Show remove button for all except the first
                const removeBtn = inst.querySelector('.remove-instance');
                if (removeBtn) removeBtn.style.display = i === 0 ? 'none' : '';
            });
        }

        function addInstance() {
            instanceCount++;
            const instance = document.createElement('div');
            instance.className = 'sf-group-instance border-2 border-line rounded-lg p-4 space-y-3';
            instance.dataset.instance = instanceCount;

            let html = `<div class="flex items-center justify-between mb-2">
                <span class="sf-instance-number text-xs font-medium text-ink-3">#${instanceCount}</span>
                <button type="button" class="remove-instance text-urgent hover:text-urgent text-xs" style="${instanceCount === 1 ? 'display:none' : ''}">Remove</button>
            </div>`;

            if (action === 'change') {
                html += `<div class="mb-3 p-3 bg-sunk border-2 border-line rounded-lg">`;
                html += currentContentLabelHtml();
                html += `<textarea class="sf-current ${inputClass} bg-white" rows="2" placeholder="Describe what's currently on the page..."></textarea>`;
                html += `</div>`;
                html += `<div class="p-3 bg-done-soft border-2 border-done/30 rounded-lg space-y-3">`;
                html += `<p class="block text-xs font-medium text-done mb-1">What should it be?</p>`;
                (areaObj.sub_fields || []).forEach(sf => {
                    html += `<div>`;
                    html += `<label class="block text-xs font-medium text-ink-2 mb-1">${esc(sf.name)}</label>`;
                    if (sf.type === 'textarea') {
                        html += `<textarea class="sf-group-input ${inputClass} bg-white" data-sf-name="${esc(sf.name)}" rows="3" placeholder="${esc(sf.placeholder || '')}"></textarea>`;
                    } else {
                        html += `<input type="text" class="sf-group-input ${inputClass} bg-white" data-sf-name="${esc(sf.name)}" placeholder="${esc(sf.placeholder || '')}">`;
                    }
                    html += `</div>`;
                });
                html += `</div>`;
            } else {
                // Add action
                (areaObj.sub_fields || []).forEach(sf => {
                    html += `<div>`;
                    html += `<label class="block text-xs font-medium text-ink-2 mb-1">${esc(sf.name)}</label>`;
                    if (sf.type === 'textarea') {
                        html += `<textarea class="sf-group-input ${inputClass}" data-sf-name="${esc(sf.name)}" rows="3" placeholder="${esc(sf.placeholder || '')}"></textarea>`;
                    } else {
                        html += `<input type="text" class="sf-group-input ${inputClass}" data-sf-name="${esc(sf.name)}" placeholder="${esc(sf.placeholder || '')}">`;
                    }
                    html += `</div>`;
                });
            }

            instance.innerHTML = html;
            instancesContainer.appendChild(instance);
            tieLabels(instance);
            refreshOpenPageLinks();

            // Changing an entry: pick it from what the page has now.
            const liveEntries = action === 'change' ? liveFor(areaObj.name) : null;
            if (Array.isArray(liveEntries) && liveEntries.length) {
                const current = instance.querySelector('.sf-current');
                current.parentElement.before(entryPicker(liveEntries, (entry) => {
                    fillCurrent(current, entryText(entry));
                    instance.querySelectorAll('.sf-group-input').forEach(gi => { gi.value = entry[gi.dataset.sfName] || ''; });
                }, 'Which one?'));
            }

            // Attach remove handler
            const removeBtn = instance.querySelector('.remove-instance');
            if (removeBtn) {
                removeBtn.addEventListener('click', function() {
                    instance.remove();
                    renumberInstances();
                    checkStepValid();
                });
            }

            // Attach validation listeners
            instance.querySelectorAll('.sf-group-input').forEach(gInput => {
                gInput.addEventListener('input', checkStepValid);
            });
            instance.querySelectorAll('.sf-current').forEach(el => {
                el.addEventListener('input', checkStepValid);
            });

            renumberInstances();
            checkStepValid();
        }

        addInstance(); // First instance (always present)

        const addBtn = document.createElement('button');
        addBtn.type = 'button';
        addBtn.className = 'sf-add-instance mt-3 btn btn-secondary';
        addBtn.innerHTML = `<svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg> Add another ${esc(areaObj.name)}`;
        addBtn.addEventListener('click', addInstance);
        fieldsContainer.appendChild(addBtn);
    }

    /**
     * Render the typed input field HTML for a content area (non-group types).
     */
    function renderTypedField(areaObj, inputClass, isChange) {
        let html = '';
        const bgClass = isChange ? ' bg-white' : '';
        switch (areaObj.type) {
            case 'text':
                html += `<input type="text" class="sf-input ${inputClass}${bgClass}" placeholder="${esc(areaObj.placeholder || '')}">`;
                break;
            case 'textarea':
            case 'richtext':
                const rows = areaObj.type === 'richtext' ? 6 : 3;
                html += `<textarea class="sf-input ${inputClass}${bgClass}" rows="${rows}" placeholder="${esc(areaObj.placeholder || '')}"></textarea>`;
                break;
            case 'select':
                html += `<select class="sf-input ${inputClass}${bgClass}"><option value="">Select...</option>`;
                (areaObj.options || []).forEach(opt => { html += `<option value="${esc(opt)}">${esc(opt)}</option>`; });
                html += `</select>`;
                break;
            case 'checkbox':
                html += `<label class="flex items-center space-x-2 cursor-pointer mt-1"><input type="checkbox" class="sf-input sf-checkbox h-4 w-4 text-primary border-line rounded"><span class="text-sm text-ink-2">Yes</span></label>`;
                break;
            case 'date':
                html += `<input type="date" class="sf-input ${inputClass}${bgClass}">`;
                break;
            case 'file':
                html += `<input type="file" class="sf-file-input text-sm file:mr-4 file:py-2 file:px-4 file:rounded-md file:border-0 file:text-sm file:font-medium file:bg-primary/10 file:text-primary hover:file:bg-primary/20 cursor-pointer" multiple accept="${esc(uploadRules.sections.accept)}">`;
                html += `<p class="text-xs text-ink-3 mt-1">${esc(uploadRules.sections.summary)}, 5 files max.</p>`;
                html += `<div class="sf-file-list mt-3 space-y-3" aria-live="polite"></div>`;
                break;
        }

        // Word counter for text/textarea/richtext with word_limit
        if (areaObj.word_limit && ['text', 'textarea', 'richtext'].includes(areaObj.type)) {
            html += `<div class="sf-word-counter text-xs text-ink-3 mt-1" data-limit="${areaObj.word_limit}">0 / ${areaObj.word_limit} words</div>`;
        }

        // Reading age indicator for textarea/richtext with reading_age enabled
        if ((areaObj.reading_age ?? true) && ['textarea', 'richtext'].includes(areaObj.type)) {
            html += `<div class="sf-reading-age text-xs mt-1 text-right">`;
            html += `<span class="sf-reading-age-badge text-ink-3">Reading age: not enough text</span>`;
            html += `<div class="mt-0.5"><a href="https://readability.ncldata.dev/" target="_blank" rel="noopener noreferrer" class="text-primary underline decoration-primary/30 underline-offset-2 hover:decoration-current inline-flex items-center gap-1">NHS Readability Tool <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M18 13v6a2 2 0 01-2 2H5a2 2 0 01-2-2V8a2 2 0 012-2h6M15 3h6v6M10 14L21 3"/></svg></a></div>`;
            html += `</div>`;
        }

        return html;
    }

    // Inline replacements for alert()/confirm(), which browsers suppress on
    // inactive tabs (silently cancelling the action).
    function showFileError(input, message) {
        let el = input.parentElement.querySelector('.file-error');
        if (!el) {
            el = document.createElement('p');
            el.className = 'file-error text-xs text-urgent mt-1';
            input.insertAdjacentElement('afterend', el);
        }
        el.textContent = message;
        clearTimeout(el._t);
        el._t = setTimeout(() => el.remove(), 6000);
    }

    function armConfirm(btn, message, onConfirm) {
        if (btn.dataset.armed === '1') {
            clearTimeout(btn._armTimer);
            btn.dataset.armed = '';
            btn.textContent = btn.dataset.originalLabel;
            btn.classList.remove('bg-urgent', 'text-white');
            onConfirm();
            return;
        }
        btn.dataset.armed = '1';
        btn.dataset.originalLabel = btn.textContent;
        btn.textContent = message;
        btn.classList.add('bg-urgent', 'text-white');
        btn._armTimer = setTimeout(() => {
            btn.dataset.armed = '';
            btn.textContent = btn.dataset.originalLabel;
            btn.classList.remove('bg-urgent', 'text-white');
        }, 5000);
    }

    // ---- Uploads shared by every uploader ----

    // One "Uploading…" row for every uploader. Its .upload-pending class is
    // also how validation knows to hold Next and Submit until files land.
    function uploadingRowHtml(name) {
        return `<div class="upload-pending flex items-center justify-between bg-sunk rounded-lg px-3 py-2">
                <span class="text-sm text-ink-2 truncate mr-2">${esc(name)}</span>
                <span class="text-xs text-ink-3 flex-shrink-0">Uploading…</span>
            </div>`;
    }

    function addUploadingRow(list, name) {
        list.insertAdjacentHTML('beforeend', uploadingRowHtml(name));
        return list.lastElementChild;
    }

    function hasPendingUploads(scope) {
        return !!(scope || document).querySelector('.upload-pending');
    }

    // Accept JSON so a validation failure comes back as a 422 with a reason,
    // rather than an HTML redirect we can only call "failed".
    async function postUpload(file, context) {
        const formData = new FormData();
        formData.append('file', file);
        formData.append('context', context);
        try {
            const res = await fetch('{{ route("api.upload") }}', {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                body: formData,
            });
            const data = await res.json();
            return data.success ? { data } : { error: data.message || `${file.name} could not be uploaded.` };
        } catch (e) {
            return { error: `${file.name} could not be uploaded.` };
        }
    }

    // Removes temp uploads the request no longer needs. Best effort: the
    // server clears abandoned temp files anyway.
    function discardUploads(files) {
        (files || []).forEach(f => {
            fetch(`/api/upload/${f.filename}`, { method: 'DELETE', headers: { 'X-CSRF-TOKEN': csrfToken } }).catch(() => {});
        });
    }

    async function handleStructuredFileUpload(input, areaIndex) {
        if (!structuredUploadedFiles[areaIndex]) structuredUploadedFiles[areaIndex] = [];
        const bucket = structuredUploadedFiles[areaIndex];
        const fileList = input.closest('.structured-field').querySelector('.sf-file-list');
        const files = [...input.files];
        input.value = '';

        for (const file of files) {
            if (bucket.length >= 5) {
                showFileError(input, 'Maximum 5 files per field.');
                break;
            }

            if (file.size > uploadRules.sections.max_bytes) {
                showFileError(input, `${file.name} is larger than ${uploadRules.sections.max_mb}MB.`);
                continue;
            }

            const pendingRow = addUploadingRow(fileList, file.name);
            checkStepValid();
            const { data, error } = await postUpload(file, 'sections');
            pendingRow.remove();

            // The section was unticked or redrawn while this was uploading.
            if (data && (structuredUploadedFiles[areaIndex] !== bucket || !fileList.isConnected)) {
                discardUploads([data]);
                return;
            }
            if (!data) {
                showFileError(input, error);
                checkStepValid();
                continue;
            }

            data.title = '';
            data.description = '';
            bucket.push(data);
            const fileEl = document.createElement('div');
            fileEl.className = 'bg-sunk rounded-lg p-3 border border-line';
            fileEl.dataset.filename = data.filename;
            fileEl.innerHTML = `<div class="flex items-center justify-between mb-2">` +
                `<span class="text-sm text-ink-2 truncate mr-2 font-medium">${esc(data.original_name)}</span>` +
                `<button type="button" class="text-urgent hover:text-urgent text-xs font-medium flex-shrink-0" aria-label="Remove ${esc(data.original_name)}">Remove</button>` +
                `</div>` +
                `<div class="space-y-2">` +
                `<input type="text" placeholder="Document title (required)" aria-label="Title for ${esc(data.original_name)}" class="sf-file-title w-full px-3 py-1.5 border border-line rounded-lg text-sm focus:ring-2 focus:ring-primary/15 focus:border-primary">` +
                `<textarea placeholder="Description (required)" aria-label="Description for ${esc(data.original_name)}" rows="2" class="sf-file-desc w-full px-3 py-1.5 border border-line rounded-lg text-sm focus:ring-2 focus:ring-primary/15 focus:border-primary"></textarea>` +
                `</div>`;

            fileEl.querySelector('.sf-file-title').addEventListener('input', function() {
                data.title = this.value;
                checkStepValid();
            });
            fileEl.querySelector('.sf-file-desc').addEventListener('input', function() {
                data.description = this.value;
                checkStepValid();
            });
            fileEl.querySelector('button').addEventListener('click', () => {
                discardUploads([data]);
                const i = bucket.indexOf(data);
                if (i !== -1) bucket.splice(i, 1);
                fileEl.remove();
                checkStepValid();
            });

            fileList.appendChild(fileEl);
            checkStepValid();
        }
    }

    /**
     * Decide whether to show the generic or structured flow on step 3.
     */
    let structuredFormFor = null; // the content type the structured form was built for

    function updateStep3Flow() {
        const genericFlow = document.getElementById('genericFlow');
        const structuredFlow = document.getElementById('structuredFlow');
        const subtitle = document.getElementById('step3Subtitle');
        document.getElementById('step3Heading').textContent = newPage ? 'What should the new page say?' : 'What changes do you need?';

        if (hasRichContentAreas()) {
            genericFlow.classList.add('hidden');
            structuredFlow.classList.remove('hidden');
            subtitle.textContent = 'Select the content areas you\'d like to change.';
            // Only rebuild for a different content type. Rebuilding on every
            // visit wiped the answers whenever someone came back via Back or
            // the review step's Edit.
            const formFor = (newPage ? 'new:' : '') + getCurrentCptSlug();
            if (structuredFormFor !== formFor) {
                buildStructuredForm();
                structuredFormFor = formFor;
            }
            if (newPage) subtitle.textContent = "Tick each part of the page you're writing, and add its copy.";
            showSharedReach();
        } else {
            genericFlow.classList.remove('hidden');
            structuredFlow.classList.add('hidden');
            subtitle.textContent = newPage
                ? 'Add the copy for the new page. You can add it in several parts.'
                : 'Describe each change you need. You can add multiple changes.';
            document.querySelectorAll('#lineItems .line-item').forEach(presetLineItemForNewPage);
        }
    }

    /**
     * What the chosen page says now, section by section, when its website's
     * WordPress connector has sent it. A change then starts from the real
     * wording, and says exactly what it replaces.
     */
    let liveContent = { url: null, sections: null };
    let liveContentSeq = 0;

    async function loadLiveContent() {
        const seq = ++liveContentSeq;
        const url = (!newPage && selectedPage) ? selectedPage.url : null;
        liveContent = { url, sections: null };
        const siteId = document.getElementById('siteSelect').value;
        if (!url || !siteId) return;
        try {
            const res = await fetch(`/api/page-content/${siteId}?url=${encodeURIComponent(url)}`);
            const data = res.ok ? await res.json() : null;
            if (seq === liveContentSeq && data && data.sections) liveContent = { url, sections: data.sections };
        } catch (e) { /* No current wording: people type it in, as before. */ }
    }

    function liveFor(areaName) {
        if (!liveContent.sections || !selectedPage || liveContent.url !== selectedPage.url || newPage) return null;
        return liveContent.sections[areaName] ?? null;
    }

    // An entry of a group or repeating section as text: "Question: …".
    function entryText(entry) {
        return Object.entries(entry || {}).filter(([, v]) => v).map(([k, v]) => `${k}: ${v}`).join('\n');
    }

    // "What's there now", filled from the live page and locked, with a way
    // out if it's wrong.
    function fillCurrent(currentEl, text) {
        currentEl.value = text;
        currentEl.readOnly = true;
        // Show all of it: locked text can't be scrolled into view by typing.
        const lines = text.split('\n').reduce((n, line) => n + Math.max(1, Math.ceil(line.length / 75)), 0);
        currentEl.rows = Math.min(10, Math.max(2, lines));
        currentEl.classList.add('bg-sunk');
        const box = currentEl.parentElement;
        if (!box.querySelector('.sf-live-note')) {
            const note = document.createElement('p');
            note.className = 'sf-live-note mt-1 text-xs text-ink-3';
            note.innerHTML = 'From the live page. <button type="button" class="sf-live-edit underline">Not right?</button>';
            note.querySelector('button').addEventListener('click', () => {
                currentEl.readOnly = false;
                currentEl.classList.remove('bg-sunk');
                note.remove();
                currentEl.focus();
            });
            box.appendChild(note);
        }
        currentEl.dispatchEvent(new Event('input', { bubbles: true }));
    }

    // For a repeating section: "Which one?", listing what the page has now.
    function entryPicker(entries, onPick, label) {
        const wrap = document.createElement('div');
        wrap.className = 'sf-entry-pick mb-3';
        const first = (e) => Object.values(e).find(v => v) || '';
        wrap.innerHTML = `<label class="field-label">${esc(label)}</label>` +
            `<select class="sf-entry-select w-full px-3 py-2 border border-line rounded-lg text-sm bg-white">` +
            `<option value="">Choose one…</option>` +
            entries.map((e, i) => `<option value="${i}">${esc(first(e).slice(0, 90))}</option>`).join('') +
            `</select>`;
        wrap.querySelector('select').addEventListener('change', function() {
            if (this.value !== '') onPick(entries[parseInt(this.value)]);
            checkStepValid();
        });
        tieLabels(wrap);
        return wrap;
    }

    /**
     * A need several websites in a group share: say which websites a change
     * reaches, and mark the sections that are this website's own.
     */
    function showSharedReach() {
        const notice = document.getElementById('sharedNotice');
        const listed = (!newPage && selectedPage) ? (siteData.pages || []).find(p => p.url === selectedPage.url) : null;
        const others = (listed && Array.isArray(listed.shared_with)) ? listed.shared_with : [];
        const group = siteData && siteData.group;
        const shared = others.length > 0 && group;
        const local = shared ? (group.local_sections || []) : [];

        if (shared) {
            const list = others.length === 1 ? others[0] : others.slice(0, -1).join(', ') + ' and ' + others[others.length - 1];
            notice.textContent = `This page is also on ${list}. A change to any section marked "Every website" is made on all of them, so it says the same everywhere.`;
            notice.classList.remove('hidden');
        } else {
            notice.textContent = '';
            notice.classList.add('hidden');
        }

        document.querySelectorAll('#areaAccordion .area-reach').forEach(chip => {
            chip.textContent = shared ? (local.includes(chip.dataset.areaName) ? 'This website only' : 'Every website') : '';
            chip.classList.toggle('hidden', !shared);
        });
    }

    /**
     * Get structured form field values as items array for submission.
     */
    function getStructuredItems() {
        const items = [];

        document.querySelectorAll('#areaAccordion .structured-field').forEach(section => {
            const areaName = section.dataset.areaName;
            const areaType = section.dataset.areaType;
            const action = section.dataset.actionType;
            const idx = parseInt(section.dataset.areaIndex);
            let description = '';
            let currentContent = null;
            let files = [];

            if (!action) return; // no action selected for this area

            if (action === 'delete') {
                const input = section.querySelector('.area-form-fields .sf-input');
                description = input ? input.value : '';
                const reason = section.querySelector('.area-form-fields .sf-delete-reason');

                if (description) {
                    items.push({
                        action_type: 'delete',
                        content_area: areaName,
                        description: description,
                        current_content: reason ? reason.value || null : null,
                        files: [],
                    });
                }
                return;
            }

            // Add or Change flow
            if (areaType === 'group') {
                // Check for repeatable group instances
                const instances = section.querySelectorAll('.area-form-fields .sf-group-instance');
                if (instances.length > 0) {
                    // Repeatable group: one item per instance
                    const totalInstances = instances.length;
                    instances.forEach((inst, instIdx) => {
                        const groupInputs = inst.querySelectorAll('.sf-group-input');
                        const parts = [];
                        groupInputs.forEach(gi => {
                            const sfName = gi.dataset.sfName;
                            const sfVal = gi.value.trim();
                            if (sfVal) {
                                parts.push('**' + sfName + ':** ' + sfVal);
                            }
                        });
                        const instDescription = parts.join('\n');
                        if (!instDescription) return; // skip empty instances

                        let instCurrentContent = null;
                        if (action === 'change') {
                            const currentEl = inst.querySelector('.sf-current');
                            instCurrentContent = currentEl ? currentEl.value || null : null;
                        }

                        const instanceLabel = totalInstances > 1 ? areaName + ' #' + (instIdx + 1) : areaName;

                        items.push({
                            action_type: action,
                            content_area: instanceLabel,
                            description: instDescription,
                            current_content: instCurrentContent,
                            files: [],
                        });
                    });
                } else {
                    // Non-repeatable group: single item
                    const groupInputs = section.querySelectorAll('.area-form-fields .sf-group-input');
                    const parts = [];
                    groupInputs.forEach(gi => {
                        const sfName = gi.dataset.sfName;
                        const sfVal = gi.value.trim();
                        if (sfVal) {
                            parts.push('**' + sfName + ':** ' + sfVal);
                        }
                    });
                    description = parts.join('\n');

                    if (action === 'change') {
                        const currentEl = section.querySelector('.area-form-fields .sf-current');
                        currentContent = currentEl ? currentEl.value || null : null;
                    }

                    if (description) {
                        items.push({
                            action_type: action,
                            content_area: areaName,
                            description: description,
                            current_content: currentContent,
                            files: [],
                        });
                    }
                }
            } else if (areaType === 'file') {
                const uploaded = structuredUploadedFiles[idx] || [];
                // The new files are the change; what's there now is optional,
                // but sent when given rather than dropped.
                if (action === 'change') {
                    const currentEl = section.querySelector('.area-form-fields .sf-current');
                    currentContent = currentEl ? currentEl.value.trim() || null : null;
                }
                description = uploaded.map(f => f.title || f.original_name).join(', ');
                files = uploaded.map(f => ({
                    filename: f.filename,
                    original_name: f.original_name,
                    title: f.title || '',
                    description: f.description || '',
                    mime_type: f.mime_type,
                    file_size: f.file_size,
                }));

                if (uploaded.length > 0) {
                    items.push({
                        action_type: action,
                        content_area: areaName,
                        description: description,
                        current_content: currentContent,
                        files: files,
                    });
                }
            } else if (areaType === 'checkbox') {
                const cb = section.querySelector('.area-form-fields .sf-checkbox');
                description = cb && cb.checked ? 'Yes' : 'No';

                if (action === 'change') {
                    const currentEl = section.querySelector('.area-form-fields .sf-current');
                    currentContent = currentEl ? currentEl.value.trim() || null : null;
                }

                items.push({
                    action_type: action,
                    content_area: areaName,
                    description: description,
                    current_content: currentContent,
                    files: [],
                });
            } else {
                const input = section.querySelector('.area-form-fields .sf-input');
                description = input ? input.value : '';

                if (action === 'change') {
                    const currentEl = section.querySelector('.area-form-fields .sf-current');
                    currentContent = currentEl ? currentEl.value || null : null;
                }

                if (description) {
                    items.push({
                        action_type: action,
                        content_area: areaName,
                        description: description,
                        current_content: currentContent,
                        files: files,
                    });
                }
            }
        });
        return items;
    }

    // ---- End structured form helpers ----

    const csrfToken = document.querySelector('meta[name="csrf-token"]').content;

    let currentStep = 1;
    const totalSteps = 6;
    let governancePassed = false;
    let siteData = { pages: [], cpts: [] };
    let selectedPage = null;
    let selectedCpt = null;
    // Keyed by each line item's stable id (data-item-id), never its position:
    // removing an item renumbers the rest, and position-keyed files moved with it.
    let uploadedFiles = {};
    let lineItemSeq = 0;
    let siteLoadError = null;
    let siteLoading = false;
    let siteLoadSeq = 0; // the latest site load; older ones are dropped
    let lane = null; // 'change' | 'content' | 'issue', chosen at step 2
    let issueKind = null; // 'bug' | 'idea' for the issue lane, from the option chosen at step 2
    // "Submit a blog post": the content lane on a site with a content designer,
    // or a new page of the blog's type (the change lane) on one without.
    let blogPost = false;
    const blogCptSlug = @json($blogCptSlug);
    // A new page on a site with no content designer: the change lane, for a page
    // that doesn't exist yet, chosen from the "Something new" card.
    let newPage = false;

    function siteHasContentDesigner() {
        const opt = document.querySelector(`.site-option[data-value="${document.getElementById('siteSelect').value}"]`);
        return !!opt && opt.dataset.contentDesigner === '1';
    }

    function siteHasBlog() {
        const opt = document.querySelector(`.site-option[data-value="${document.getElementById('siteSelect').value}"]`);
        return !!opt && opt.dataset.blog === '1';
    }

    // The option a lane is chosen from: a new page is chosen from "Add something
    // new", and the issue lane from "Report something that's broken" (a bug) or
    // "Suggest an improvement" (an idea).
    function laneCard() {
        if (blogPost) return 'blog';
        if (newPage) return 'content';
        if (lane === 'issue') return issueKind === 'idea' ? 'idea' : 'issue';
        return lane;
    }

    function chooseLaneCard(card) {
        blogPost = card === 'blog';
        if (card === 'blog') setLane(siteHasContentDesigner() ? 'content' : 'change', !siteHasContentDesigner());
        else if (card === 'content' && !siteHasContentDesigner()) setLane('change', true);
        else if (card === 'issue' || card === 'idea') chooseIssue(card === 'idea' ? 'idea' : 'bug');
        else setLane(card);
    }

    function chooseIssue(kind) {
        // Coming to "broken" afresh asks the page-fix question again.
        if (lane !== 'issue' || issueKind !== kind) setBrokenCheck(null);
        issueKind = kind;
        setLane('issue');
        applyIssueKind(kind);
    }

    // The page types someone can start a new page as: the site's own, less any
    // that aren't changed through requests.
    function renderNewPageTypes() {
        const select = document.getElementById('newPageCpt');
        const keep = select.value;
        const slugs = (siteData.cpts && siteData.cpts.length ? siteData.cpts : Object.keys(cptTypesData))
            .filter(slug => !cptTypesData[slug] || (cptTypesData[slug].request_mode || 'normal') === 'normal');
        // A blog post is a page of the blog's type, even where the sitemap
        // doesn't list any yet.
        const blogType = blogPost && blogCptSlug && cptTypesData[blogCptSlug] ? blogCptSlug : null;
        if (blogType && !slugs.includes(blogType)) slugs.push(blogType);
        select.innerHTML = '<option value="">Choose…</option>' + slugs
            .map(slug => `<option value="${esc(slug)}">${esc(cptTabLabel(slug))}</option>`).join('');
        if (blogType) select.value = blogType;
        else if (slugs.includes(keep)) select.value = keep;
        document.getElementById('newPageCptWrap').classList.toggle('hidden', !!blogType);

        // The same form serves a blog post, in a blog post's words.
        document.getElementById('newPageIntroTitle').textContent = blogPost ? 'Your blog post' : 'A new page, in your words';
        document.getElementById('newPageIntroText').textContent = blogPost
            ? "This website doesn't have a content designer, so your post goes through the usual checks and approval before it's published. Give it a title; next, you'll add the post."
            : "This website doesn't have a content designer, so you write the copy. Say what kind of page it is and give it a title; next, you'll add the copy for each part of the page.";
        document.getElementById('newPageTitleLabel').firstChild.textContent = blogPost ? 'Post title ' : 'Page title ';
        document.getElementById('newPageTitle').placeholder = blogPost ? 'For example, Our new podiatry clinic opens in March' : 'For example, Our podiatry clinic';
        renderNewPageGroup();
    }

    // Websites in the group someone has unticked for this new page.
    const newPageGroupOff = new Set();

    // A new page of the type its website's group shares (a need) goes on the
    // group's other websites, ticked to start with.
    function renderNewPageGroup() {
        const site = document.querySelector(`.site-option[data-value="${document.getElementById('siteSelect').value}"]`);
        const type = document.getElementById('newPageCpt').value;
        const block = document.getElementById('newPageGroupBlock');
        const others = site && site.dataset.groupId && type && type === site.dataset.groupType
            ? [...document.querySelectorAll('.site-option')].filter(o => o.dataset.groupId === site.dataset.groupId && o !== site)
            : [];
        block.classList.toggle('hidden', !others.length || blogPost);
        block.querySelectorAll('[data-newpage-group-name]').forEach(el => { el.textContent = site?.dataset.groupName || ''; });
        const wrap = document.getElementById('newPageGroupSites');
        wrap.innerHTML = others.map(o => `
                <label class="flex items-center gap-3 p-3 border border-line rounded-lg cursor-pointer bg-white">
                    <input type="checkbox" class="newpage-group-site h-4 w-4 rounded border-line accent-primary" value="${esc(o.dataset.value)}"${newPageGroupOff.has(o.dataset.value) ? '' : ' checked'}>
                    <span class="text-sm font-semibold text-ink-2">${esc(o.querySelector('span').textContent)}</span>
                    <span class="text-xs text-ink-3">${esc(o.dataset.domain || '')}</span>
                </label>`).join('');
        wrap.querySelectorAll('.newpage-group-site').forEach(cb => cb.addEventListener('change', () => {
            cb.checked ? newPageGroupOff.delete(cb.value) : newPageGroupOff.add(cb.value);
            saveState();
        }));
    }

    function collectNewPageGroupIds() {
        if (document.getElementById('newPageGroupBlock').classList.contains('hidden')) return [];
        return [...document.querySelectorAll('.newpage-group-site:checked')].map(cb => parseInt(cb.value));
    }

    // The panels and step names to follow: a blog post with a content designer
    // takes its own route through the content lane.
    function routeKey() {
        return blogPost && lane === 'content' ? 'blog' : lane;
    }

    function titlesForRoute() {
        if (newPage) return blogPost ? laneTitles.blogPage : laneTitles.newPage;
        return laneTitles[routeKey()] || laneTitles.change;
    }
    let problemsShownFor = null; // the step whose validation messages are on screen
    let problemSeq = 0;
    const INVALID_CLASS = 'aria-[invalid=true]:border-urgent';
    // The page address the governance ticks were given for. Coming back to the
    // gate for the same page finds them still ticked.
    let govAckFor = null;
    // True while a saved draft is being put back, so half-restored answers
    // aren't saved over it.
    let restoring = false;
    let pendingDraft = null; // applied once the restored site's pages have loaded
    // Set once the request is sent or cleared: a save still queued from the
    // last keystroke must not write the draft back on the way out.
    let draftClosed = false;

    // Both lanes are six steps, so the progress bar needs no special-casing.
    // A step maps to the panels it shows; the content lane folds the check
    // questions in with the requester's details at step 5.
    const lanePanels = {
        change:  { 1: ['site'], 2: ['page'], 3: ['changes'], 4: ['questions'], 5: ['details'], 6: ['review'] },
        content: { 1: ['site'], 2: ['page'], 3: ['brief'],   4: ['where'],     5: ['questions', 'details'], 6: ['review'] },
        issue:   { 1: ['site'], 2: ['page'], 3: ['issue'],   4: ['issue-where'], 5: ['questions', 'details'], 6: ['review'] },
        blog:    { 1: ['site'], 2: ['page'], 3: ['blog'],    4: ['questions'], 5: ['details'], 6: ['review'] },
    };

    const laneTitles = {
        change:  ['Select site', 'What you need', 'Describe changes', 'Check questions', 'Your details', 'Review & submit'],
        content: ['Select site', 'What you need', 'The brief', 'What it is and where it lives', 'Your details', 'Review & submit'],
        issue:   ['Select site', 'What you need', 'Tell us about it', 'Where it is', 'Your details', 'Review & submit'],
        newPage: ['Select site', 'What you need', 'Write the page', 'Check questions', 'Your details', 'Review & submit'],
        blog:    ['Select site', 'What you need', 'Your post', 'Check questions', 'Your details', 'Review & submit'],
        blogPage: ['Select site', 'What you need', 'Write the post', 'Check questions', 'Your details', 'Review & submit'],
    };

    const stepTitles = laneTitles.change;

    // DOM elements
    const steps = document.querySelectorAll('.wizard-step');
    const prevBtn = document.getElementById('prevBtn');
    const nextBtn = document.getElementById('nextBtn');
    const submitBtn = document.getElementById('submitBtn');
    const progressBar = document.getElementById('progressBar');
    const stepLabel = document.getElementById('stepLabel');
    const stepTitle = document.getElementById('stepTitle');

    const reviewBtn = document.getElementById('reviewBtn');

    // Set by the review step's Edit buttons: shows "Back to review" until the
    // review step is reached again.
    let returnToReview = false;
    // True while "Back to review" walks forward through the remaining steps.
    // The governance gate and reading-age warning pause the walk; their
    // continue buttons resume it.
    let fastForward = false;

    // Event listeners
    prevBtn.addEventListener('click', () => { if (currentStep > 1) { currentStep--; updateUI(); } });
    nextBtn.addEventListener('click', () => {
        fastForward = false;
        advance();
    });
    reviewBtn.addEventListener('click', () => {
        fastForward = true;
        resumeFastForward();
    });
    submitBtn.addEventListener('click', submitForm);
    document.getElementById('addItemBtn').addEventListener('click', addLineItem);

    // Move on one step, or say why not. Returns true if the step changed.
    function advance() {
        if (currentStep >= totalSteps) return false;
        if (!reportProblems(currentStep)) {
            fastForward = false;
            return false;
        }
        // Governance acknowledgement on leaving step 2 with a page chosen. New
        // content has no gate: its brief asks whether something similar exists.
        if (currentStep === 2 && lane === 'change' && !newPage && !governancePassed) {
            // Ticked already for this page: "Back to review" needn't stop here.
            if (fastForward && selectedPage && govAckFor === selectedPage.url) {
                governancePassed = true;
            } else {
                showGovernanceGate();
                return false;
            }
        }
        // Reading age warnings on leaving step 3: absolute (too high) and/or
        // changes that raise the reading age. Both share one panel + bypass.
        if (currentStep === 3 && !readingAgeBypass && showReadingAgeWarning()) {
            return false;
        }
        readingAgeBypass = false;
        currentStep++;
        updateUI();
        saveState();
        return true;
    }

    function resumeFastForward() {
        while (fastForward && currentStep < totalSteps) {
            if (!advance()) return;
        }
        fastForward = false;
    }

    function showReadingAgeWarning() {
        const offending = checkReadingAgeFields();
        const increased = checkReadingAgeIncreaseFields();
        if (offending.length === 0 && increased.length === 0) return false;

        const highSection = document.getElementById('readingAgeHighSection');
        if (offending.length > 0) {
            document.getElementById('readingAgeWarningList').innerHTML =
                offending.map(f => `<li>${esc(f.name)} (reading age: ${f.age})</li>`).join('');
            highSection.classList.remove('hidden');
        } else {
            highSection.classList.add('hidden');
        }

        const increaseSection = document.getElementById('readingAgeIncreaseSection');
        if (increased.length > 0) {
            document.getElementById('readingAgeIncreaseList').innerHTML =
                increased.map(f => `<li>${esc(f.name)} (reading age ${f.from} &rarr; ${f.to})</li>`).join('');
            increaseSection.classList.remove('hidden');
        } else {
            increaseSection.classList.add('hidden');
        }

        document.getElementById('navButtonGroup').classList.add('hidden');
        const warning = document.getElementById('readingAgeWarning');
        warning.classList.remove('hidden');
        // The buttons that had focus are now hidden; keep keyboard users in place.
        warning.setAttribute('tabindex', '-1');
        warning.focus();
        return true;
    }

    // Governance acknowledgement gate (leaving step 2)
    const governanceGate = document.getElementById('governanceGate');
    const govExistingChecks = document.getElementById('govExistingChecks');
    const govContinue = document.getElementById('govContinue');
    const govBack = document.getElementById('govBack');
    const govChecks = [...govExistingChecks.querySelectorAll('.gov-check')];

    function refreshGovContinue() {
        govContinue.disabled = !govChecks.every(c => c.checked);
    }

    function showGovernanceGate() {
        // Show the page being confirmed, with a way to look at it.
        const page = selectedPage || {};
        document.getElementById('govPageTitle').textContent = page.title || page.url || '';
        const link = document.getElementById('govPageLink');
        const href = pageHref(page.url);
        link.classList.toggle('hidden', !href);
        if (href) link.href = href;
        link.textContent = 'Open the page in a new tab';

        const remembered = !!selectedPage && govAckFor === selectedPage.url;
        govChecks.forEach(c => { c.checked = remembered; });
        refreshGovContinue();
        document.getElementById('navButtonGroup').classList.add('hidden');
        // It has its own way back, so the step's Back steps aside.
        prevBtn.classList.add('hidden');
        governanceGate.classList.remove('hidden');
        // The buttons that had focus are now hidden; keep keyboard users in place.
        (remembered ? govContinue : govChecks[0]).focus();
    }

    govChecks.forEach(c => c.addEventListener('change', () => {
        refreshGovContinue();
        if (!c.checked) govAckFor = null;
    }));

    govContinue.addEventListener('click', () => {
        governancePassed = true;
        govAckFor = selectedPage ? selectedPage.url : null;
        governanceGate.classList.add('hidden');
        document.getElementById('navButtonGroup').classList.remove('hidden');
        currentStep++;
        updateUI();
        saveState();
        resumeFastForward();
    });

    govBack.addEventListener('click', () => {
        fastForward = false;
        governanceGate.classList.add('hidden');
        document.getElementById('navButtonGroup').classList.remove('hidden');
        prevBtn.classList.toggle('hidden', currentStep === 1);
        nextBtn.focus();
    });

    // Reading age: "Continue anyway" bypass
    const raSubmitAnyway = document.getElementById('readingAgeSubmitAnyway');
    if (raSubmitAnyway) {
        raSubmitAnyway.addEventListener('click', function() {
            readingAgeBypass = true;
            document.getElementById('readingAgeWarning').classList.add('hidden');
            document.getElementById('navButtonGroup').classList.remove('hidden');
            currentStep++;
            updateUI();
            saveState();
            resumeFastForward();
        });
    }

    // Self-service access request handler
    document.getElementById('ssSubmitBtn').addEventListener('click', submitSelfServiceRequest);

    async function submitSelfServiceRequest() {
        const ssBtn = document.getElementById('ssSubmitBtn');
        const ssError = document.getElementById('ssError');
        const ssSuccess = document.getElementById('ssSuccess');
        ssBtn.disabled = true;
        ssBtn.textContent = 'Submitting...';
        ssError.classList.add('hidden');
        ssSuccess.classList.add('hidden');

        const pageUrl = selectedPage ? selectedPage.url : '';
        const pageTitle = selectedPage ? selectedPage.title : '';
        // Use the selected CPT tab — a page selection isn't needed for access requests
        const cptSlug = getCurrentCptSlug() || '';

        const payload = {
            site_id: parseInt(document.getElementById('siteSelect').value),
            page_url: pageUrl || 'self-service-access-request',
            page_title: pageTitle || null,
            cpt_slug: cptSlug,
            is_new_page: false,
            request_type: 'access',
            requester_name: document.getElementById('ssName').value.trim(),
            requester_email: document.getElementById('ssEmail').value.trim(),
            requester_phone: null,
            requester_role: null,
            access_recipient_name: document.getElementById('ssAccessName').value.trim(),
            access_recipient_email: document.getElementById('ssAccessEmail').value.trim(),
            priority: 'normal',
            check_answers: [],
            deadline_date: null,
            deadline_reason: null,
            items: [{
                action_type: 'access_request',
                content_area: 'Access Request',
                description: document.getElementById('ssReason').value.trim(),
                files: [],
            }],
        };

        try {
            const res = await fetch('{{ route("submit") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json',
                },
                body: JSON.stringify(payload),
            });

            const data = await res.json();

            if (data.success) {
                draftClosed = true;
                sessionStorage.removeItem(STORAGE_KEY);
                window.location.href = data.redirect;
            } else if (data.errors) {
                const msgs = Object.values(data.errors).flat().join('\n');
                ssError.textContent = msgs;
                ssError.classList.remove('hidden');
            } else {
                throw new Error(data.message || 'Submission failed.');
            }
        } catch (err) {
            ssError.textContent = err.message;
            ssError.classList.remove('hidden');
        } finally {
            ssBtn.disabled = false;
            ssBtn.textContent = 'Request access';
        }
    }

    // Searchable site dropdown: an ARIA combobox. Type to filter, arrow keys
    // to move through the list, Enter to choose, Escape to close.
    const siteSearchInput = document.getElementById('siteSearch');
    const siteOptionsEl = document.getElementById('siteOptions');
    const siteNoMatch = document.getElementById('siteNoMatch');
    const siteStatus = document.getElementById('siteStatus');
    const siteHidden = document.getElementById('siteSelect');
    const allSiteOptions = [...document.querySelectorAll('.site-option')];
    let activeSiteOption = null;

    function visibleSiteOptions() {
        return allSiteOptions.filter(o => !o.classList.contains('hidden'));
    }

    function openSiteOptions() {
        filterSiteOptions();
        siteSearchInput.setAttribute('aria-expanded', 'true');
    }

    function closeSiteOptions() {
        siteOptionsEl.classList.add('hidden');
        siteNoMatch.classList.add('hidden');
        siteSearchInput.setAttribute('aria-expanded', 'false');
        setActiveSiteOption(null);
    }

    function setActiveSiteOption(opt) {
        activeSiteOption = opt;
        allSiteOptions.forEach(o => o.classList.toggle('bg-primary/10', o === opt));
        if (opt) {
            siteSearchInput.setAttribute('aria-activedescendant', opt.id);
            if (opt.scrollIntoView) opt.scrollIntoView({ block: 'nearest' });
        } else {
            siteSearchInput.removeAttribute('aria-activedescendant');
        }
    }

    function chooseSite(opt) {
        const changed = siteHidden.value !== opt.dataset.value;
        siteHidden.value = opt.dataset.value;
        siteSearchInput.value = opt.dataset.label;
        allSiteOptions.forEach(o => o.setAttribute('aria-selected', o === opt ? 'true' : 'false'));
        closeSiteOptions();
        // A page from the previous site would otherwise ride along unseen.
        if (changed) {
            selectedPage = null;
            // The content's main home follows the new site until it's chosen again.
            delete document.getElementById('contentHomeSite').dataset.chosen;
        }
        loadSitePages(opt.dataset.value);
        checkStepValid();
    }

    siteSearchInput.addEventListener('focus', openSiteOptions);

    siteSearchInput.addEventListener('input', () => {
        // If user edits text after selecting, clear the selection
        siteHidden.value = '';
        allSiteOptions.forEach(o => o.setAttribute('aria-selected', 'false'));
        openSiteOptions();
        checkStepValid();
    });

    siteSearchInput.addEventListener('keydown', (e) => {
        const options = visibleSiteOptions();
        const at = options.indexOf(activeSiteOption);
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            e.preventDefault();
            if (siteSearchInput.getAttribute('aria-expanded') !== 'true') openSiteOptions();
            if (!options.length) return;
            const next = e.key === 'ArrowDown'
                ? (at + 1) % options.length
                : (at <= 0 ? options.length - 1 : at - 1);
            setActiveSiteOption(options[next]);
        } else if (e.key === 'Enter') {
            e.preventDefault();
            // Enter on a typed name works when it narrows to one site.
            const pick = activeSiteOption && options.includes(activeSiteOption)
                ? activeSiteOption
                : (options.length === 1 ? options[0] : null);
            if (pick) chooseSite(pick);
            else if (siteSearchInput.getAttribute('aria-expanded') !== 'true') openSiteOptions();
        } else if (e.key === 'Escape') {
            if (siteSearchInput.getAttribute('aria-expanded') === 'true') {
                e.preventDefault();
                closeSiteOptions();
            }
        } else if (e.key === 'Tab') {
            closeSiteOptions();
        }
    });

    document.addEventListener('click', (e) => {
        if (!document.getElementById('siteDropdown').contains(e.target)) {
            closeSiteOptions();
        }
    });

    allSiteOptions.forEach(opt => {
        opt.addEventListener('click', () => chooseSite(opt));
    });

    function filterSiteOptions() {
        const q = siteSearchInput.value.toLowerCase();
        allSiteOptions.forEach(opt => {
            const match = opt.dataset.label.toLowerCase().includes(q);
            opt.classList.toggle('hidden', !match);
        });
        const count = visibleSiteOptions().length;
        siteOptionsEl.classList.toggle('hidden', count === 0);
        siteNoMatch.classList.toggle('hidden', count > 0);
        if (!visibleSiteOptions().includes(activeSiteOption)) setActiveSiteOption(null);
        siteStatus.textContent = count === 0
            ? 'No websites match.'
            : `${count} ${count === 1 ? 'website' : 'websites'} available. Use the up and down arrows to choose.`;
    }

    // ---- Lane selection and the content lane ----

    function setLane(next, asNewPage = false) {
        lane = next;
        newPage = next === 'change' && asNewPage;
        document.querySelectorAll('.lane-option').forEach(el => {
            const on = el.dataset.lane === laneCard();
            el.classList.toggle('border-primary', on);
            el.classList.toggle('border-2', on);
            el.classList.toggle('bg-primary/5', on);
            el.classList.toggle('border-line', !on);
            el.classList.toggle('bg-white', !on);
            const input = el.querySelector('input[name="wizard_lane"]');
            if (input) input.checked = on;
            const title = el.querySelector('.lane-title');
            if (title) title.classList.toggle('text-primary', on);
        });
        // "Suggest an improvement" is a quiet line, not a card, until it's chosen.
        document.querySelectorAll('.lane-option-quiet').forEach(el => {
            const on = el.dataset.lane === laneCard();
            el.classList.toggle('border-primary', on);
            el.classList.toggle('bg-primary/5', on);
            el.classList.toggle('border-transparent', !on);
            const input = el.querySelector('input[name="wizard_lane"]');
            if (input) input.checked = on;
        });
        document.getElementById('switchedToFix').classList.add('hidden');
        document.getElementById('lanePickerWrap').classList.toggle('hidden', next !== 'change' || newPage);
        document.getElementById('laneNewPage').classList.toggle('hidden', !newPage);
        if (newPage) renderNewPageTypes();
        document.getElementById('laneContentPreview').classList.toggle('hidden', next !== 'content' || blogPost);
        document.getElementById('brokenCheck').classList.toggle('hidden', !(next === 'issue' && issueKind === 'bug'));
        if (next !== 'change' || newPage) {
            selectedPage = null;
            markSelectedPage();
        }
        governancePassed = false;
        updateQuestionsForLane();
        syncNavForAccessForm();
        checkStepValid();
        saveState();
    }

    // ---- Bugs and ideas ----

    function isIssueLane() {
        return lane === 'issue';
    }

    // "Is it the information on the page that's wrong?", asked before a bug
    // report: wrong information is a page fix, which goes through approval.
    function setBrokenCheck(value) {
        document.querySelectorAll('input[name="broken_check"]').forEach(r => {
            r.checked = r.value === value;
            const card = r.closest('.broken-check-option');
            card.classList.toggle('border-primary', r.checked);
            card.classList.toggle('bg-primary/5', r.checked);
            card.classList.toggle('border-line', !r.checked);
            card.classList.toggle('bg-white', !r.checked);
        });
    }

    function switchToPageFix() {
        setBrokenCheck(null);
        chooseLaneCard('change');
        const note = document.getElementById('switchedToFix');
        note.classList.remove('hidden');
        note.textContent = "That's a page fix, so we've switched you to \"Fix or update a page\". Choose the page below.";
        // The radio that was answered is now hidden, so focus moves to the page list.
        const target = document.getElementById('pageSearchWrap').classList.contains('hidden')
            ? document.querySelector('#pageList input')
            : document.getElementById('pageSearch');
        target?.focus();
    }

    document.querySelectorAll('input[name="broken_check"]').forEach(r => {
        r.addEventListener('change', function () {
            if (!this.checked) return;
            if (this.value === 'content') {
                switchToPageFix();
                return;
            }
            setBrokenCheck(this.value);
            checkStepValid();
            saveState();
        });
    });

    // The two kinds share steps 3 and 4; this shows the questions for one.
    function applyIssueKind(kind) {
        issueKind = kind;
        const bug = kind !== 'idea';
        document.getElementById('issueBugFields').classList.toggle('hidden', !bug);
        document.getElementById('issueIdeaFields').classList.toggle('hidden', bug);
        document.getElementById('issueBugExtras').classList.toggle('hidden', !bug);
        document.getElementById('issueIdeaExtras').classList.toggle('hidden', bug);
        document.getElementById('issueHeading').textContent = bug ? "Tell us what's wrong" : 'Tell us your idea';
        document.getElementById('issueIntro').textContent = bug
            ? 'The more we know about what happened, the quicker we can find it.'
            : "What it would help people do matters more to us than how it should work.";
        document.getElementById('issueSummaryLabel').firstChild.textContent = bug
            ? "What's wrong, in a sentence? "
            : 'What would you like, in a sentence? ';
        document.getElementById('issueSummary').placeholder = bug
            ? 'e.g. The referral form goes blank when I press Submit'
            : 'e.g. Show clinic opening times on each service page';
        document.getElementById('issueWhereIntro').textContent = bug
            ? 'So we can see it for ourselves.'
            : 'Where it would go, and anything that helps explain it.';
        document.getElementById('issueUploadLabel').firstChild.textContent = bug ? 'A screenshot or video ' : 'Anything that helps explain it ';
        document.getElementById('issueUploadLabel').lastElementChild.textContent = bug ? '(optional, but it helps most)' : '(optional)';
        document.getElementById('issueUploadHelp').textContent = bug
            ? 'A picture of what you saw saves more back-and-forth than anything else.'
            : 'A sketch, a screenshot of something similar, or a document.';
    }

    document.querySelectorAll('input[name="issue_where"]').forEach(r => {
        r.addEventListener('change', function () {
            document.getElementById('issueUrlWrap').classList.toggle('hidden', this.value !== 'page');
            if (this.value === 'page') document.getElementById('issueUrlInput').focus();
            checkStepValid();
            saveState();
        });
    });

    ['issueSummary', 'bugWhatHappened', 'bugExpected', 'ideaProblem', 'ideaWorkaround', 'ideaDriver',
     'issueUrlInput', 'bugBrowser', 'bugErrorMessage', 'ideaExampleUrl'].forEach(id => {
        document.getElementById(id).addEventListener('input', () => { checkStepValid(); saveState(); });
    });
    document.querySelectorAll('input[name="bug_frequency"], input[name="bug_affects"], input[name="bug_device"]').forEach(r => {
        r.addEventListener('change', () => { checkStepValid(); saveState(); });
    });
    document.querySelectorAll('.idea-audience').forEach(cb => {
        cb.addEventListener('change', function () {
            const chip = this.parentElement.querySelector('.audience-chip');
            chip.classList.toggle('bg-primary', this.checked);
            chip.classList.toggle('text-white', this.checked);
            chip.classList.toggle('font-semibold', this.checked);
            chip.classList.toggle('bg-sunk', !this.checked);
            chip.classList.toggle('text-ink-2', !this.checked);
            checkStepValid();
            saveState();
        });
    });

    // Where the person is looking at this form from. Often not where they saw
    // the bug, so it is only a starting point they can change.
    function guessDevice() {
        const ua = navigator.userAgent || '';
        if (/iPad|Tablet/i.test(ua) || (/Macintosh/.test(ua) && navigator.maxTouchPoints > 1)) return 'tablet';
        if (/Mobi|Android|iPhone/i.test(ua)) return 'phone';
        return 'computer';
    }

    function guessBrowser() {
        const ua = navigator.userAgent || '';
        const browser = /Edg\//.test(ua) ? 'Edge'
            : /Firefox\//.test(ua) ? 'Firefox'
            : /Chrome\//.test(ua) ? 'Chrome'
            : /Safari\//.test(ua) ? 'Safari'
            : '';
        const os = /Windows/.test(ua) ? 'Windows'
            : /iPhone|iPad/.test(ua) ? 'iOS'
            : /Android/.test(ua) ? 'Android'
            : /Mac OS X/.test(ua) ? 'Mac'
            : /Linux/.test(ua) ? 'Linux'
            : '';
        return [browser, os].filter(Boolean).join(' on ');
    }

    function prefillDevice() {
        if (!document.querySelector('input[name="bug_device"]:checked')) {
            const radio = document.querySelector(`input[name="bug_device"][value="${guessDevice()}"]`);
            if (radio) radio.checked = true;
        }
        const browser = document.getElementById('bugBrowser');
        if (!browser.value) browser.value = guessBrowser();
    }

    function collectIssue() {
        const val = id => stripTags(document.getElementById(id).value).trim();
        const radio = name => document.querySelector(`input[name="${name}"]:checked`)?.value || null;
        const base = { summary: val('issueSummary') };
        if (issueKind === 'idea') {
            return {
                ...base,
                problem: val('ideaProblem'),
                audience: [...document.querySelectorAll('.idea-audience:checked')].map(cb => cb.value),
                workaround: val('ideaWorkaround') || null,
                driver: val('ideaDriver') || null,
                example_url: val('ideaExampleUrl') ? normalisePastedUrl(val('ideaExampleUrl')) : null,
            };
        }
        return {
            ...base,
            what_happened: val('bugWhatHappened'),
            expected: val('bugExpected'),
            frequency: radio('bug_frequency'),
            affects: radio('bug_affects'),
            device: radio('bug_device'),
            browser: val('bugBrowser') || null,
            error_message: val('bugErrorMessage') || null,
        };
    }

    // The page it is about, or the whole-site marker the server expects.
    function issuePageUrl() {
        const where = document.querySelector('input[name="issue_where"]:checked')?.value;
        if (where !== 'page') return 'whole-site';
        const raw = document.getElementById('issueUrlInput').value.trim();
        return raw ? new URL(normalisePastedUrl(raw)).href : '';
    }

    const issueFileInput = document.getElementById('issueFileInput');
    issueFileInput.addEventListener('change', function () {
        uploadBriefFiles([...this.files]);
        this.value = '';
    });
    const issueDropzone = document.getElementById('issueDropzone');
    ['dragover', 'dragenter'].forEach(ev => issueDropzone.addEventListener(ev, e => {
        e.preventDefault();
        issueDropzone.classList.add('border-primary');
    }));
    ['dragleave', 'drop'].forEach(ev => issueDropzone.addEventListener(ev, e => {
        e.preventDefault();
        issueDropzone.classList.remove('border-primary');
    }));
    issueDropzone.addEventListener('drop', e => uploadBriefFiles([...e.dataTransfer.files]));

    document.querySelectorAll('.lane-option, .lane-option-quiet').forEach(el => {
        el.addEventListener('click', () => chooseLaneCard(el.dataset.lane));
        // Arrow keys move between the (visually hidden) radios without a click.
        el.querySelector('input[name="wizard_lane"]')?.addEventListener('change', function () {
            if (this.checked && laneCard() !== el.dataset.lane) chooseLaneCard(el.dataset.lane);
        });
    });

    ['change', 'input'].forEach(ev => {
        // The page type decides which parts of the page there are to write.
        document.getElementById('newPageCpt').addEventListener(ev, () => { refreshAllContentAreaFields(); renderNewPageGroup(); checkStepValid(); saveState(); });
        document.getElementById('newPageTitle').addEventListener(ev, () => { checkStepValid(); saveState(); });
    });

    document.getElementById('step2ChangeSite').addEventListener('click', () => {
        currentStep = 1;
        updateUI();
    });

    function selectedSiteName() {
        const opt = document.querySelector(`.site-option[data-value="${document.getElementById('siteSelect').value}"]`);
        return opt ? opt.dataset.label : (document.getElementById('siteSearch').value || '');
    }

    function renderStep2SiteChip() {
        const chip = document.getElementById('step2SiteChip');
        if (chip) chip.textContent = selectedSiteName();
        const desc = document.getElementById('laneContentDesc');
        desc.dataset.brief = desc.dataset.brief || desc.textContent;
        const designer = siteHasContentDesigner();
        desc.textContent = designer ? desc.dataset.brief : "A page that doesn't exist yet. You'll write the copy for it.";
        // "Submit a blog post" is only for a site with a blog.
        document.getElementById('laneBlogCard').classList.toggle('hidden', !siteHasBlog());
        if (blogPost && !siteHasBlog()) {
            blogPost = false;
            setLane(null);
            return;
        }
        if (designer && newPage) setLane('content');
        else if (!designer && lane === 'content') setLane('change', true);
    }

    const contentHomeSelect = document.getElementById('contentHomeSite');

    // The content's main home: the step 1 site unless someone picks another.
    function contentHomeId() {
        return contentHomeSelect.value || document.getElementById('siteSelect').value;
    }

    function renderWhereItLives(keepChecked = null) {
        if (!contentHomeSelect.dataset.chosen) {
            contentHomeSelect.value = document.getElementById('siteSelect').value;
        }
        renderAdditionalSites(keepChecked);
    }

    // The page type each kind of new content becomes.
    const KIND_TYPES = @json($kindTypes ?? []);
    // Websites in the group someone has unticked, so a rebuild doesn't tick them
    // again; and ones ticked only because they're in the group, which are
    // unticked again if it stops being a need.
    const groupUnticked = new Set();
    const groupDefaulted = new Set();

    // The group whose websites this goes live on: the main home's group, when
    // the content is the type that group shares (a need).
    function sharedGroup() {
        const home = document.querySelector(`.site-option[data-value="${contentHomeId()}"]`);
        const kind = document.querySelector('input[name="content_type"]:checked')?.value;
        if (!home || !home.dataset.groupId || !kind || KIND_TYPES[kind] !== home.dataset.groupType) return null;
        return { id: home.dataset.groupId, name: home.dataset.groupName };
    }

    function siteCheckbox(o, on) {
        return `
                <label class="flex items-center gap-3 p-3 border border-line rounded-lg cursor-pointer bg-white">
                    <input type="checkbox" class="additional-site h-4 w-4 rounded border-line accent-primary" value="${esc(o.dataset.value)}"${on ? ' checked' : ''}>
                    <span class="text-sm font-semibold text-ink-2">${esc(o.querySelector('span').textContent)}</span>
                    <span class="text-xs text-ink-3">${esc(o.dataset.domain || '')}</span>
                </label>`;
    }

    // Rebuilt whenever the home or the kind of content changes, so the home is
    // never offered as one of its own extra sites. Ticks survive the rebuild.
    // Given keepChecked (a saved draft), exactly those are ticked.
    function renderAdditionalSites(keepChecked = null) {
        const homeId = contentHomeId();
        const group = sharedGroup();
        const checked = new Set(keepChecked ? keepChecked.map(String) : collectAdditionalSiteIds().map(String));
        const others = [...document.querySelectorAll('.site-option')].filter(o => o.dataset.value !== homeId);
        const inGroup = group ? others.filter(o => o.dataset.groupId === group.id) : [];
        const rest = others.filter(o => !inGroup.includes(o));

        const wasDefaulted = new Set(groupDefaulted);
        groupDefaulted.clear();
        if (keepChecked) {
            inGroup.forEach(o => { if (!checked.has(o.dataset.value)) groupUnticked.add(o.dataset.value); });
        } else {
            // No longer the group's: a website ticked only for that goes back to unticked.
            wasDefaulted.forEach(id => { if (!inGroup.some(o => o.dataset.value === id)) checked.delete(id); });
            inGroup.forEach(o => {
                const id = o.dataset.value;
                if (!groupUnticked.has(id) && (!checked.has(id) || wasDefaulted.has(id))) groupDefaulted.add(id);
            });
        }

        const block = document.getElementById('groupSitesBlock');
        block.classList.toggle('hidden', inGroup.length === 0);
        block.querySelectorAll('[data-group-name]').forEach(el => { el.textContent = group ? group.name : ''; });
        document.getElementById('groupSites').innerHTML = inGroup
            .map(o => siteCheckbox(o, !groupUnticked.has(o.dataset.value))).join('');
        document.querySelector('[data-other-label]').textContent = inGroup.length ? 'Any other website' : 'Might also work on';

        document.getElementById('additionalSites').innerHTML = rest
            .map(o => siteCheckbox(o, checked.has(o.dataset.value))).join('')
            || '<p class="text-sm text-ink-3">There are no other sites to share this with.</p>';

        document.querySelectorAll('.additional-site').forEach(cb =>
            cb.addEventListener('change', () => {
                if (cb.closest('#groupSites')) {
                    cb.checked ? groupUnticked.delete(cb.value) : groupUnticked.add(cb.value);
                    groupDefaulted.delete(cb.value);
                }
                updateSharedNotice(); checkStepValid(); saveState();
            }));
        updateSharedNotice();
    }

    contentHomeSelect.addEventListener('change', () => {
        contentHomeSelect.dataset.chosen = '1';
        renderAdditionalSites();
        saveState();
    });

    function contentHomeName() {
        const opt = contentHomeSelect.selectedOptions && contentHomeSelect.selectedOptions[0];
        return opt ? opt.textContent.trim() : selectedSiteName();
    }

    function updateSharedNotice() {
        const extra = document.querySelectorAll('.additional-site:checked').length;
        const notice = document.getElementById('sharedContentNotice');
        notice.classList.toggle('hidden', extra === 0);
        document.getElementById('sharedSiteCount').textContent = extra + 1;
    }

    function collectAdditionalSiteIds() {
        return [...document.querySelectorAll('.additional-site:checked')].map(cb => parseInt(cb.value));
    }

    function collectBrief() {
        const exists = document.querySelector('input[name="brief_exists"]:checked');
        return {
            achieve: stripTags(document.getElementById('briefAchieve').value),
            audience: [...document.querySelectorAll('.brief-audience:checked')].map(cb => cb.value),
            know_or_do: stripTags(document.getElementById('briefKnowOrDo').value),
            measure: stripTags(document.getElementById('briefMeasure').value) || null,
            already_exists: exists ? exists.value : null,
            already_exists_detail: exists && exists.value === 'yes'
                ? stripTags(document.getElementById('briefExistsDetail').value) : null,
        };
    }

    // Audience chips are checkboxes styled as pills.
    document.querySelectorAll('.brief-audience').forEach(cb => {
        cb.addEventListener('change', function () {
            const chip = this.parentElement.querySelector('.audience-chip');
            chip.classList.toggle('bg-primary', this.checked);
            chip.classList.toggle('text-white', this.checked);
            chip.classList.toggle('font-semibold', this.checked);
            chip.classList.toggle('bg-sunk', !this.checked);
            chip.classList.toggle('text-ink-2', !this.checked);
            checkStepValid();
            saveState();
        });
    });

    document.querySelectorAll('input[name="brief_exists"]').forEach(r => {
        r.addEventListener('change', function () {
            document.getElementById('briefExistsDetailWrap').classList.toggle('hidden', this.value !== 'yes');
            // Saying "yes" turns the uploader into an invitation to attach the thing.
            document.getElementById('briefUploadHelp').textContent = this.value === 'yes'
                ? "If the thing that already exists is a document, upload it here — or anything else worth reading first."
                : "Draft wording, a service spec, or the leaflet you're replacing.";
            checkStepValid();
            saveState();
        });
    });

    // ---- Brief attachments ----
    // One uploader serving both jobs: evidence for "it already exists", and
    // anything else worth reading first.
    let briefFiles = [];

    let briefUploading = []; // { name } for each file still in flight

    // Bugs and ideas attach files through the same uploader, shown on their
    // own step.
    // A blog post's pictures and documents go through it too.
    function fileSlot() {
        return isIssueLane() ? 'issue' : routeKey() === 'blog' ? 'blog' : 'brief';
    }

    function briefFileListEl() {
        return document.getElementById(fileSlot() + 'FileList');
    }

    function renderBriefFiles() {
        ['brief', 'issue', 'blog'].filter(slot => slot !== fileSlot())
            .forEach(slot => { document.getElementById(slot + 'FileList').innerHTML = ''; });
        const list = briefFileListEl();
        list.innerHTML = briefFiles.map(f => `
            <div class="flex items-center justify-between bg-sunk rounded-lg px-3 py-2" data-filename="${esc(f.filename)}">
                <span class="text-sm text-ink-2 truncate mr-2">${esc(f.original_name)}</span>
                <button type="button" class="brief-file-remove text-urgent hover:text-urgent text-xs font-medium flex-shrink-0" aria-label="Remove ${esc(f.original_name)}">Remove</button>
            </div>`).join('') + briefUploading.map(u => uploadingRowHtml(u.name)).join('');
        list.querySelectorAll('.brief-file-remove').forEach(btn => {
            btn.addEventListener('click', () => {
                const name = btn.closest('[data-filename]').dataset.filename;
                discardUploads(briefFiles.filter(f => f.filename === name));
                briefFiles = briefFiles.filter(f => f.filename !== name);
                renderBriefFiles();
            });
        });
        checkStepValid();
    }

    function briefFileError(msg) {
        const el = document.getElementById(fileSlot() + 'FileError');
        el.textContent = msg;
        el.classList.toggle('hidden', !msg);
    }

    async function uploadBriefFiles(files) {
        briefFileError('');
        for (const file of files) {
            if (briefFiles.length >= 5) { briefFileError('Five files is the maximum.'); return; }
            const rules = uploadRules[fileSlot()];
            if (file.size > rules.max_bytes) { briefFileError(`${file.name} is larger than ${rules.max_mb}MB.`); continue; }

            const pending = { name: file.name };
            briefUploading.push(pending);
            renderBriefFiles();
            const { data, error } = await postUpload(file, fileSlot());
            if (data) briefFiles.push(data);
            else briefFileError(error);
            briefUploading = briefUploading.filter(u => u !== pending);
            renderBriefFiles();
        }
    }

    const briefFileInput = document.getElementById('briefFileInput');
    if (briefFileInput) {
        briefFileInput.addEventListener('change', function () {
            uploadBriefFiles([...this.files]);
            this.value = '';
        });
    }

    document.getElementById('blogFileInput').addEventListener('change', function () {
        uploadBriefFiles([...this.files]);
        this.value = '';
    });
    const blogDropzone = document.getElementById('blogDropzone');
    ['dragover', 'dragenter'].forEach(ev => blogDropzone.addEventListener(ev, e => {
        e.preventDefault();
        blogDropzone.classList.add('border-primary');
    }));
    ['dragleave', 'drop'].forEach(ev => blogDropzone.addEventListener(ev, e => {
        e.preventDefault();
        blogDropzone.classList.remove('border-primary');
    }));
    blogDropzone.addEventListener('drop', e => uploadBriefFiles([...e.dataTransfer.files]));
    ['blogTitle', 'blogBody'].forEach(id => {
        document.getElementById(id).addEventListener('input', () => { checkStepValid(); saveState(); });
    });

    const briefDropzone = document.getElementById('briefDropzone');
    if (briefDropzone) {
        ['dragover', 'dragenter'].forEach(ev => briefDropzone.addEventListener(ev, e => {
            e.preventDefault();
            briefDropzone.classList.add('border-primary');
        }));
        ['dragleave', 'drop'].forEach(ev => briefDropzone.addEventListener(ev, e => {
            e.preventDefault();
            briefDropzone.classList.remove('border-primary');
        }));
        briefDropzone.addEventListener('drop', e => uploadBriefFiles([...e.dataTransfer.files]));
    }

    // The queue's business case: catch a duplicate at the moment someone is
    // about to ask for one, rather than three weeks later.
    let duplicateTimer = null;
    function searchDuplicates() {
        const term = document.getElementById('briefAchieve').value.trim();
        const wrap = document.getElementById('briefDuplicateMatches');
        const list = document.getElementById('briefDuplicateList');
        if (term.length < 6) { wrap.classList.add('hidden'); return; }

        clearTimeout(duplicateTimer);
        duplicateTimer = setTimeout(async () => {
            try {
                // The whole sentence goes: the server picks out the words that
                // matter and matches them against titles.
                const res = await fetch(`/api/suggestions/search?q=${encodeURIComponent(term.slice(0, 500))}`);
                const data = await res.json();
                if (!data.results || data.results.length === 0) { wrap.classList.add('hidden'); return; }
                list.innerHTML = data.results.map(r => `
                    <p class="text-xs text-ink-2">
                        <a href="${esc(r.url || '/suggestions?q=' + encodeURIComponent(r.title))}" target="_blank" rel="noopener" class="text-primary underline">${esc(r.title)}</a>
                        — ${r.live ? '<strong class="font-semibold text-ink-2">Live</strong>' : esc(r.status)}${(r.sites || []).length ? ' · ' + esc(r.sites.join(', ')) : ''}
                    </p>`).join('');
                wrap.classList.remove('hidden');
            } catch (e) { wrap.classList.add('hidden'); }
        }, 400);
    }
    document.getElementById('briefAchieve').addEventListener('input', searchDuplicates);

    ['briefAchieve', 'briefKnowOrDo', 'briefMeasure', 'briefExistsDetail'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.addEventListener('input', () => { checkStepValid(); saveState(); });
    });

    document.querySelectorAll('input[name="content_type"]').forEach(r => {
        r.addEventListener('change', function () {
            document.querySelectorAll('.content-type-option').forEach(el => {
                const on = el.contains(this);
                el.classList.toggle('border-primary', on);
                el.classList.toggle('border-2', on);
                el.classList.toggle('bg-primary/5', on);
                el.classList.toggle('border-line', !on);
            });
            // A need on a website in a group goes on the group's other websites.
            renderAdditionalSites();
            checkStepValid();
            saveState();
        });
    });

    document.getElementById('pageSearch').addEventListener('input', filterPages);

    // ---- Addresses typed for a fault report or an idea ----
    // A change is only ever to a page from the site's list; there is no
    // pasting an address for one.

    // A bare "www.example.org/page" is what people often copy; read it as https.
    function normalisePastedUrl(value) {
        const v = (value || '').trim();
        if (!v) return '';
        return /^[a-z][a-z0-9+.-]*:/i.test(v) ? v : 'https://' + v.replace(/^\/+/, '');
    }

    // Must be an http(s) page on the chosen site or one of its subdomains,
    // matching the server's check. Returns what's wrong, or null.
    function pastedUrlProblem(value) {
        const domain = selectedSiteDomain();
        let url;
        try { url = new URL(normalisePastedUrl(value)); } catch (e) { url = null; }
        if (!url || !/^https?:$/.test(url.protocol) || !url.hostname.includes('.')) {
            return 'Enter the full page address, like https://' + (domain || 'example.org') + '/page';
        }
        const base = domain.toLowerCase().replace(/:\d+$/, '').replace(/^www\./, '');
        const host = url.hostname.toLowerCase().replace(/\.$/, '');
        if (base && host !== base && !host.endsWith('.' + base)) {
            return `That address isn't on ${domain}. Paste the address of a page on this website.`;
        }
        return null;
    }

    // Step 5 inputs
    ['requesterName', 'requesterEmail'].forEach(id => {
        document.getElementById(id).addEventListener('input', checkStepValid);
    });

    // ---- Check questions ----
    // Each question applies to change requests, new content, or both.
    // Bugs and ideas have their own category; "both" means change and content.
    function questionAppliesToLane(group) {
        const appliesTo = group.dataset.appliesTo || 'change';
        if (lane === 'issue') return appliesTo === 'issue';
        return appliesTo === 'both' || appliesTo === (lane || 'change');
    }

    function laneQuestionGroups() {
        return [...document.querySelectorAll('.question-group')].filter(questionAppliesToLane);
    }

    function updateQuestionsForLane() {
        document.querySelectorAll('.question-group').forEach(group => {
            group.classList.toggle('hidden', !questionAppliesToLane(group));
            updateCheckNote(group);
        });
    }

    // A failing answer stops a change going straight to approval. Say so,
    // rather than let the request quietly take longer. Content never goes
    // straight to approval, so the note would mislead there.
    function updateCheckNote(group) {
        const note = group.querySelector('.check-note');
        if (!note) return;
        const checked = group.querySelector('input[type="radio"]:checked');
        const canPass = !!group.querySelector('input[type="radio"][data-pass="1"]');
        const fails = (lane === 'change' || lane === null) && canPass && !!checked && checked.dataset.pass !== '1';
        note.textContent = fails
            ? 'Requests without this need an extra review before they go ahead, so yours may take longer.'
            : '';
        note.classList.toggle('hidden', !fails);
    }

    document.querySelectorAll('#checkQuestions input[type="radio"]').forEach(radio => {
        radio.addEventListener('change', () => {
            updateCheckNote(radio.closest('.question-group'));
            checkStepValid();
        });
    });

    // Deadline toggle
    document.querySelectorAll('input[name="has_deadline"]').forEach(radio => {
        radio.addEventListener('change', function() {
            document.getElementById('deadlineFields').classList.toggle('hidden', this.value !== 'yes');
            checkStepValid();
        });
    });
    document.getElementById('deadlineDate').addEventListener('input', checkStepValid);
    document.getElementById('deadlineReason').addEventListener('input', checkStepValid);

    function updateUI({ moveFocus = true } = {}) {
        const panels = (lanePanels[routeKey()] || lanePanels.change)[currentStep] || [];
        steps.forEach((step) => {
            step.classList.toggle('hidden', !panels.includes(step.dataset.panel));
        });

        // Messages belong to the step that raised them.
        clearProblems();

        prevBtn.classList.toggle('hidden', currentStep === 1);
        nextBtn.classList.toggle('hidden', currentStep === totalSteps);
        submitBtn.classList.toggle('hidden', currentStep !== totalSteps);

        if (currentStep === totalSteps) returnToReview = false;
        reviewBtn.classList.toggle('hidden', !returnToReview || currentStep === 1);

        progressBar.style.width = ((currentStep / totalSteps) * 100) + '%';
        stepLabel.textContent = `Step ${currentStep} of ${totalSteps}`;
        stepTitle.textContent = titlesForRoute()[currentStep - 1];
        // The six named steps: done, this one, and those still to come.
        document.querySelectorAll('[data-step-chip]').forEach(chip => {
            const n = Number(chip.dataset.stepChip);
            chip.dataset.state = n < currentStep ? 'done' : (n === currentStep ? 'now' : 'next');
            chip.querySelector('[data-step-chip-title]').textContent = titlesForRoute()[n - 1];
        });

        if (currentStep === 2) {
            renderStep2SiteChip();
        }
        if (currentStep === 3 && lane !== 'content' && lane !== 'issue') {
            updateStep3Flow();
        }
        if (lane === 'issue' && currentStep === 4) {
            document.querySelectorAll('.issue-site-name').forEach(el => { el.textContent = selectedSiteName(); });
            if (issueKind === 'bug') prefillDevice();
            renderBriefFiles();
        }
        if (lane === 'content' && currentStep === 4 && !blogPost) {
            renderWhereItLives();
        }
        if (routeKey() === 'blog' && currentStep === 3) {
            renderBriefFiles();
        }
        // For a blog post the date that matters is when it goes live.
        document.getElementById('hasDeadlineLabel').firstChild.textContent = blogPost
            ? 'Does it need to go live by a particular date? '
            : 'Is this needed by a specific date? ';

        if (currentStep === totalSteps) {
            buildReview();
        }

        // Reset reading age bypass when navigating between steps
        readingAgeBypass = false;
        const raWarning = document.getElementById('readingAgeWarning');
        if (raWarning) raWarning.classList.add('hidden');
        const navBtnGroup = document.getElementById('navButtonGroup');
        if (navBtnGroup) navBtnGroup.classList.remove('hidden');

        // Reset governance gate; require re-acknowledgement whenever step 2 is shown
        const govGate = document.getElementById('governanceGate');
        if (govGate) govGate.classList.add('hidden');
        if (currentStep === 2) governancePassed = false;

        updateQuestionsForLane();
        syncNavForAccessForm();
        refreshOpenPageLinks();
        checkStepValid();
        saveState();
        window.scrollTo({ top: 0, behavior: 'smooth' });

        // Start screen readers and keyboard users at the top of the new step,
        // rather than on a button that may now be hidden.
        if (moveFocus) {
            const heading = document.querySelector(`.wizard-step[data-panel="${panels[0]}"] h2`);
            if (heading) {
                heading.setAttribute('tabindex', '-1');
                heading.classList.add('focus:outline-none');
                heading.focus({ preventScroll: true });
            }
        }
    }

    // The panel → step map differs by lane, so links back into the wizard
    // (the review step's Edit buttons) name a panel, not a step number.
    function stepForPanel(panel) {
        const map = lanePanels[routeKey()] || lanePanels.change;
        const step = Object.keys(map).find(s => map[s].includes(panel));
        return step ? parseInt(step) : 1;
    }

    // ---- Step validation ----
    // Every rule that can hold a step back lives in the *Problems functions
    // below, and each one says what to fix. validateStep() is "no problems";
    // Next reports them inline. Add new rules there, not in a separate check.

    function stepProblems(step) {
        const problems = [];
        const add = (field, message, opts = {}) => problems.push({
            field,
            message,
            anchor: opts.anchor || field,
            inline: opts.inline !== false,
        });
        if (routeKey() === 'blog') blogStepProblems(step, add);
        else if (lane === 'content') contentStepProblems(step, add);
        else if (lane === 'issue') issueStepProblems(step, add);
        else changeStepProblems(step, add);
        return problems;
    }

    function validateStep(step) {
        return stepProblems(step).length === 0;
    }

    function siteStepProblems(add) {
        const dropdown = document.getElementById('siteDropdown');
        if (siteLoading) {
            add(siteSearchInput, "Still loading this website's pages. Try again in a moment.", { anchor: dropdown });
        } else if (document.getElementById('siteSelect').value === '') {
            add(siteSearchInput, 'Choose a website from the list', { anchor: dropdown });
        } else if (siteLoadError) {
            // The site error box already says this, so don't repeat it inline.
            add(siteSearchInput, siteLoadError, { inline: false });
        }
    }

    function laneProblems(add) {
        if (lane === null) {
            const first = document.querySelector('input[name="wizard_lane"]');
            add(first, 'Choose what you need', { anchor: first.closest('.grid') });
        }
    }

    function blogStepProblems(step, add) {
        switch (step) {
            case 1:
                siteStepProblems(add);
                break;
            case 2:
                laneProblems(add);
                break;
            case 3: {
                const title = document.getElementById('blogTitle');
                if (!title.value.trim()) add(title, 'Give the post a title');
                const body = document.getElementById('blogBody');
                if (!body.value.trim() && briefFiles.length === 0) {
                    add(body, 'Add the post: type it in, or attach it as a document');
                }
                const list = document.getElementById('blogFileList');
                if (hasPendingUploads(list)) {
                    add(document.getElementById('blogFileInput'), 'Wait for your files to finish uploading', { anchor: list });
                }
                break;
            }
            case 4:
            case 5:
                changeStepProblems(step, add);
                break;
        }
    }

    function contentStepProblems(step, add) {
        switch (step) {
            case 1:
                siteStepProblems(add);
                break;
            case 2:
                laneProblems(add);
                break;
            case 3: {
                const achieve = document.getElementById('briefAchieve');
                if (!achieve.value.trim()) add(achieve, 'Say what this is trying to achieve');
                if (document.querySelectorAll('.brief-audience:checked').length === 0) {
                    add(document.querySelector('.brief-audience'), "Choose who it's for", { anchor: document.getElementById('briefAudience') });
                }
                const knowOrDo = document.getElementById('briefKnowOrDo');
                if (!knowOrDo.value.trim()) add(knowOrDo, 'Say what you want them to know or do');
                const exists = document.querySelector('input[name="brief_exists"]:checked');
                if (!exists) {
                    add(document.querySelector('input[name="brief_exists"]'), 'Say whether something like this already exists', { anchor: document.getElementById('briefExistsGroup') });
                } else if (exists.value === 'yes' && !document.getElementById('briefExistsDetail').value.trim()) {
                    add(document.getElementById('briefExistsDetail'), 'Say where it is. A link or a description is fine.');
                }
                const briefList = document.getElementById('briefFileList');
                if (hasPendingUploads(briefList)) {
                    add(document.getElementById('briefFileInput'), 'Wait for your files to finish uploading', { anchor: briefList });
                }
                break;
            }
            case 4:
                if (!document.querySelector('input[name="content_type"]:checked')) {
                    add(document.querySelector('input[name="content_type"]'), 'Choose what kind of content this is', { anchor: document.getElementById('contentTypeOptions') });
                }
                break;
            case 5:
                // Content folds the check questions in with the requester's details.
                changeStepProblems(4, add);
                changeStepProblems(5, add);
                break;
        }
    }

    function issueStepProblems(step, add) {
        const need = (id, message) => {
            const el = document.getElementById(id);
            if (!el.value.trim()) add(el, message);
        };
        const choose = (name, groupId, message) => {
            if (!document.querySelector(`input[name="${name}"]:checked`)) {
                add(document.querySelector(`input[name="${name}"]`), message, { anchor: document.getElementById(groupId) });
            }
        };
        switch (step) {
            case 1:
                siteStepProblems(add);
                break;
            case 2:
                laneProblems(add);
                if (lane === 'issue' && issueKind === 'bug') choose('broken_check', 'brokenCheckGroup', "Say whether it's the information on the page that's wrong");
                break;
            case 3:
                need('issueSummary', issueKind === 'idea' ? 'Say what you would like, in a sentence' : "Say what's wrong, in a sentence");
                if (issueKind === 'idea') {
                    need('ideaProblem', 'Say what problem it would solve');
                    if (!document.querySelector('.idea-audience:checked')) {
                        add(document.querySelector('.idea-audience'), 'Choose who would use it', { anchor: document.getElementById('ideaAudience') });
                    }
                } else {
                    need('bugWhatHappened', 'Say what you did and what happened');
                    need('bugExpected', 'Say what should have happened');
                    choose('bug_frequency', 'bugFrequency', 'Say whether it happens every time');
                    choose('bug_affects', 'bugAffects', 'Say who it affects');
                }
                break;
            case 4: {
                const where = document.querySelector('input[name="issue_where"]:checked');
                if (!where) {
                    add(document.querySelector('input[name="issue_where"]'), 'Say where it is', { anchor: document.getElementById('issueWhereGroup') });
                } else if (where.value === 'page') {
                    const input = document.getElementById('issueUrlInput');
                    const problem = input.value.trim() ? pastedUrlProblem(input.value) : 'Paste the address of the page';
                    if (problem) add(input, problem);
                }
                const example = document.getElementById('ideaExampleUrl');
                if (issueKind === 'idea' && example.value.trim()) {
                    let ok = false;
                    try { ok = /^https?:$/.test(new URL(normalisePastedUrl(example.value)).protocol); } catch (e) {}
                    if (!ok) add(example, 'Enter a full web address, like https://example.org');
                }
                const list = document.getElementById('issueFileList');
                if (hasPendingUploads(list)) {
                    add(document.getElementById('issueFileInput'), 'Wait for your files to finish uploading', { anchor: list });
                }
                break;
            }
            case 5:
                changeStepProblems(4, add);
                changeStepProblems(5, add);
                break;
        }
    }

    function changeStepProblems(step, add) {
        switch (step) {
            case 1:
                siteStepProblems(add);
                break;
            case 2: {
                laneProblems(add);
                if (lane !== 'change') break;
                if (newPage) {
                    const type = document.getElementById('newPageCpt');
                    const title = document.getElementById('newPageTitle');
                    if (!type.value) add(type, 'Choose what kind of page it is');
                    if (!title.value.trim()) add(title, 'Give the page a title');
                    break;
                }
                const list = document.getElementById('pageList');
                if (isCurrentCptBlocked()) {
                    const box = document.getElementById('blockedCptMessage');
                    box.setAttribute('tabindex', '-1');
                    add(box, "Requests can't be made for this type of page. " + (getModeMessage() || ''), { inline: false });
                } else if (isCurrentCptSelfService()) {
                    add(document.getElementById('ssReason'), "This type of page isn't changed through requests. Use the access form instead.", { inline: false });
                } else if (selectedPage === null) {
                    const first = list.querySelector('input[name="wizard_page"]') || document.getElementById('pageSearch');
                    add(first, 'Choose the page you want to change', { anchor: list });
                }
                break;
            }
            case 3:
                if (hasRichContentAreas()) structuredProblems(add);
                else lineItemProblems(add);
                break;
            case 4: {
                const deadlineChoice = document.querySelector('input[name="has_deadline"]:checked');
                if (!deadlineChoice) {
                    add(document.getElementById('hasDeadlineYes'), 'Say whether this is needed by a specific date', { anchor: document.getElementById('hasDeadlineGroup') });
                } else if (deadlineChoice.value === 'yes') {
                    const date = document.getElementById('deadlineDate');
                    const reason = document.getElementById('deadlineReason');
                    if (!date.value) add(date, "Enter the date it's needed by");
                    if (!reason.value.trim()) add(reason, 'Say why this date matters');
                }
                laneQuestionGroups().filter(group => group.dataset.required === '1').forEach(group => {
                    const qId = group.dataset.questionId;
                    if (!group.querySelector(`input[name="check_q_${qId}"]:checked`)) {
                        add(group.querySelector('input[type="radio"]'), 'Choose an answer', { anchor: group.querySelector('.question-options') });
                    }
                });
                break;
            }
            case 5: {
                const name = document.getElementById('requesterName');
                const email = document.getElementById('requesterEmail');
                if (!name.value.trim()) add(name, 'Enter your name');
                if (!email.value.trim()) add(email, 'Enter your email address');
                else if (!email.value.includes('@')) add(email, 'Enter a full email address, like name@example.com');
                break;
            }
        }
    }

    function lineItemProblems(add) {
        const items = document.querySelectorAll('.line-item');
        if (items.length === 0) {
            add(document.getElementById('addItemBtn'), 'Add at least one change');
            return;
        }
        for (const item of items) {
            const actionType = item.querySelector('.action-type:checked');
            const descEl = item.querySelector('.item-description');
            const desc = descEl.value.trim();
            if (!actionType) {
                add(item.querySelector('.action-type'), 'Choose add, change or delete', { anchor: item.querySelector('.action-type-group') });
                if (!desc) add(descEl, 'Describe the change you need');
            } else if (actionType.value === 'change') {
                // A change must show how it differs from the current content.
                const currentEl = item.querySelector('.item-current');
                const current = currentEl.value.trim();
                if (!current) add(currentEl, 'Add the current wording so we can show the change');
                if (!desc) add(descEl, 'Add the new wording');
                else if (current && current === desc) add(descEl, 'The new wording is the same as the current wording');
            } else if (!desc) {
                add(descEl, actionType.value === 'delete' ? 'Say what should be removed' : 'Describe what should be added');
            }
            const fileList = item.querySelector('.file-list');
            if (hasPendingUploads(fileList)) {
                add(item.querySelector('.file-input'), 'Wait for your files to finish uploading', { anchor: fileList });
            }
        }
    }

    function structuredProblems(add) {
        const accordion = document.getElementById('areaAccordion');
        if (accordion.querySelectorAll('.area-checkbox:checked').length === 0) {
            add(accordion.querySelector('.area-checkbox'), 'Tick at least one section you want to change', { anchor: accordion });
            return;
        }

        for (const field of accordion.querySelectorAll('.structured-field')) {
            const action = field.dataset.actionType;
            if (!action) {
                const firstBtn = field.querySelector('.area-action-btn');
                add(firstBtn, 'Choose add, change or delete', { anchor: firstBtn?.parentElement });
                continue;
            }

            const fieldsEl = field.querySelector('.area-form-fields');
            const isRequired = field.dataset.areaRequired === '1';
            const type = field.dataset.areaType;
            const idx = parseInt(field.dataset.areaIndex);
            const input = fieldsEl.querySelector('.sf-input');
            const wordLimit = field.dataset.wordLimit ? parseInt(field.dataset.wordLimit) : null;
            const overLimit = () => wordLimit && input && input.value.trim() && countWords(input.value) > wordLimit;

            // A single-field change must show how it differs from the current content
            if (action === 'change' && type === 'checkbox') {
                const cur = fieldsEl.querySelector('.sf-current');
                if (cur && !cur.value.trim()) add(cur, "Say what's there now so we can show the change");
            }
            if (action === 'change' && type !== 'group' && type !== 'file' && type !== 'checkbox') {
                const cur = fieldsEl.querySelector('.sf-current');
                if (input && input.value.trim()) {
                    if (!cur || !cur.value.trim()) add(cur || input, 'Add the current wording so we can show the change');
                    else if (cur.value.trim() === input.value.trim()) add(input, 'The new wording is the same as the current wording');
                }
            }

            const fileList = fieldsEl.querySelector('.sf-file-list');
            if (fileList && hasPendingUploads(fileList)) {
                add(fieldsEl.querySelector('.sf-file-input'), 'Wait for your files to finish uploading', { anchor: fileList });
            }

            if (action === 'delete') {
                if (!input || !input.value.trim()) add(input, 'Say what should be removed');
                continue;
            }

            if (type === 'group') {
                if (!isRequired) continue;
                // Repeatable or not, at least one sub-field needs content.
                const groupInputs = [...fieldsEl.querySelectorAll('.sf-group-input')];
                if (!groupInputs.some(gi => gi.value.trim()) && groupInputs.length) {
                    add(groupInputs[0], 'Fill in at least one of these fields', { anchor: groupInputs[groupInputs.length - 1] });
                }
                continue;
            }

            if (!isRequired) {
                if (overLimit()) add(input, `Keep this to ${wordLimit} words or fewer`);
                continue;
            }

            if (type === 'file') {
                const uploaded = structuredUploadedFiles[idx] || [];
                if (uploaded.length === 0) {
                    if (!fileList || !hasPendingUploads(fileList)) {
                        add(fieldsEl.querySelector('.sf-file-input'), 'Upload at least one file', { anchor: fileList });
                    }
                } else {
                    uploaded.forEach(f => {
                        const row = fileList && [...fileList.querySelectorAll('[data-filename]')].find(el => el.dataset.filename === f.filename);
                        if (!row) {
                            add(fieldsEl.querySelector('.sf-file-input'), 'Give each file a title and a description', { anchor: fileList });
                            return;
                        }
                        if (!f.title || !f.title.trim()) add(row.querySelector('.sf-file-title'), 'Add a title for this file');
                        if (!f.description || !f.description.trim()) add(row.querySelector('.sf-file-desc'), 'Add a description for this file');
                    });
                }
            } else if (type !== 'checkbox') {
                if (!input || !input.value.trim()) add(input, action === 'change' ? 'Add the new wording' : 'Fill in this section');
                else if (overLimit()) add(input, `Keep this to ${wordLimit} words or fewer`);
            }
        }
    }

    // ---- Showing problems ----

    function clearProblems() {
        document.querySelectorAll('.wizard-error').forEach(el => el.remove());
        document.querySelectorAll('[data-wizard-invalid]').forEach(el => {
            el.removeAttribute('aria-invalid');
            const ids = (el.getAttribute('aria-describedby') || '').split(' ')
                .filter(id => id && !id.startsWith('wizard-error-'));
            if (ids.length) el.setAttribute('aria-describedby', ids.join(' '));
            else el.removeAttribute('aria-describedby');
            delete el.dataset.wizardInvalid;
        });
        problemsShownFor = null;
    }

    function renderProblems(problems, step) {
        clearProblems();
        problems.forEach(p => {
            if (!p.field) return;
            p.field.dataset.wizardInvalid = '1';
            p.field.setAttribute('aria-invalid', 'true');
            p.field.classList.add(INVALID_CLASS);
            if (!p.inline || !p.anchor) return;
            const msg = document.createElement('p');
            msg.id = 'wizard-error-' + (++problemSeq);
            msg.className = 'wizard-error field-error text-sm';
            msg.textContent = p.message;
            p.anchor.insertAdjacentElement('afterend', msg);
            const ids = (p.field.getAttribute('aria-describedby') || '').split(' ').filter(Boolean);
            p.field.setAttribute('aria-describedby', [...ids, msg.id].join(' '));
        });
        if (problems.length) problemsShownFor = step;
    }

    function announce(text) {
        const el = document.getElementById('wizardAnnounce');
        if (!el) return;
        // Clear first so the same message is read again on a second click.
        el.textContent = '';
        setTimeout(() => { el.textContent = text; }, 50);
    }

    // Shows what's stopping the step, focuses the first thing to fix and
    // announces it. Returns true when the step is fine.
    function reportProblems(step) {
        const problems = stepProblems(step);
        renderProblems(problems, step);
        if (problems.length === 0) return true;

        const first = problems[0];
        announce(problems.length === 1
            ? first.message
            : `${problems.length} things to fix on this step. First: ${first.message}`);
        if (first.field) {
            first.field.focus();
            if (first.field.scrollIntoView) first.field.scrollIntoView({ block: 'center', behavior: 'smooth' });
        }
        return false;
    }

    // Called whenever an answer changes. Once messages are showing, keep them
    // in step with the answers so each one goes away as soon as it's fixed.
    function checkStepValid() {
        if (problemsShownFor === currentStep) renderProblems(stepProblems(currentStep), currentStep);
    }

    // On a new page there is nothing to change or remove: every part is added.
    function presetLineItemForNewPage(item) {
        const group = item.querySelector('.action-type-group');
        if (!group) return;
        const wrap = group.parentElement;
        if (!newPage) {
            if (wrap.dataset.newPage) { wrap.classList.remove('hidden'); delete wrap.dataset.newPage; }
            return;
        }
        const add = item.querySelector('.action-type[value="add"]');
        if (add && !add.checked) { add.checked = true; add.dispatchEvent(new Event('change', { bubbles: true })); }
        wrap.classList.add('hidden');
        wrap.dataset.newPage = '1';
    }

    function addLineItem() {
        const container = document.getElementById('lineItems');
        const template = document.getElementById('lineItemTemplate');
        const clone = template.content.cloneNode(true);
        const item = clone.querySelector('.line-item');
        // A stable id that never changes, unlike the item's position. Uploads
        // and radio names hang off it; renumbering only touches the label.
        const id = 'item-' + (++lineItemSeq);

        item.dataset.itemId = id;
        item.querySelector('.item-number').textContent = `Change #${container.children.length + 1}`;

        // Set unique radio group name
        item.querySelectorAll('.action-type').forEach(radio => {
            radio.name = `action_type_${id}`;
        });

        // Build content area field (dropdown or free text)
        buildContentAreaField(item.querySelector('.content-area-container'), '');

        // Tie each label to its control so screen readers name the fields.
        const link = (label, control, suffix) => {
            if (!label || !control) return;
            control.id = `${id}-${suffix}`;
            label.htmlFor = control.id;
        };
        link(item.querySelector('.item-current-container label'), item.querySelector('.item-current'), 'current');
        link(item.querySelector('.item-description-label').closest('label'), item.querySelector('.item-description'), 'description');
        link(item.querySelector('.file-input').previousElementSibling, item.querySelector('.file-input'), 'files');
        const actionLabel = item.querySelector('.action-type-label');
        actionLabel.id = `${id}-action-label`;
        item.querySelector('.action-type-group').setAttribute('aria-labelledby', actionLabel.id);

        // Remove button
        item.querySelector('.remove-item').addEventListener('click', function() {
            if (container.children.length <= 1) return;
            const doRemove = () => {
                // Its files go with it, from the server's temp store too.
                discardUploads(uploadedFiles[id]);
                delete uploadedFiles[id];
                item.remove();
                renumberItems();
                checkStepValid();
                saveState();
            };
            if (item.querySelector('.item-description').value.trim()) {
                armConfirm(this, 'Remove this change?', doRemove);
                return;
            }
            doRemove();
        });

        // File upload
        const fileInput = item.querySelector('.file-input');
        fileInput.addEventListener('change', function() { handleFileUpload(this, id); });

        // Change diff: current-content box, auto-seed, and live preview
        const currentContainer = item.querySelector('.item-current-container');
        const currentBox = item.querySelector('.item-current');
        const descBox = item.querySelector('.item-description');
        const descLabel = item.querySelector('.item-description-label');
        const diffContainer = item.querySelector('.diff-preview-container');
        const diffEl = item.querySelector('.diff-preview');
        const resetBtn = item.querySelector('.reset-to-current');
        let prevCurrent = '';

        function refreshDiff() {
            diffEl.innerHTML = wordDiffHtml(currentBox.value, descBox.value);
        }

        function updateChangeUI() {
            const isChange = item.querySelector('.action-type:checked')?.value === 'change';
            currentContainer.classList.toggle('hidden', !isChange);
            diffContainer.classList.toggle('hidden', !isChange);
            resetBtn.classList.toggle('hidden', !isChange);
            descLabel.textContent = isChange ? 'Updated content' : 'Description';
            if (isChange) refreshDiff();
        }

        item.querySelectorAll('.action-type').forEach(radio => {
            radio.addEventListener('change', function() { updateChangeUI(); checkStepValid(); });
        });

        // When the current content changes, seed the updated box (so the user
        // edits in place) as long as they haven't diverged from it yet.
        currentBox.addEventListener('input', function() {
            if (descBox.value === '' || descBox.value === prevCurrent) {
                descBox.value = currentBox.value;
            }
            prevCurrent = currentBox.value;
            refreshDiff();
            checkStepValid();
        });
        descBox.addEventListener('input', function() { refreshDiff(); checkStepValid(); });
        resetBtn.addEventListener('click', function() {
            descBox.value = currentBox.value;
            refreshDiff();
            checkStepValid();
        });

        updateChangeUI();

        container.appendChild(clone);
        presetLineItemForNewPage(item);
        refreshOpenPageLinks();
        checkStepValid();
        return item;
    }

    function renumberItems() {
        document.querySelectorAll('.line-item').forEach((item, i) => {
            item.querySelector('.item-number').textContent = `Change #${i + 1}`;
        });
    }

    async function handleFileUpload(input, itemId) {
        if (!uploadedFiles[itemId]) uploadedFiles[itemId] = [];
        const item = input.closest('.line-item');
        const fileList = item.querySelector('.file-list');
        const files = [...input.files];
        input.value = '';

        for (const file of files) {
            if ((uploadedFiles[itemId] || []).length >= 5) {
                showFileError(input, 'Maximum 5 files per change item.');
                break;
            }

            if (file.size > uploadRules.changes.max_bytes) {
                showFileError(input, `${file.name} is larger than ${uploadRules.changes.max_mb}MB.`);
                continue;
            }

            const pendingRow = addUploadingRow(fileList, file.name);
            checkStepValid();
            const { data, error } = await postUpload(file, 'changes');
            pendingRow.remove();

            // The item was removed while this was uploading.
            if (!item.isConnected) {
                if (data) discardUploads([data]);
                return;
            }
            if (!data) {
                showFileError(input, error);
                checkStepValid();
                continue;
            }

            uploadedFiles[itemId].push(data);
            const fileEl = document.createElement('div');
            fileEl.className = 'flex items-center justify-between bg-sunk px-3 py-1.5 rounded text-sm';
            fileEl.dataset.filename = data.filename;
            fileEl.innerHTML = `<span class="text-ink-2 truncate mr-2">${esc(data.original_name)}</span>` +
                `<button type="button" class="text-urgent hover:text-urgent text-xs font-medium flex-shrink-0" aria-label="Remove ${esc(data.original_name)}">Remove</button>`;

            fileEl.querySelector('button').addEventListener('click', () => {
                discardUploads([data]);
                uploadedFiles[itemId] = (uploadedFiles[itemId] || []).filter(f => f.filename !== data.filename);
                fileEl.remove();
            });

            fileList.appendChild(fileEl);
            checkStepValid();
        }
    }

    async function loadSitePages(siteId) {
        const overlay = document.getElementById('loadingOverlay');
        const seq = ++siteLoadSeq;
        // No minimum wait, and no overlay at all unless loading is slow:
        // cached pages come back in a blink.
        const overlayTimer = setTimeout(() => overlay.classList.remove('hidden'), 400);
        siteLoadError = null;
        siteLoading = true;

        const fail = (message) => {
            siteLoadError = message;
            showSiteError(message);
        };

        try {
            // Check status first
            const statusRes = await fetch(`/api/sitemap/status/${siteId}`, {
                headers: { 'X-CSRF-TOKEN': csrfToken },
            });
            const status = await statusRes.json();

            if (!status.has_data || status.needs_refresh) {
                const refreshed = await refreshSitemap(siteId);
                if (!refreshed.success && !status.has_data) {
                    if (seq === siteLoadSeq) fail(refreshed.message || 'Could not load the pages for this website. ' + contactSentence());
                } else if (!refreshed.success) {
                    // One slow or broken site shouldn't stop anyone: the pages
                    // already held are good enough to choose from.
                    console.warn(`Sitemap refresh failed for site ${siteId}; using cached pages.`, refreshed.message || '');
                }
            }

            if (!siteLoadError) {
                const pagesRes = await fetch(`/api/pages/${siteId}`, {
                    headers: { 'X-CSRF-TOKEN': csrfToken },
                });
                const data = await pagesRes.json();
                // A later choice of site has taken over; drop this one.
                if (seq !== siteLoadSeq) return;
                siteData = data;

                if (!siteData.pages || siteData.pages.length === 0) {
                    fail('No pages were found for this website, so its page list may not be set up correctly. ' + contactSentence());
                } else {
                    hideSiteError();
                    renderCptTabs();
                    renderPages();
                }
            }
        } catch (err) {
            console.error('Failed to load pages:', err);
            if (seq === siteLoadSeq) fail('Something went wrong loading this website. Try again, or ' + contactSentence().charAt(0).toLowerCase() + contactSentence().slice(1));
        } finally {
            clearTimeout(overlayTimer);
            if (seq === siteLoadSeq) {
                overlay.classList.add('hidden');
                siteLoading = false;
            }
        }

        if (seq !== siteLoadSeq) return;
        checkStepValid();

        // A reload put this site back: carry on where the draft left off.
        if (pendingDraft) {
            const draft = pendingDraft;
            pendingDraft = null;
            if (!siteLoadError) {
                applyDraft(draft);
                return;
            }
            restoring = false;
        }

        // Auto-advance to step 2 after successful site load
        if (!siteLoadError && currentStep === 1) {
            currentStep = 2;
            updateUI();
            saveState();
        }
    }

    // Never throws: a timeout or an HTML error page counts as a failed refresh.
    async function refreshSitemap(siteId) {
        try {
            const res = await fetch(`/api/sitemap/refresh/${siteId}`, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
            });
            return await res.json();
        } catch (e) {
            return { success: false, message: e.message };
        }
    }

    function showSiteError(message) {
        let el = document.getElementById('siteError');
        if (!el) {
            el = document.createElement('div');
            el.id = 'siteError';
            el.setAttribute('role', 'alert');
            el.className = 'mt-4 p-4 bg-urgent-soft border border-urgent/30 text-urgent text-sm rounded-lg';
            document.getElementById('siteSelect').parentNode.appendChild(el);
        }
        el.textContent = message;
        el.classList.remove('hidden');
    }

    function hideSiteError() {
        const el = document.getElementById('siteError');
        if (el) el.classList.add('hidden');
    }

    // Tabs use the content type's own name ("Vacancies"), not its slug.
    function cptTabLabel(slug) {
        const name = cptTypesData[slug] && cptTypesData[slug].name;
        return name || (slug.charAt(0).toUpperCase() + slug.slice(1).replace(/[-_]+/g, ' '));
    }

    function cptTabClass(active) {
        return `cpt-tab px-3 py-1.5 rounded-full text-sm font-medium ${active ? 'bg-ink text-white' : 'bg-white text-ink-2 shadow-card hover:text-ink'}`;
    }

    function renderCptTabs() {
        const container = document.getElementById('cptTabs');
        container.innerHTML = '';
        selectedCpt = null;

        const addTab = (cpt, label) => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = cptTabClass(cpt === null);
            btn.textContent = label;
            btn.dataset.cpt = cpt || '';
            btn.setAttribute('aria-pressed', cpt === null ? 'true' : 'false');
            btn.addEventListener('click', () => selectCpt(cpt));
            container.appendChild(btn);
        };
        addTab(null, 'All');
        (siteData.cpts || []).forEach(cpt => addTab(cpt, cptTabLabel(cpt)));
    }

    function selectCpt(cpt) {
        selectedCpt = cpt;
        // A page picked under another tab would otherwise keep deciding the
        // request mode via getCurrentCptSlug — drop it when it no longer fits.
        if (selectedPage && cpt && selectedPage.cpt_slug !== cpt) {
            selectedPage = null;
            refreshAllContentAreaFields();
        }
        document.querySelectorAll('.cpt-tab').forEach(tab => {
            const isActive = tab.dataset.cpt === (cpt || '');
            tab.className = cptTabClass(isActive);
            tab.setAttribute('aria-pressed', isActive ? 'true' : 'false');
        });
        renderPages();
        updateBlockedState();
    }

    const PAGE_SELECTED_CLASSES = ['selected', 'bg-primary/10', 'border-l-4', 'border-primary'];

    // Keeps the highlighted row and the checked radio in line with selectedPage.
    function markSelectedPage() {
        document.querySelectorAll('#pageList .page-option').forEach(el => {
            const on = !!selectedPage && parseInt(el.dataset.pageId) === selectedPage.id;
            PAGE_SELECTED_CLASSES.forEach(c => el.classList.toggle(c, on));
            const radio = el.querySelector('input[name="wizard_page"]');
            if (radio) radio.checked = on;
        });
        refreshOpenPageLinks();
        // The gate confirms one page; choosing another closes it until Next.
        document.getElementById('governanceGate').classList.add('hidden');
        syncNavForAccessForm();
    }

    // Each page is a native radio inside its row, so the list works with Tab,
    // the arrow keys and screen readers without any extra key handling.
    function renderPages() {
        const container = document.getElementById('pageList');
        const status = document.getElementById('pageListStatus');
        const search = document.getElementById('pageSearch').value.toLowerCase();

        let pages = siteData.pages || [];
        if (selectedCpt) pages = pages.filter(p => p.cpt_slug === selectedCpt);
        if (search) pages = pages.filter(p => (p.page_title || '').toLowerCase().includes(search) || (p.url || '').toLowerCase().includes(search));

        const none = "No pages match. Try another word, or check you've chosen the right website.";
        if (status) status.textContent = pages.length === 0 ? none : `${pages.length} ${pages.length === 1 ? 'page' : 'pages'} listed.`;

        if (pages.length === 0) {
            container.innerHTML = `<div class="p-4 text-center text-sm text-ink-3">${esc(none)}</div>`;
            return;
        }

        container.innerHTML = pages.map(p => `
            <label class="page-option block p-3 cursor-pointer hover:bg-sunk has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-inset has-[:focus-visible]:ring-primary"
                 data-page-id="${p.id}" data-url="${esc(p.url)}" data-title="${esc(p.page_title || '')}" data-cpt="${esc(p.cpt_slug)}">
                <input type="radio" name="wizard_page" value="${p.id}" class="sr-only">
                <span class="block text-sm font-medium text-ink">${esc(p.page_title || '(No title)')}</span>
                <span class="block text-xs text-ink-3 truncate">${esc(p.url)}</span>
            </label>
        `).join('');
        markSelectedPage();

        container.querySelectorAll('.page-option').forEach(el => {
            el.querySelector('input[name="wizard_page"]').addEventListener('change', function() {
                if (!this.checked) return;
                selectedPage = {
                    id: parseInt(el.dataset.pageId),
                    url: el.dataset.url,
                    title: el.dataset.title,
                    cpt_slug: el.dataset.cpt,
                };
                markSelectedPage();
                refreshAllContentAreaFields();
                updateBlockedState();
                loadLiveContent();
            });
        });
    }

    function filterPages() {
        renderPages();
    }

    // "2026-12-15" → "15 December 2026". Built by hand so it reads the same
    // in every browser locale.
    function formatDate(iso) {
        const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(iso || '');
        if (!m) return iso || '';
        const months = ['January', 'February', 'March', 'April', 'May', 'June', 'July',
            'August', 'September', 'October', 'November', 'December'];
        return `${parseInt(m[3], 10)} ${months[parseInt(m[2], 10) - 1]} ${m[1]}`;
    }

    function questionText(group) {
        const el = group.querySelector('.question-text');
        return (el ? el.textContent : group.querySelector('p').textContent).trim().replace(/\s*\*$/, '');
    }

    function reviewFileList(files) {
        if (!files || files.length === 0) return '';
        return `<ul class="mt-1 text-xs text-ink-3 space-y-0.5">${files.map(f =>
            `<li class="flex items-center gap-1"><svg class="w-3 h-3 shrink-0 text-ink-3" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"/></svg><span class="truncate">${esc(f.original_name)}</span></li>`
        ).join('')}</ul>`;
    }

    // Edit buttons name the panel they lead to; stepForPanel turns that into
    // the right step for the lane.
    function reviewCard(title, panel, body) {
        return `<div class="border border-line rounded-lg p-4 space-y-2">
                <div class="flex justify-between">
                    <h3 class="text-sm font-semibold text-ink-2">${esc(title)}</h3>
                    <button type="button" class="edit-step text-xs text-primary hover:underline px-2 py-1 rounded hover:bg-primary/5" data-panel="${panel}" aria-label="Edit ${esc(title)}">Edit</button>
                </div>
                ${body}
            </div>`;
    }

    function buildReview() {
        const container = document.getElementById('reviewContent');
        const blogRoute = routeKey() === 'blog';
        const siteName = lane === 'content' && !blogRoute ? contentHomeName() : (document.getElementById('siteSearch').value || '');
        const newPageAlso = newPage ? collectNewPageGroupIds()
            .map(id => document.querySelector(`.site-option[data-value="${id}"] span`)?.textContent || '').filter(Boolean) : [];
        const pageCardLine = newPage
            ? `${blogPost ? 'New blog post' : 'New page'}: ${esc(document.getElementById('newPageTitle').value.trim())} <span class="text-ink-3">(${esc(cptTabLabel(getCurrentCptSlug() || 'page'))})</span>`
                + (newPageAlso.length ? `<br><span class="text-ink-3">Also on ${esc(newPageAlso.join(', '))}</span>` : '')
            : blogRoute ? 'A blog post'
            : lane === 'content' ? 'New content'
            : lane === 'issue' ? (issueKind === 'idea' ? 'An idea to improve the site' : "Something that's broken")
            : null;
        const isStructured = lane === 'change' && hasRichContentAreas();

        const pageLine = !selectedPage ? ''
            : selectedPage.title ? esc(selectedPage.title) + ' — ' + esc(selectedPage.url)
            : esc(selectedPage.url);
        let html = reviewCard('Website and page', 'page', `
                <p class="text-sm text-ink">${esc(siteName)}</p>
                <p class="text-sm text-ink-2 break-words">${pageCardLine || pageLine}</p>`);

        // The content lane has no line items — a blank one sits in the DOM from
        // init, and rendering it produced an empty "Changes (1)" card whose Edit
        // led to the brief.
        if (lane === 'content' || lane === 'issue') {
            // nothing to render here; the lane's own cards follow
        } else if (isStructured) {
            // Structured form review
            const structuredItems = getStructuredItems();
            let body = '';
            structuredItems.forEach(item => {
                const fileCount = (item.files || []).length;
                const actionBadge = item.action_type === 'add'
                    ? 'bg-done-soft text-done'
                    : item.action_type === 'delete'
                        ? 'bg-urgent-soft text-urgent'
                        : 'bg-sunk text-ink-2';
                body += `<div class="pl-3 border-l-2 border-line">
                    <span class="text-xs font-medium px-2 py-0.5 rounded-full ${actionBadge}">${esc(item.action_type)}</span>
                    <span class="text-xs font-medium text-ink-3 ml-1">${esc(item.content_area)}</span>
                    ${item.current_content ? `<p class="text-xs text-ink-3 mt-1">Current: ${esc((item.current_content || '').substring(0, 100))}${(item.current_content || '').length > 100 ? '...' : ''}</p>` : ''}
                    <p class="text-sm text-ink-2 mt-1">${esc((item.description || '').substring(0, 200))}${(item.description || '').length > 200 ? '...' : ''}</p>
                    ${fileCount > 0 ? `<div class="mt-2 space-y-1">${(item.files || []).map(f => `<div class="text-xs text-ink-3"><span class="font-medium text-ink-2">${esc(f.title || f.original_name)}</span> <span class="text-ink-3">(${esc(f.original_name)})</span> — ${esc((f.description || '').substring(0, 80))}${(f.description || '').length > 80 ? '...' : ''}</div>`).join('')}</div>` : ''}
                </div>`;
            });
            html += reviewCard(`Content changes (${structuredItems.length})`, 'changes', `<div class="space-y-3">${body}</div>`);
        } else {
            // Generic line items review
            const items = document.querySelectorAll('.line-item');
            let body = '';
            items.forEach(item => {
                const action = item.querySelector('.action-type:checked')?.value || '';
                const area = item.querySelector('.content-area').value;
                const desc = item.querySelector('.item-description').value;
                const current = item.querySelector('.item-current')?.value || '';

                const text = (action === 'change' && current)
                    ? `<p class="text-sm text-ink mt-1 whitespace-pre-wrap leading-relaxed">${wordDiffHtml(current, desc)}</p>`
                    : `<p class="text-sm text-ink-2 mt-1">${esc(desc.substring(0, 200))}${desc.length > 200 ? '...' : ''}</p>`;

                body += `<div class="pl-3 border-l-2 border-line">
                    <span class="text-xs font-medium px-2 py-0.5 rounded-full ${action === 'add' ? 'bg-done-soft text-done' : action === 'delete' ? 'bg-urgent-soft text-urgent' : 'bg-sunk text-ink-2'}">${esc(action)}</span>
                    ${area ? `<span class="text-xs text-ink-3 ml-1">${esc(area)}</span>` : ''}
                    ${text}
                    ${reviewFileList(uploadedFiles[item.dataset.itemId])}
                </div>`;
            });
            html += reviewCard(`Changes (${items.length})`, 'changes', `<div class="space-y-3">${body}</div>`);
        }

        if (blogRoute) {
            const body = document.getElementById('blogBody').value.trim();
            html += reviewCard('Your post', 'blog', `
                <p class="text-sm text-ink font-medium">${esc(document.getElementById('blogTitle').value.trim())}</p>
                ${body ? `<p class="text-sm text-ink-2 whitespace-pre-wrap">${esc(body.substring(0, 400))}${body.length > 400 ? '...' : ''}</p>` : ''}
                ${briefFiles.length ? `<div class="text-sm text-ink-2"><strong>Files:</strong>${reviewFileList(briefFiles)}</div>` : ''}`);
        } else if (lane === 'content') {
            const brief = collectBrief();
            const typeInput = document.querySelector('input[name="content_type"]:checked');
            const typeLabel = typeInput
                ? typeInput.closest('.content-type-option').querySelector('.font-semibold').textContent
                : '';
            const audienceLabels = [...document.querySelectorAll('.brief-audience:checked')]
                .map(cb => cb.parentElement.querySelector('.audience-chip').textContent.trim());
            const extraSites = [...document.querySelectorAll('.additional-site:checked')]
                .map(cb => cb.parentElement.querySelector('span').textContent.trim());

            html += reviewCard('The brief', 'brief', `
                <p class="text-sm text-ink">${esc(brief.achieve)}</p>
                <p class="text-sm text-ink-2"><strong>For:</strong> ${esc(audienceLabels.join(', '))}</p>
                <p class="text-sm text-ink-2"><strong>They should know or do:</strong> ${esc(brief.know_or_do)}</p>
                ${brief.measure ? `<p class="text-sm text-ink-2"><strong>Success looks like:</strong> ${esc(brief.measure)}</p>` : ''}
                ${brief.already_exists === 'yes' ? `<p class="text-sm text-ink-2"><strong>Something similar exists:</strong> ${esc(brief.already_exists_detail || '')}</p>` : ''}
                ${briefFiles.length ? `<div class="text-sm text-ink-2"><strong>Files:</strong>${reviewFileList(briefFiles)}</div>` : ''}`);
            html += reviewCard('What it is, and where it lives', 'where', `
                <p class="text-sm text-ink">${esc(typeLabel)}</p>
                <p class="text-sm text-ink-2"><strong>Main home:</strong> ${esc(contentHomeName())}</p>
                ${extraSites.length ? `<p class="text-sm text-ink-2"><strong>Also on:</strong> ${esc(extraSites.join(', '))}</p>` : ''}`);
        }

        if (lane === 'issue') {
            const issue = collectIssue();
            const label = (name, value) => {
                const input = document.querySelector(`input[name="${name}"][value="${value}"]`);
                return input ? input.parentElement.querySelector('span').textContent.trim() : '';
            };
            const row = (title, value) => value ? `<p class="text-sm text-ink-2"><strong>${esc(title)}:</strong> ${esc(value)}</p>` : '';
            const body = issueKind === 'idea'
                ? `<p class="text-sm text-ink font-medium">${esc(issue.summary)}</p>
                   ${row('The problem it solves', issue.problem)}
                   ${row('Who would use it', [...document.querySelectorAll('.idea-audience:checked')].map(cb => cb.parentElement.querySelector('.audience-chip').textContent.trim()).join(', '))}
                   ${row('How people manage now', issue.workaround)}
                   ${row("What's driving it", issue.driver)}`
                : `<p class="text-sm text-ink font-medium">${esc(issue.summary)}</p>
                   ${row('What happened', issue.what_happened)}
                   ${row('What should have happened', issue.expected)}
                   ${row('How often', issue.frequency ? label('bug_frequency', issue.frequency) : '')}
                   ${row('Who it affects', issue.affects ? label('bug_affects', issue.affects) : '')}`;
            html += reviewCard(issueKind === 'idea' ? 'Your idea' : 'The problem', 'issue', body);

            const pageUrl = issuePageUrl();
            html += reviewCard('Where', 'issue-where', `
                <p class="text-sm text-ink break-words">${pageUrl === 'whole-site' ? 'Across the whole site' : esc(pageUrl)}</p>
                ${issueKind === 'idea'
                    ? row('An example', issue.example_url)
                    : row('Seen on', [issue.device ? label('bug_device', issue.device) : '', issue.browser].filter(Boolean).join(', ')) + row('Error message', issue.error_message)}
                ${briefFiles.length ? `<div class="text-sm text-ink-2"><strong>Files:</strong>${reviewFileList(briefFiles)}</div>` : ''}`);
        }

        // Deadline
        const dlChoice = document.querySelector('input[name="has_deadline"]:checked');
        if (dlChoice) {
            const body = dlChoice.value === 'yes'
                ? `<p class="text-sm text-ink font-medium">${esc(formatDate(document.getElementById('deadlineDate').value))}</p>
                   <p class="text-sm text-ink-2">${esc(document.getElementById('deadlineReason').value)}</p>`
                : `<p class="text-sm text-ink-3">No specific deadline</p>`;
            html += reviewCard('Deadline', 'questions', body);
        }

        // Check answers
        const questions = laneQuestionGroups();
        if (questions.length > 0) {
            let body = '';
            questions.forEach(group => {
                const checked = group.querySelector('input[type="radio"]:checked');
                body += `<p class="text-sm"><span class="text-ink-3">${esc(questionText(group))}</span> <strong class="text-ink ml-1">${checked ? esc(checked.value) : '—'}</strong></p>`;
            });
            html += reviewCard('Check answers', 'questions', body);
        }

        // Contact details
        const priority = document.querySelector('input[name="priority"]:checked')?.value || 'normal';
        html += reviewCard('Your details', 'details', `
            <p class="text-sm text-ink">${esc(document.getElementById('requesterName').value)}</p>
            <p class="text-sm text-ink-2">${esc(document.getElementById('requesterEmail').value)}</p>
            ${document.getElementById('requesterPhone').value ? `<p class="text-sm text-ink-2">${esc(document.getElementById('requesterPhone').value)}</p>` : ''}
            ${document.getElementById('requesterRole').value ? `<p class="text-sm text-ink-2">${esc(document.getElementById('requesterRole').value)}</p>` : ''}
            <p class="text-sm text-ink-2">Priority: <strong>${esc(priority.charAt(0).toUpperCase() + priority.slice(1))}</strong></p>`);

        container.innerHTML = html;

        // Edit buttons: jump to the step, and offer "Back to review" from there.
        container.querySelectorAll('.edit-step').forEach(btn => {
            btn.addEventListener('click', () => {
                currentStep = stepForPanel(btn.dataset.panel);
                returnToReview = true;
                updateUI();
            });
        });
    }

    async function submitForm() {
        const submitError = document.getElementById('submitError');
        submitError.classList.add('hidden');
        submitError.classList.remove('bg-you-soft', 'border-you/30', 'text-you');

        // A file still uploading would otherwise be left out without a word.
        if (hasPendingUploads(document.getElementById('wizardForm'))) {
            submitError.textContent = 'Some files are still uploading. Wait for them to finish, then submit.';
            submitError.classList.remove('hidden');
            announce(submitError.textContent);
            return;
        }

        submitBtn.disabled = true;
        submitBtn.textContent = 'Submitting...';

        const isNew = lane === 'content';
        const isStructured = lane === 'change' && hasRichContentAreas();
        let items = [];

        if (lane === 'content' || lane === 'issue') {
            // Content carries a brief, and bugs and ideas their own answers, not
            // line items. Reading the blank one left by init threw on
            // `.action-type:checked` and killed submit.
            items = [];
        } else if (isStructured) {
            items = getStructuredItems();
        } else {
            document.querySelectorAll('.line-item').forEach(item => {
                const id = item.dataset.itemId;
                const itemAction = item.querySelector('.action-type:checked').value;
                items.push({
                    action_type: itemAction,
                    content_area: item.querySelector('.content-area').value || null,
                    description: item.querySelector('.item-description').value,
                    current_content: itemAction === 'change' ? (item.querySelector('.item-current').value || null) : null,
                    files: (uploadedFiles[id] || []).map(f => ({
                        filename: f.filename,
                        original_name: f.original_name,
                        mime_type: f.mime_type,
                        file_size: f.file_size,
                    })),
                });
            });
        }

        const checkAnswers = [];
        laneQuestionGroups().forEach(group => {
            const qId = group.dataset.questionId;
            const qText = questionText(group);
            const checked = group.querySelector('input[type="radio"]:checked');
            if (checked) {
                checkAnswers.push({ question_id: parseInt(qId), question_text: qText, answer: checked.value, pass: checked.dataset.pass === '1' });
            }
        });

        const payload = {
            // New content's site is its main home, which can differ from step 1.
            site_id: parseInt(isNew ? contentHomeId() : document.getElementById('siteSelect').value),
            page_url: isNew ? 'new-content' : newPage ? 'new-page' : (selectedPage ? selectedPage.url : ''),
            page_title: isNew ? null : newPage ? document.getElementById('newPageTitle').value.trim() : (selectedPage ? (selectedPage.title || null) : null),
            cpt_slug: isNew ? 'content' : newPage ? getCurrentCptSlug() : (selectedPage ? selectedPage.cpt_slug : (getCurrentCptSlug() || 'page')),
            is_new_page: isNew || newPage,
            request_type: isNew ? 'content' : 'change',
            content_type: isNew ? (document.querySelector('input[name="content_type"]:checked')?.value || null) : null,
            content_brief: isNew ? collectBrief() : null,
            brief_files: isNew ? briefFiles : [],
            additional_site_ids: isNew ? collectAdditionalSiteIds() : newPage ? collectNewPageGroupIds() : [],
            requester_name: document.getElementById('requesterName').value,
            requester_email: document.getElementById('requesterEmail').value,
            requester_phone: document.getElementById('requesterPhone').value || null,
            requester_role: document.getElementById('requesterRole').value || null,
            priority: document.querySelector('input[name="priority"]:checked')?.value || 'normal',
            check_answers: checkAnswers,
            deadline_date: document.querySelector('input[name="has_deadline"]:checked')?.value === 'yes' ? document.getElementById('deadlineDate').value : null,
            deadline_reason: document.querySelector('input[name="has_deadline"]:checked')?.value === 'yes' ? stripTags(document.getElementById('deadlineReason').value) : null,
            items: items.map(item => ({
                ...item,
                description: stripTags(item.description),
                current_content: stripTags(item.current_content),
                content_area: stripTags(item.content_area),
                files: (item.files || []).map(f => ({
                    ...f,
                    title: stripTags(f.title),
                    description: stripTags(f.description),
                })),
            })),
        };

        // Bugs and ideas: no page picker, no brief. The site is the one chosen
        // at step 1, and the answers go in `issue`.
        if (lane === 'issue') {
            Object.assign(payload, {
                page_url: issuePageUrl(),
                page_title: null,
                cpt_slug: 'issue',
                is_new_page: false,
                request_type: issueKind,
                content_type: null,
                content_brief: null,
                issue: collectIssue(),
                brief_files: briefFiles,
                additional_site_ids: [],
            });
        }

        // A blog post: the finished post for the site chosen at step 1, in
        // place of a brief.
        if (routeKey() === 'blog') {
            Object.assign(payload, {
                site_id: parseInt(document.getElementById('siteSelect').value),
                page_title: stripTags(document.getElementById('blogTitle').value.trim()),
                content_type: 'blog_post',
                content_brief: { existing_wording: stripTags(document.getElementById('blogBody').value) || null },
                additional_site_ids: [],
            });
        }

        try {
            // Refresh CSRF token in case the session has expired
            let freshToken = csrfToken;
            try {
                const tokenRes = await fetch('{{ route("csrf-token") }}', { headers: { 'Accept': 'application/json' } });
                if (tokenRes.ok) {
                    const tokenData = await tokenRes.json();
                    freshToken = tokenData.token;
                }
            } catch (e) {}

            const res = await fetch('{{ route("submit") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': freshToken,
                    'Accept': 'application/json',
                },
                body: JSON.stringify(payload),
            });

            if (res.status === 429) {
                const retryAfter = res.headers.get('Retry-After');
                const minutes = retryAfter ? Math.ceil(parseInt(retryAfter) / 60) : 1;
                const msg = minutes <= 1
                    ? 'You\'ve made several submissions recently. Please wait about a minute and try again.'
                    : 'You\'ve made several submissions recently. Please wait about ' + minutes + ' minutes and try again.';
                const errEl = document.getElementById('submitError');
                errEl.textContent = msg;
                errEl.classList.remove('hidden');
                errEl.classList.add('bg-you-soft', 'border-you/30', 'text-you');
                errEl.classList.remove('bg-urgent-soft', 'border-urgent/30', 'text-urgent');
                submitBtn.disabled = false;
                submitBtn.textContent = 'Submit request';
                return;
            }

            if (res.status === 419) {
                throw new Error('Your session has expired. Please refresh the page and try again.');
            }

            const responseText = await res.text();
            let data;
            try {
                data = JSON.parse(responseText);
            } catch (parseErr) {
                const contentType = res.headers.get('content-type') || '';
                const errEl = document.getElementById('submitError');
                errEl.innerHTML = '<p>Something went wrong. This may be caused by your network or firewall. Please try again, or contact your IT team if the problem persists.</p>'
                    + '<p class="mt-2 text-sm">If the problem continues, please take a screenshot of the details below and send it to the marketing team.</p>'
                    + '<details class="mt-2 text-xs"><summary class="cursor-pointer text-ink-3 hover:text-ink-2">Technical details</summary>'
                    + '<pre class="mt-1 p-2 bg-sunk rounded overflow-auto max-h-40 text-ink-2">HTTP ' + esc(String(res.status)) + ' — ' + esc(contentType) + '\n\n' + esc(responseText.substring(0, 2000)) + '</pre></details>';
                errEl.classList.remove('hidden');
                submitBtn.disabled = false;
                submitBtn.textContent = 'Submit request';
                return;
            }

            if (data.success) {
                draftClosed = true;
                sessionStorage.removeItem(STORAGE_KEY);
                window.location.href = data.redirect;
            } else if (data.errors) {
                const msgs = Object.values(data.errors).flat().join('\n');
                document.getElementById('submitError').textContent = msgs;
                document.getElementById('submitError').classList.remove('hidden');
            } else {
                throw new Error(data.message || 'Submission failed.');
            }
        } catch (err) {
            document.getElementById('submitError').textContent = err.message;
            document.getElementById('submitError').classList.remove('hidden');
        } finally {
            submitBtn.disabled = false;
            submitBtn.textContent = 'Submit request';
        }
    }

    // ---- Keeping a draft through a reload ----
    // Everything typed is kept in sessionStorage (this tab only) and put back
    // once the site's pages have loaded. Uploaded files are not: they can't be
    // re-attached from storage, so the restored draft asks for them again.

    const fieldSelector = 'input:not([type="file"]):not(.sf-file-title), textarea:not(.sf-file-desc), select';

    function collectLineItemsState() {
        return [...document.querySelectorAll('.line-item')].map(item => ({
            action: item.querySelector('.action-type:checked')?.value || null,
            area: item.querySelector('.content-area')?.value || '',
            current: item.querySelector('.item-current').value,
            description: item.querySelector('.item-description').value,
        }));
    }

    function collectStructuredState() {
        const areas = [];
        document.querySelectorAll('#areaAccordion .area-accordion-item').forEach(wrapper => {
            const box = wrapper.querySelector('.area-checkbox');
            if (!box || !box.checked) return;
            const card = wrapper.querySelector('.structured-field');
            const fields = card ? card.querySelector('.area-form-fields') : null;
            areas.push({
                idx: parseInt(wrapper.dataset.areaIdx),
                action: card ? card.dataset.actionType : '',
                instances: fields ? fields.querySelectorAll('.sf-group-instance').length : 0,
                values: fields ? [...fields.querySelectorAll(fieldSelector)].map(el => el.type === 'checkbox' ? el.checked : el.value) : [],
            });
        });
        return { cpt: structuredFormFor, areas };
    }

    function holdsFiles() {
        const any = (buckets) => Object.values(buckets).some(list => list && list.length);
        return briefFiles.length > 0 || any(uploadedFiles) || any(structuredUploadedFiles);
    }

    function saveState() {
        if (restoring || draftClosed) return;
        try {
            const exists = document.querySelector('input[name="brief_exists"]:checked');
            const answers = {};
            document.querySelectorAll('#checkQuestions .question-group').forEach(group => {
                const checked = group.querySelector('input[type="radio"]:checked');
                if (checked) answers[group.dataset.questionId] = checked.value;
            });
            const home = document.getElementById('contentHomeSite');
            const state = {
                step: currentStep,
                siteId: document.getElementById('siteSelect').value,
                selectedPage,
                selectedCpt,
                lane,
                newPage,
                blogPost,
                blog: {
                    title: document.getElementById('blogTitle').value,
                    body: document.getElementById('blogBody').value,
                },
                newPageCpt: document.getElementById('newPageCpt').value,
                newPageTitle: document.getElementById('newPageTitle').value,
                newPageGroupOff: [...newPageGroupOff],
                govAckFor,
                items: collectLineItemsState(),
                structured: collectStructuredState(),
                hadFiles: holdsFiles(),
                brief: {
                    achieve: document.getElementById('briefAchieve').value,
                    audience: [...document.querySelectorAll('.brief-audience:checked')].map(cb => cb.value),
                    knowOrDo: document.getElementById('briefKnowOrDo').value,
                    measure: document.getElementById('briefMeasure').value,
                    exists: exists ? exists.value : null,
                    existsDetail: document.getElementById('briefExistsDetail').value,
                },
                contentType: document.querySelector('input[name="content_type"]:checked')?.value || null,
                issueKind,
                brokenCheck: document.querySelector('input[name="broken_check"]:checked')?.value || null,
                issue: {
                    summary: document.getElementById('issueSummary').value,
                    whatHappened: document.getElementById('bugWhatHappened').value,
                    expected: document.getElementById('bugExpected').value,
                    frequency: document.querySelector('input[name="bug_frequency"]:checked')?.value || null,
                    affects: document.querySelector('input[name="bug_affects"]:checked')?.value || null,
                    device: document.querySelector('input[name="bug_device"]:checked')?.value || null,
                    browser: document.getElementById('bugBrowser').value,
                    errorMessage: document.getElementById('bugErrorMessage').value,
                    problem: document.getElementById('ideaProblem').value,
                    audience: [...document.querySelectorAll('.idea-audience:checked')].map(cb => cb.value),
                    workaround: document.getElementById('ideaWorkaround').value,
                    driver: document.getElementById('ideaDriver').value,
                    exampleUrl: document.getElementById('ideaExampleUrl').value,
                    where: document.querySelector('input[name="issue_where"]:checked')?.value || null,
                    url: document.getElementById('issueUrlInput').value,
                },
                homeSiteId: home.dataset.chosen ? home.value : null,
                additionalSites: [...document.querySelectorAll('.additional-site:checked')].map(cb => cb.value),
                answers,
                hasDeadline: document.querySelector('input[name="has_deadline"]:checked')?.value || null,
                deadlineDate: document.getElementById('deadlineDate').value,
                deadlineReason: document.getElementById('deadlineReason').value,
                requesterName: document.getElementById('requesterName').value,
                requesterEmail: document.getElementById('requesterEmail').value,
                requesterPhone: document.getElementById('requesterPhone').value,
                requesterRole: document.getElementById('requesterRole').value,
                priority: document.querySelector('input[name="priority"]:checked')?.value || 'normal',
            };
            sessionStorage.setItem(STORAGE_KEY, JSON.stringify(state));
        } catch (e) {}
    }

    // Puts back what doesn't depend on the site: the requester's details,
    // deadline and priority. Returns the saved state for the rest.
    function loadState() {
        try {
            const saved = sessionStorage.getItem(STORAGE_KEY);
            if (!saved) return null;
            const state = JSON.parse(saved);

            if (state.hasDeadline) {
                const radio = document.querySelector(`input[name="has_deadline"][value="${state.hasDeadline}"]`);
                if (radio) radio.checked = true;
                if (state.hasDeadline === 'yes') {
                    document.getElementById('deadlineFields').classList.remove('hidden');
                    document.getElementById('deadlineDate').value = state.deadlineDate || '';
                    document.getElementById('deadlineReason').value = state.deadlineReason || '';
                }
            }

            document.getElementById('requesterName').value = state.requesterName || '';
            document.getElementById('requesterEmail').value = state.requesterEmail || '';
            document.getElementById('requesterPhone').value = state.requesterPhone || '';
            document.getElementById('requesterRole').value = state.requesterRole || '';

            if (state.priority) {
                const priorityRadio = document.querySelector(`input[name="priority"][value="${state.priority}"]`);
                if (priorityRadio) priorityRadio.checked = true;
            }
            return state;
        } catch (e) {
            return null;
        }
    }

    // Choose the saved site, then finish in applyDraft once its pages load
    // (the sitemap is still checked for staleness, as on a fresh visit).
    function restoreDraft(state) {
        const opt = allSiteOptions.find(o => o.dataset.value === String(state.siteId));
        if (!opt) { restoring = false; return; }
        restoring = true;
        pendingDraft = state;
        siteHidden.value = opt.dataset.value;
        siteSearchInput.value = opt.dataset.label;
        allSiteOptions.forEach(o => o.setAttribute('aria-selected', o === opt ? 'true' : 'false'));
        loadSitePages(opt.dataset.value);
    }

    const setChecked = (input, on = true) => {
        if (!input || input.checked === on) return;
        input.checked = on;
        input.dispatchEvent(new Event('change', { bubbles: true }));
    };
    const setText = (el, value) => {
        if (!el || value === undefined || value === null) return;
        el.value = value;
        el.dispatchEvent(new Event('input', { bubbles: true }));
    };

    function restoreLineItems(items) {
        (items || []).forEach((saved, i) => {
            const item = document.querySelectorAll('.line-item')[i] || addLineItem();
            if (saved.action) setChecked(item.querySelector(`.action-type[value="${saved.action}"]`));
            const area = item.querySelector('.content-area');
            if (area && saved.area) area.value = saved.area;
            // Current first: it seeds the new wording, which then overwrites it.
            setText(item.querySelector('.item-current'), saved.current);
            setText(item.querySelector('.item-description'), saved.description);
        });
    }

    function restoreStructured(saved) {
        if (!saved || saved.cpt !== structuredFormFor) return;
        (saved.areas || []).forEach(a => {
            const wrapper = document.querySelector(`#areaAccordion .area-accordion-item[data-area-idx="${a.idx}"]`);
            if (!wrapper) return;
            setChecked(wrapper.querySelector('.area-checkbox'));
            const card = wrapper.querySelector('.structured-field');
            if (!card || !a.action) return;
            card.querySelector(`.area-action-btn[data-action="${a.action}"]`)?.click();
            const fields = card.querySelector('.area-form-fields');
            for (let n = 1; n < (a.instances || 0); n++) fields.querySelector('.sf-add-instance')?.click();
            const els = [...fields.querySelectorAll(fieldSelector)];
            (a.values || []).forEach((v, i) => {
                const el = els[i];
                if (!el) return;
                if (el.type === 'checkbox') setChecked(el, !!v);
                else if (el.tagName === 'SELECT') { el.value = v; el.dispatchEvent(new Event('change', { bubbles: true })); }
                else setText(el, v);
            });
        });
    }

    function restoreBrief(b) {
        if (!b) return;
        setText(document.getElementById('briefAchieve'), b.achieve);
        (b.audience || []).forEach(v => setChecked(document.querySelector(`.brief-audience[value="${v}"]`)));
        setText(document.getElementById('briefKnowOrDo'), b.knowOrDo);
        setText(document.getElementById('briefMeasure'), b.measure);
        if (b.exists) setChecked(document.querySelector(`input[name="brief_exists"][value="${b.exists}"]`));
        setText(document.getElementById('briefExistsDetail'), b.existsDetail);
    }

    function applyDraft(d) {
        if (d.lane === 'issue') {
            // Drafts from before the options were reworded may not say which kind.
            issueKind = d.issueKind === 'idea' ? 'idea' : 'bug';
            setBrokenCheck(issueKind === 'bug' && d.brokenCheck === 'fault' ? 'fault' : null);
        }
        blogPost = !!d.blogPost && siteHasBlog();
        if (d.lane) setLane(d.lane, !!d.newPage);

        if (d.lane === 'change' && d.newPage) {
            renderNewPageTypes();
            const type = document.getElementById('newPageCpt');
            if (d.newPageCpt && type.querySelector(`option[value="${d.newPageCpt}"]`)) type.value = d.newPageCpt;
            setText(document.getElementById('newPageTitle'), d.newPageTitle);
            (d.newPageGroupOff || []).forEach(id => newPageGroupOff.add(String(id)));
            renderNewPageGroup();
            if (type.value) {
                updateStep3Flow();
                if (hasRichContentAreas()) restoreStructured(d.structured);
                else restoreLineItems(d.items);
            }
        } else if (d.lane === 'change') {
            if (d.selectedCpt && (siteData.cpts || []).includes(d.selectedCpt)) selectCpt(d.selectedCpt);
            // A draft from before pasted addresses were removed may hold one;
            // it isn't in the list, so it isn't brought back.
            const page = d.selectedPage;
            if (page && !page.entered) {
                const found = (siteData.pages || []).find(p => p.url === page.url);
                if (found) {
                    selectedPage = { id: found.id, url: found.url, title: found.page_title || '', cpt_slug: found.cpt_slug };
                    loadLiveContent();
                    markSelectedPage();
                    refreshAllContentAreaFields();
                    updateBlockedState();
                }
            }
            if (selectedPage) {
                updateStep3Flow();
                if (hasRichContentAreas()) restoreStructured(d.structured);
                else restoreLineItems(d.items);
            }
            govAckFor = selectedPage && d.govAckFor === selectedPage.url ? d.govAckFor : null;
        }

        if (blogPost && d.lane === 'content') {
            setText(document.getElementById('blogTitle'), d.blog?.title);
            setText(document.getElementById('blogBody'), d.blog?.body);
        }

        if (d.lane === 'content') {
            restoreBrief(d.brief);
            if (d.contentType) setChecked(document.querySelector(`input[name="content_type"][value="${d.contentType}"]`));
            if (d.homeSiteId && contentHomeSelect.querySelector(`option[value="${d.homeSiteId}"]`)) {
                contentHomeSelect.value = d.homeSiteId;
                contentHomeSelect.dataset.chosen = '1';
            }
            renderWhereItLives(d.additionalSites || []);
        }

        if (d.lane === 'issue') {
            applyIssueKind(issueKind);
            const i = d.issue || {};
            setText(document.getElementById('issueSummary'), i.summary);
            setText(document.getElementById('bugWhatHappened'), i.whatHappened);
            setText(document.getElementById('bugExpected'), i.expected);
            if (i.frequency) setChecked(document.querySelector(`input[name="bug_frequency"][value="${i.frequency}"]`));
            if (i.affects) setChecked(document.querySelector(`input[name="bug_affects"][value="${i.affects}"]`));
            if (i.device) setChecked(document.querySelector(`input[name="bug_device"][value="${i.device}"]`));
            setText(document.getElementById('bugBrowser'), i.browser);
            setText(document.getElementById('bugErrorMessage'), i.errorMessage);
            setText(document.getElementById('ideaProblem'), i.problem);
            (i.audience || []).forEach(v => setChecked(document.querySelector(`.idea-audience[value="${v}"]`)));
            setText(document.getElementById('ideaWorkaround'), i.workaround);
            setText(document.getElementById('ideaDriver'), i.driver);
            setText(document.getElementById('ideaExampleUrl'), i.exampleUrl);
            if (i.where) setChecked(document.querySelector(`input[name="issue_where"][value="${i.where}"]`));
            setText(document.getElementById('issueUrlInput'), i.url);
        }

        Object.entries(d.answers || {}).forEach(([qId, value]) => {
            const radio = [...document.querySelectorAll(`input[name="check_q_${qId}"]`)].find(r => r.value === value);
            setChecked(radio);
        });

        // Go back to the saved step, but no further than the answers allow.
        const target = Math.min(Math.max(parseInt(d.step) || 2, 2), totalSteps);
        currentStep = 2;
        while (currentStep < target && validateStep(currentStep)) currentStep++;
        restoring = false;
        updateUI({ moveFocus: false });
        governancePassed = currentStep > 2;

        document.getElementById('draftFilesNote').classList.toggle('hidden', !d.hadFiles);
        document.getElementById('draftRestored').classList.remove('hidden');
        announce("We've kept what you entered earlier." + (d.hadFiles ? " Files aren't kept, so attach any you need again." : ''));
    }

    // "Start again" clears the draft but keeps who you are.
    document.getElementById('startAgainBtn').addEventListener('click', function () {
        armConfirm(this, 'Clear this request?', () => {
            discardUploads(briefFiles);
            Object.values(uploadedFiles).forEach(discardUploads);
            Object.values(structuredUploadedFiles).forEach(discardUploads);
            try {
                sessionStorage.setItem(STORAGE_KEY, JSON.stringify({
                    requesterName: document.getElementById('requesterName').value,
                    requesterEmail: document.getElementById('requesterEmail').value,
                    requesterPhone: document.getElementById('requesterPhone').value,
                    requesterRole: document.getElementById('requesterRole').value,
                }));
            } catch (e) {}
            draftClosed = true;
            window.location.reload();
        });
    });

    // Save as answers change. Radios and checkboxes fire change, not input.
    document.addEventListener('input', () => setTimeout(saveState, 100));
    document.addEventListener('change', () => setTimeout(saveState, 100));

    // Initialise, now that everything above is defined.
    const draft = loadState();
    if (draft && draft.siteId) restoring = true;
    addLineItem();
    updateUI({ moveFocus: false });
    if (draft && draft.siteId) restoreDraft(draft);
})();
</script>
