/**
 * Wizard behaviour tests.
 *
 * The wizard is the app's largest piece of JavaScript and PHPUnit cannot reach it:
 * the feature tests post JSON straight to /submit, so they prove the server is
 * right and say nothing about the client. A content request that could not be
 * submitted at all still passed the whole PHP suite.
 *
 * Needs the app running. Point at it with APP_URL, e.g.
 *   APP_URL=http://acme-change.test npm run test:js
 */
import { JSDOM, VirtualConsole } from 'jsdom';

const BASE = (process.env.APP_URL || 'http://acme-change.test').replace(/\/$/, '');

const results = [];
const check = (name, ok) => results.push([name, !!ok]);
const wait = (ms) => new Promise((r) => setTimeout(r, ms));

let uploadSeq = 0;
const fakeFilename = () => `00000000-0000-4000-8000-${String(++uploadSeq).padStart(12, '0')}.pdf`;

/**
 * Options shape the stubbed endpoints:
 *   status    — the /api/sitemap/status body
 *   refresh   — the /api/sitemap/refresh body
 *   delay     — ms to hold the status call (a slow site)
 *   holdUploads — when true, uploads wait until ctx.releaseUploads() is called
 *   session   — a saved wizard draft to put in sessionStorage before the page runs
 *   pages     — the /api/pages body
 *   search    — the /api/suggestions/search results
 *   submitOk  — when true, the submit stub reports success
 *   cptTypes  — content types to use in place of the app's, keyed by slug
 *   blogCptSlug — the page type set for blog posts, in place of the app's
 *   blog      — when true, every site has a blog
 */
async function loadWizard(opts = {}) {
    let html;
    try {
        const res = await fetch(BASE + '/');
        if (!res.ok) throw new Error(`HTTP ${res.status}`);
        html = await res.text();
    } catch (e) {
        console.error(`\nCould not load ${BASE}/ — is the app running?\n  ${e.message}\n`);
        process.exit(2);
    }

    const virtualConsole = new VirtualConsole();
    const errors = [];
    const warnings = [];
    virtualConsole.on('jsdomError', (e) => {
        const message = e.detail?.message || e.message;
        // jsdom has no layout engine, so scrollTo is unimplemented. That is the
        // test environment, not the app.
        if (message.startsWith('Not implemented:')) return;
        errors.push(message);
    });
    virtualConsole.on('warn', (...args) => warnings.push(args.join(' ')));

    // Stub the endpoints the wizard calls, honouring their real shapes:
    // cpts is an array of slug strings. Installed before the page's scripts
    // run, because restoring a saved draft loads the site's pages at once.
    let submitted = null;
    const deleted = [];
    const searches = [];
    let heldUploads = [];
    const stubFetch = async (url, o = {}) => {
        const u = String(url);
        if (u.includes('/api/sitemap/status/')) {
            if (opts.delay) await wait(opts.delay);
            return { ok: true, json: async () => (opts.status || { has_data: true, needs_refresh: false }) };
        }
        if (u.includes('/api/sitemap/refresh/')) return { ok: true, json: async () => (opts.refresh || { success: true }) };
        if (u.includes('/api/pages/')) {
            return { ok: true, json: async () => (opts.pages || {
                pages: [
                    { id: 1, url: '/contact-us', title: 'Contact us', page_title: 'Contact us', cpt_slug: 'pages' },
                    { id: 2, url: '/opening-times', title: 'Opening times', page_title: 'Opening times', cpt_slug: 'pages' },
                ],
                cpts: ['pages'],
            }) };
        }
        if (u.includes('/api/page-content/')) {
            return { ok: true, json: async () => (opts.content || { sections: null }) };
        }
        if (u.includes('/api/suggestions/search')) {
            searches.push(new URL(u, BASE).searchParams.get('q'));
            return { ok: true, json: async () => ({ results: opts.search || [] }) };
        }
        if (u.includes('/api/upload/') && o.method === 'DELETE') {
            deleted.push(u.split('/').pop());
            return { ok: true, json: async () => ({ success: true }) };
        }
        if (u.includes('/api/upload')) {
            const file = o.body.get('file');
            const data = { success: true, filename: fakeFilename(), original_name: file.name, mime_type: 'application/pdf', file_size: file.size };
            if (opts.holdUploads) await new Promise((r) => heldUploads.push(r));
            return { ok: true, json: async () => data };
        }
        if (u.includes('/submit')) {
            submitted = JSON.parse(o.body);
            const body = { reference: 'CR-TEST', redirect: '/', ...(opts.submitOk ? { success: true } : {}) };
            return { ok: true, status: 200, headers: { get: () => 'application/json' }, json: async () => body, text: async () => JSON.stringify(body) };
        }
        return { ok: true, json: async () => ({}) };
    };

    if (opts.cptTypes) {
        html = html.replace('const cptTypesData = ', 'const cptTypesData = window.__testCptTypes || ');
    }
    // Sites have no content designer until an admin ticks it; the content-lane
    // checks need one. A check about sites without one sets it on the option.
    html = html.replaceAll('data-content-designer="0"', 'data-content-designer="1"');
    if (opts.blog) html = html.replaceAll('data-blog="0"', 'data-blog="1"');
    if (opts.blogCptSlug) {
        html = html.replace(/const blogCptSlug = [^;]*;/, `const blogCptSlug = ${JSON.stringify(opts.blogCptSlug)};`);
    }

    const dom = new JSDOM(html, {
        runScripts: 'dangerously', url: BASE + '/', virtualConsole,
        beforeParse(window) {
            window.fetch = stubFetch;
            if (opts.cptTypes) window.__testCptTypes = opts.cptTypes;
            if (opts.session) window.sessionStorage.setItem('acme_change_wizard', JSON.stringify(opts.session));
        },
    });
    const { window } = dom;

    return {
        window, doc: window.document, errors, warnings, deleted, searches,
        saved: () => JSON.parse(window.sessionStorage.getItem('acme_change_wizard') || 'null'),
        getSubmitted: () => submitted,
        releaseUploads: () => { heldUploads.forEach((r) => r()); heldUploads = []; },
    };
}

const click = (window, el) => el.dispatchEvent(new window.MouseEvent('click', { bubbles: true }));
const fire = (window, el, type) => el.dispatchEvent(new window.Event(type, { bubbles: true }));
const key = (window, el, k) => el.dispatchEvent(new window.KeyboardEvent('keydown', { key: k, bubbles: true, cancelable: true }));
const visible = (doc, panel) => {
    const el = doc.querySelector(`[data-panel="${panel}"]`);
    return !!el && !el.classList.contains('hidden');
};
const errorsIn = (el) => [...(el?.querySelectorAll('.wizard-error') || [])].map((e) => e.textContent);
const setValue = (window, el, value) => { el.value = value; fire(window, el, 'input'); };

// Puts files on a file input and fires change, as choosing them would.
function chooseFiles(window, input, names) {
    const files = names.map((n) => new window.File(['x'], n, { type: 'application/pdf' }));
    Object.defineProperty(input, 'files', { value: files, configurable: true });
    fire(window, input, 'change');
}

async function chooseSiteAndReachStepTwo({ window, doc }) {
    const $ = (id) => doc.getElementById(id);
    await wait(60);
    const opt = doc.querySelector('.site-option');
    click(window, opt);
    await wait(150);
    click(window, $('nextBtn'));
    await wait(60);
}

async function passGovernance({ window, doc }, group) {
    const $ = (id) => doc.getElementById(id);
    click(window, $('nextBtn'));
    await wait(40);
    doc.querySelectorAll(`#${group} .gov-check`).forEach((c) => { c.checked = true; fire(window, c, 'change'); });
    await wait(30);
    click(window, $('govContinue'));
    await wait(60);
}

async function contentLane() {
    const ctx = await loadWizard();
    const { window, doc } = ctx;
    const $ = (id) => doc.getElementById(id);

    await chooseSiteAndReachStepTwo(ctx);
    check('step 2 shows the lane choice', visible(doc, 'page'));
    check('the removed "new page" checkbox is gone', $('isNewPage') === null);

    click(window, doc.querySelector('.lane-option[data-lane="content"]'));
    await wait(40);
    check('content lane hides the page picker', $('lanePickerWrap').classList.contains('hidden'));

    // New content has no governance gate: the brief asks whether it already exists.
    click(window, $('nextBtn'));
    await wait(60);
    check('the content lane skips the governance gate', $('governanceGate').classList.contains('hidden'));
    check('content step 3 is the brief', visible(doc, 'brief'));

    // Next with nothing filled in says what's missing, beside each field.
    check('next stays enabled on an empty step', !$('nextBtn').disabled);
    click(window, $('nextBtn'));
    await wait(80);
    const briefPanel = doc.querySelector('[data-panel="brief"]');
    const briefErrors = errorsIn(briefPanel);
    check('an empty brief stays on the brief', visible(doc, 'brief'));
    check('an empty brief names each missing answer', briefErrors.length === 4 && briefErrors.includes('Say what this is trying to achieve'));
    check('focus moves to the first missing answer', doc.activeElement === $('briefAchieve'));
    check('the problem is announced', /4 things to fix/.test($('wizardAnnounce').textContent));
    check('the missing field is marked invalid', $('briefAchieve').getAttribute('aria-invalid') === 'true');

    setValue(window, $('briefAchieve'), 'Stop people ringing about the first appointment.');
    await wait(20);
    check('a message goes once its answer is given', errorsIn(briefPanel).length === 3 && !$('briefAchieve').hasAttribute('aria-invalid'));

    setValue(window, $('briefKnowOrDo'), 'Know what to bring.');
    const aud = doc.querySelector('.brief-audience');
    aud.checked = true; fire(window, aud, 'change');
    const exists = doc.querySelector('input[name="brief_exists"][value="yes"]');
    exists.checked = true; fire(window, exists, 'change');
    await wait(30);
    check('saying "yes" reveals the where-is-it field', !$('briefExistsDetailWrap').classList.contains('hidden'));
    check('saying "yes" repoints the upload prompt', /upload it here/i.test($('briefUploadHelp').textContent));
    setValue(window, $('briefExistsDetail'), 'An out-of-date PDF on the intranet.');
    chooseFiles(window, $('briefFileInput'), ['old-leaflet.pdf']);
    await wait(60);

    click(window, $('nextBtn'));
    await wait(60);
    check('content step 4 is what-it-is-and-where-it-lives', visible(doc, 'where'));

    click(window, $('nextBtn'));
    await wait(60);
    check('next says a content type is needed', visible(doc, 'where')
        && errorsIn(doc.querySelector('[data-panel="where"]')).includes('Choose what kind of content this is'));

    const ct = doc.querySelector('input[name="content_type"]');
    ct.checked = true; fire(window, ct, 'change');
    await wait(30);
    click(window, $('nextBtn'));
    await wait(60);
    check('content step 5 shows details and the check questions together',
        visible(doc, 'details') && visible(doc, 'questions'));

    setValue(window, $('requesterName'), 'Jane Doe');
    setValue(window, $('requesterEmail'), 'jane@example.com');
    const yesDeadline = doc.querySelector('input[name="has_deadline"][value="yes"]');
    yesDeadline.checked = true; fire(window, yesDeadline, 'change');
    setValue(window, $('deadlineDate'), '2026-12-15');
    setValue(window, $('deadlineReason'), 'Service launch');
    doc.querySelectorAll('.question-group[data-required="1"]').forEach((g) => {
        const r = g.querySelector('input[type="radio"]');
        if (r) { r.checked = true; fire(window, r, 'change'); }
    });
    await wait(40);
    click(window, $('nextBtn'));
    await wait(80);

    let review = $('reviewContent').textContent || '';
    check('reached review', visible(doc, 'review'));
    // Regression: a blank line item from init rendered an empty "Changes (1)" card.
    check('review has no empty Changes card', !/Changes \(/.test(review));
    check('review summarises the brief', review.includes('The brief'));
    check('review shows the deadline as a date people read', review.includes('15 December 2026') && !review.includes('2026-12-15'));
    check('review lists brief files by name', review.includes('old-leaflet.pdf'));
    check('review check answers carry no required-field asterisk', !review.includes('*'));

    // Edit is lane-aware: the deadline lives on step 5 in the content lane.
    const editDeadline = [...doc.querySelectorAll('.edit-step')].find((b) => b.closest('div').textContent.includes('Deadline'));
    click(window, editDeadline);
    await wait(40);
    check('content-lane Edit on the deadline opens step 5', visible(doc, 'questions') && /Step 5/.test($('stepLabel').textContent));
    check('after Edit, "Back to review" is offered', !$('reviewBtn').classList.contains('hidden'));
    click(window, $('reviewBtn'));
    await wait(80);
    check('"Back to review" returns straight to review', visible(doc, 'review'));
    check('"Back to review" is gone once back', $('reviewBtn').classList.contains('hidden'));

    // From an earlier step, "Back to review" walks through the rest.
    click(window, doc.querySelector('.edit-step[data-panel="brief"]'));
    await wait(40);
    check('Edit on the brief opens step 3', visible(doc, 'brief'));
    click(window, $('reviewBtn'));
    await wait(120);
    check('"Back to review" from step 3 reaches review', visible(doc, 'review'));

    click(window, $('submitBtn'));
    await wait(200);
    const payload = ctx.getSubmitted();
    // Regression: collecting that blank line item threw and killed submit.
    if (ctx.errors.length) console.log('  errors:', JSON.stringify(ctx.errors.slice(0, 3)));
    check('submit fires without throwing', ctx.errors.length === 0);
    check('submit sends a payload', payload !== null);
    check('payload has no line items', Array.isArray(payload?.items) && payload.items.length === 0);
    check('payload is a content request', payload?.request_type === 'content');
    check('payload carries the brief', !!payload?.content_brief?.achieve);
    check('payload carries the brief file', payload?.brief_files?.[0]?.original_name === 'old-leaflet.pdf');
    check('payload question text has no asterisk', (payload?.check_answers || []).every((a) => !a.question_text.includes('*')));
}

async function changeLane() {
    const ctx = await loadWizard({ holdUploads: true });
    const { window, doc } = ctx;
    const $ = (id) => doc.getElementById(id);

    await chooseSiteAndReachStepTwo(ctx);
    click(window, doc.querySelector('.lane-option[data-lane="change"]'));
    await wait(40);
    check('change lane reveals the picker', !$('lanePickerWrap').classList.contains('hidden'));
    check('change lane hides the content preview', $('laneContentPreview').classList.contains('hidden'));
    check('cpt tabs render', doc.querySelectorAll('.cpt-tab').length > 0);

    const page = doc.querySelector('.page-option');
    check('pages render from site data', !!page);
    check('pages are radio buttons', doc.querySelectorAll('#pageList input[type="radio"][name="wizard_page"]').length === 2);

    click(window, $('nextBtn'));
    await wait(40);
    check('next without a page asks for one', $('governanceGate').classList.contains('hidden')
        && errorsIn(doc.querySelector('[data-panel="page"]')).includes('Choose the page you want to change'));

    // Arrow keys on a radio fire change without a click; that must select too.
    const second = doc.querySelectorAll('#pageList input[name="wizard_page"]')[1];
    second.checked = true; fire(window, second, 'change');
    await wait(20);
    check('choosing a page by keyboard selects it', second.closest('.page-option').classList.contains('selected'));
    check('choosing a page clears the message', errorsIn(doc.querySelector('[data-panel="page"]')).length === 0);

    click(window, page);
    await wait(40);
    check('clicking a page row selects it', page.classList.contains('selected') && !second.closest('.page-option').classList.contains('selected'));

    await passGovernance(ctx, 'govExistingChecks');
    check('change step 3 is the changes panel', visible(doc, 'changes'));
    check('change step 3 is not the brief', !visible(doc, 'brief'));
    check('a line item is ready to fill in', doc.querySelectorAll('.line-item').length > 0);

    // ---- #10: specific messages for a change ----
    const first = doc.querySelector('.line-item');
    const changeRadio = first.querySelector('.action-type[value="change"]');
    changeRadio.checked = true; fire(window, changeRadio, 'change');
    await wait(20);
    const current = first.querySelector('.item-current');
    const desc = first.querySelector('.item-description');
    check('the current-content box is not tinted as an error', !/red/.test(current.className));

    setValue(window, desc, 'Open Monday to Friday.');
    click(window, $('nextBtn'));
    await wait(80);
    check('a change without current wording says so',
        visible(doc, 'changes') && errorsIn(first).includes('Add the current wording so we can show the change'));
    check('focus moves to the current-content box', doc.activeElement === current);
    check('the message is announced', $('wizardAnnounce').textContent === 'Add the current wording so we can show the change');
    check('the message is tied to the field', (current.getAttribute('aria-describedby') || '').includes('wizard-error-'));

    setValue(window, current, 'Open Monday to Friday.');
    await wait(20);
    check('identical wording is called out', errorsIn(first).includes('The new wording is the same as the current wording'));
    setValue(window, desc, 'Open Monday to Saturday.');
    await wait(20);
    check('messages clear once the change is valid', errorsIn(first).length === 0);

    // ---- #39: uploads show progress and hold Next ----
    chooseFiles(window, first.querySelector('.file-input'), ['first.pdf']);
    await wait(30);
    check('a change upload shows the uploading row', /Uploading/.test(first.querySelector('.file-list').textContent));
    click(window, $('nextBtn'));
    await wait(40);
    check('next waits for uploads to finish', visible(doc, 'changes')
        && errorsIn(first).includes('Wait for your files to finish uploading'));
    ctx.releaseUploads();
    await wait(40);
    check('the finished upload replaces the uploading row',
        !/Uploading/.test(first.querySelector('.file-list').textContent) && /first\.pdf/.test(first.querySelector('.file-list').textContent));
    check('the wait message goes once uploads finish', errorsIn(first).length === 0);

    // ---- #16: files stay with their own change ----
    click(window, $('addItemBtn'));
    await wait(20);
    const items = () => [...doc.querySelectorAll('.line-item')];
    const secondItem = items()[1];
    const addRadio = secondItem.querySelector('.action-type[value="add"]');
    addRadio.checked = true; fire(window, addRadio, 'change');
    setValue(window, secondItem.querySelector('.item-description'), 'Add the Saturday clinic.');
    chooseFiles(window, secondItem.querySelector('.file-input'), ['second.pdf']);
    await wait(30);
    ctx.releaseUploads();
    await wait(40);

    const firstFile = first.querySelector('.file-list [data-filename]').dataset.filename;
    const removeBtn = first.querySelector('.remove-item');
    click(window, removeBtn); // arms the inline confirm
    click(window, removeBtn);
    await wait(30);
    check('removing a change removes it', items().length === 1 && items()[0] === secondItem);
    check('its uploads are deleted from the server', ctx.deleted.includes(firstFile));
    check('the remaining change is renumbered', secondItem.querySelector('.item-number').textContent === 'Change #1');
    check('the remaining change keeps its own id', secondItem.dataset.itemId === 'item-2');

    click(window, $('nextBtn'));
    await wait(60);
    if (!$('readingAgeWarning').classList.contains('hidden')) { click(window, $('readingAgeSubmitAnyway')); await wait(40); }
    const noDeadline = doc.querySelector('input[name="has_deadline"][value="no"]');
    noDeadline.checked = true; fire(window, noDeadline, 'change');
    doc.querySelectorAll('.question-group[data-required="1"]').forEach((g) => {
        const r = g.querySelector('input[type="radio"]');
        if (r) { r.checked = true; fire(window, r, 'change'); }
    });
    click(window, $('nextBtn'));
    await wait(60);
    setValue(window, $('requesterName'), 'Sam Carer');
    setValue(window, $('requesterEmail'), 'sam');
    click(window, $('nextBtn'));
    await wait(60);
    check('a half-typed email is called out', errorsIn(doc.querySelector('[data-panel="details"]'))
        .includes('Enter a full email address, like name@example.com'));
    setValue(window, $('requesterEmail'), 'sam@example.com');
    click(window, $('nextBtn'));
    await wait(80);

    const review = $('reviewContent').textContent;
    check('change review lists attachments by name', review.includes('second.pdf') && !review.includes('first.pdf'));
    click(window, doc.querySelector('.edit-step[data-panel="questions"]'));
    await wait(40);
    check('change-lane Edit on check answers opens step 4', visible(doc, 'questions') && /Step 4/.test($('stepLabel').textContent));
    click(window, $('reviewBtn'));
    await wait(80);

    click(window, $('submitBtn'));
    await wait(200);
    const payload = ctx.getSubmitted();
    check('the payload has the one remaining change', payload?.items?.length === 1 && payload.items[0].action_type === 'add');
    check("the remaining change carries only its own file",
        payload?.items?.[0]?.files?.length === 1 && payload.items[0].files[0].original_name === 'second.pdf');
    if (ctx.errors.length) console.log('  errors:', JSON.stringify(ctx.errors.slice(0, 3)));
    check('change lane raised no errors', ctx.errors.length === 0);
}

async function sitePickerKeyboard() {
    const ctx = await loadWizard();
    const { window, doc } = ctx;
    const $ = (id) => doc.getElementById(id);
    await wait(40);

    const input = $('siteSearch');
    check('the site search is a combobox', input.getAttribute('role') === 'combobox' && $('siteOptions').getAttribute('role') === 'listbox');
    check('site options are listbox options', [...doc.querySelectorAll('.site-option')].every((o) => o.getAttribute('role') === 'option' && o.id));

    input.focus();
    fire(window, input, 'focus');
    check('focusing opens the list', input.getAttribute('aria-expanded') === 'true');
    key(window, input, 'ArrowDown');
    const firstOpt = doc.querySelector('.site-option');
    check('arrow down highlights the first site', input.getAttribute('aria-activedescendant') === firstOpt.id);
    key(window, input, 'Escape');
    check('escape closes the list', input.getAttribute('aria-expanded') === 'false');

    // Typing a name that narrows to one site, then Enter, chooses it.
    const label = firstOpt.dataset.label;
    setValue(window, input, label.slice(0, 8));
    const visibleOpts = [...doc.querySelectorAll('.site-option')].filter((o) => !o.classList.contains('hidden'));
    if (visibleOpts.length !== 1) setValue(window, input, label);
    key(window, input, 'Enter');
    check('enter on a typed site chooses it', $('siteSelect').value === firstOpt.dataset.value && firstOpt.getAttribute('aria-selected') === 'true');
    await wait(150);
    check('choosing a site by keyboard moves on to step 2', visible(doc, 'page'));
    check('focus moves to the new step', doc.activeElement === doc.querySelector('[data-panel="page"] h2'));
}

async function siteLoading() {
    // #42: a quick load never flashes the overlay.
    {
        const ctx = await loadWizard();
        const { window, doc } = ctx;
        await wait(40);
        click(window, doc.querySelector('.site-option'));
        await wait(20);
        check('a quick site load shows no overlay', doc.getElementById('loadingOverlay').classList.contains('hidden'));
        await wait(60);
        check('a quick site load moves on without a fixed wait', visible(doc, 'page'));
    }
    // A slow one does, and hides it after.
    {
        const ctx = await loadWizard({ delay: 700 });
        const { window, doc } = ctx;
        await wait(40);
        click(window, doc.querySelector('.site-option'));
        await wait(550);
        check('a slow site load shows the overlay', !doc.getElementById('loadingOverlay').classList.contains('hidden'));
        await wait(400);
        check('the overlay goes when the slow load ends', doc.getElementById('loadingOverlay').classList.contains('hidden') && visible(doc, 'page'));
    }
    // #6: a failed refresh falls back to cached pages.
    {
        const ctx = await loadWizard({ status: { has_data: true, needs_refresh: true }, refresh: { success: false, message: 'Timed out' } });
        const { window, doc } = ctx;
        await wait(40);
        click(window, doc.querySelector('.site-option'));
        await wait(150);
        check('a failed refresh with cached pages still reaches step 2', visible(doc, 'page'));
        check('the failed refresh shows no error', !doc.getElementById('siteError') || doc.getElementById('siteError').classList.contains('hidden'));
        check('the failed refresh is logged quietly', ctx.warnings.some((w) => /refresh failed/i.test(w)));
    }
    // ...but with nothing cached it still stops.
    {
        const ctx = await loadWizard({ status: { has_data: false, needs_refresh: true }, refresh: { success: false, message: 'Could not find a sitemap.' } });
        const { window, doc } = ctx;
        await wait(40);
        click(window, doc.querySelector('.site-option'));
        await wait(150);
        check('a failed refresh with no cached pages stays on step 1', visible(doc, 'site'));
        check('and says why', /Could not find a sitemap/.test(doc.getElementById('siteError')?.textContent || ''));
    }
}

// Fills step 4 (change lane) and step 5, then lands on review.
async function finishChangeLane({ window, doc }) {
    const $ = (id) => doc.getElementById(id);
    const noDeadline = doc.querySelector('input[name="has_deadline"][value="no"]');
    noDeadline.checked = true; fire(window, noDeadline, 'change');
    doc.querySelectorAll('.question-group:not(.hidden)').forEach((g) => {
        const r = g.querySelector('input[data-pass="1"]') || g.querySelector('input[type="radio"]');
        if (r) { r.checked = true; fire(window, r, 'change'); }
    });
    click(window, $('nextBtn'));
    await wait(60);
    setValue(window, $('requesterName'), 'Sam Carer');
    setValue(window, $('requesterEmail'), 'sam@example.com');
    click(window, $('nextBtn'));
    await wait(80);
}

async function questionsByLane() {
    const ctx = await loadWizard();
    const { window, doc } = ctx;
    const groups = [...doc.querySelectorAll('.question-group')];
    check('every check question says which requests it applies to', groups.length > 0 && groups.every((g) => g.dataset.appliesTo));
    // One question asked on both lanes, so both cases are covered.
    groups[0].dataset.appliesTo = 'both';

    await chooseSiteAndReachStepTwo(ctx);
    click(window, doc.querySelector('.lane-option[data-lane="content"]'));
    await wait(40);
    // Other questions may already apply to both lanes (or to content only), so
    // each is judged by what it says it applies to.
    // Bugs and ideas have their own questions, asked on neither of these lanes.
    check('the content lane hides change-only questions', groups.slice(1)
        .every((g) => g.classList.contains('hidden') === ['change', 'issue'].includes(g.dataset.appliesTo)));
    check('the content lane asks a question that applies to both', !groups[0].classList.contains('hidden'));

    // Content never goes straight to approval, so a "No" carries no warning there.
    const fail = groups[0].querySelector('input[data-pass="0"]');
    fail.checked = true; fire(window, fail, 'change');
    check('no extra-review note on the content lane', groups[0].querySelector('.check-note').classList.contains('hidden'));

    click(window, doc.querySelector('.lane-option[data-lane="change"]'));
    await wait(40);
    check('the change lane asks the change questions', groups
        .every((g) => g.classList.contains('hidden') === ['content', 'issue'].includes(g.dataset.appliesTo)));
    // #50: a failing answer says the request will need extra review.
    check('a failing answer explains the extra review', !groups[0].querySelector('.check-note').classList.contains('hidden')
        && /extra review/.test(groups[0].querySelector('.check-note').textContent));
    const pass = groups[0].querySelector('input[data-pass="1"]');
    pass.checked = true; fire(window, pass, 'change');
    check('a passing answer clears the note', groups[0].querySelector('.check-note').classList.contains('hidden'));
}

// #34: the gate that confirms the page; and no pasting an address for a page
// that isn't listed.
async function pastedAddressAndGate() {
    const ctx = await loadWizard();
    const { window, doc } = ctx;
    const $ = (id) => doc.getElementById(id);
    const domain = doc.querySelector('.site-option').dataset.domain;

    await chooseSiteAndReachStepTwo(ctx);
    click(window, doc.querySelector('.lane-option[data-lane="change"]'));
    await wait(40);

    // The gate shows the chosen page and remembers its ticks for that page.
    const opening = doc.querySelectorAll('#pageList input[name="wizard_page"]')[1];
    opening.checked = true; fire(window, opening, 'change');
    click(window, $('nextBtn'));
    await wait(40);
    check('the gate names the chosen page', $('govPageTitle').textContent === 'Opening times');
    check('the gate links to the page', $('govPageLink').getAttribute('href') === `https://${domain}/opening-times`);
    check('the gate points new content at "Something new"', /Something new/.test($('governanceGate').textContent) && !/This is a new page/.test($('governanceGate').textContent));
    check('the gate has the only back button while it shows', $('prevBtn').classList.contains('hidden') && !$('govBack').classList.contains('hidden'));
    await passGovernance(ctx, 'govExistingChecks');
    click(window, $('prevBtn'));
    await wait(40);
    click(window, $('nextBtn'));
    await wait(40);
    check('the gate remembers its ticks for the same page', !$('governanceGate').classList.contains('hidden')
        && [...doc.querySelectorAll('#govExistingChecks .gov-check')].every((c) => c.checked) && !$('govContinue').disabled);
    click(window, $('govBack'));
    await wait(20);
    check('Back returns when the gate closes', !$('prevBtn').classList.contains('hidden'));

    // A change is only to a page from the list: there is no pasting an address.
    check('there is no paste route', !$('pageUrlToggle') && !$('pageUrlInput') && !/Paste the page address/.test(doc.body.textContent));
    setValue(window, $('pageSearch'), 'zzz-no-such-page');
    await wait(20);
    check('no matches suggests another word, not pasting', /Try another word/.test($('pageList').textContent) && !/paste/i.test($('pageList').textContent));
    setValue(window, $('pageSearch'), '');
    await wait(20);
    doc.querySelectorAll('#pageList input[name="wizard_page"]')[1].checked = true;
    fire(window, doc.querySelectorAll('#pageList input[name="wizard_page"]')[1], 'change');
    click(window, $('nextBtn'));
    await wait(40);
    click(window, $('govContinue'));
    await wait(60);

    // #21: beside "Current content", a link to the page to copy from.
    const item = doc.querySelector('.line-item');
    const change = item.querySelector('.action-type[value="change"]');
    change.checked = true; fire(window, change, 'change');
    const link = item.querySelector('.open-page-link');
    check('change items link to the page in a new tab', !link.classList.contains('hidden')
        && link.getAttribute('href') === `https://${domain}/opening-times` && link.target === '_blank');
    check('the action type is a labelled group', !!doc.getElementById(item.querySelector('.action-type-group').getAttribute('aria-labelledby')));
    setValue(window, item.querySelector('.item-current'), 'Open Monday to Friday.');
    setValue(window, item.querySelector('.item-description'), 'Open Monday to Saturday.');
    click(window, $('nextBtn'));
    await wait(60);
    if (!$('readingAgeWarning').classList.contains('hidden')) { click(window, $('readingAgeSubmitAnyway')); await wait(40); }
    await finishChangeLane(ctx);
    check('review names the page from the list', /Opening times/.test($('reviewContent').textContent));

    click(window, $('submitBtn'));
    await wait(200);
    const payload = ctx.getSubmitted();
    check('the listed page is sent', payload?.page_url === '/opening-times' && payload?.page_title === 'Opening times'
        && !('page_entered' in (payload || {})));
    check('check answers name their question', (payload?.check_answers || []).every((a) => a.question_id));
    if (ctx.errors.length) console.log('  errors:', JSON.stringify(ctx.errors.slice(0, 3)));
    check('the listed-page flow raised no errors', ctx.errors.length === 0);
}

// #38 and the duplicate check (#35).
async function contentHomeAndDuplicates() {
    const ctx = await loadWizard({ search: [{
        reference: 'CR-1', title: 'Winter vaccinations for children', status: 'Live', live: true,
        url: '/suggestions?q=Winter+vaccinations+for+children', sites: ['Community Health'],
    }] });
    const { window, doc } = ctx;
    const $ = (id) => doc.getElementById(id);
    const sites = [...doc.querySelectorAll('.site-option')];

    await chooseSiteAndReachStepTwo(ctx);
    click(window, doc.querySelector('.lane-option[data-lane="content"]'));
    await wait(40);
    check('step 2 no longer promises no content type', !/choose a content type/.test($('laneContentPreview').textContent));
    click(window, $('nextBtn'));
    await wait(60);

    const sentence = 'Parents keep ringing to ask when the winter vaccinations for children start.';
    setValue(window, $('briefAchieve'), sentence);
    await wait(500);
    check('the duplicate check sends the whole sentence', ctx.searches.at(-1) === sentence);
    const dup = $('briefDuplicateList');
    check('possible duplicates are shown', !$('briefDuplicateMatches').classList.contains('hidden') && /Winter vaccinations/.test(dup.textContent));
    check('a Live duplicate says so and links to the search', /Live/.test(dup.textContent)
        && dup.querySelector('a').getAttribute('href') === '/suggestions?q=Winter+vaccinations+for+children');

    setValue(window, $('briefKnowOrDo'), 'When to book.');
    const aud = doc.querySelector('.brief-audience');
    aud.checked = true; fire(window, aud, 'change');
    const no = doc.querySelector('input[name="brief_exists"][value="no"]');
    no.checked = true; fire(window, no, 'change');
    click(window, $('nextBtn'));
    await wait(60);

    const where = doc.querySelector('[data-panel="where"]');
    check('content types carry no internal tag pills', !/This is an?\s/.test(where.textContent));
    const home = $('contentHomeSite');
    check('the main home is a real choice', home.tagName === 'SELECT' && !!doc.querySelector('label[for="contentHomeSite"]'));
    check('the main home starts as the step 1 site', home.value === sites[0].dataset.value);
    const extras = () => [...doc.querySelectorAll('.additional-site')].map((cb) => cb.value);
    check('the home is not offered as an extra site', !extras().includes(home.value) && extras().length === sites.length - 1);

    if (sites.length >= 3) {
        const keep = doc.querySelector(`.additional-site[value="${sites[2].dataset.value}"]`);
        keep.checked = true; fire(window, keep, 'change');
        home.value = sites[1].dataset.value; fire(window, home, 'change');
        await wait(20);
        check('changing the home rebuilds the extra sites', !extras().includes(sites[1].dataset.value) && extras().includes(sites[0].dataset.value));
        check('ticked extra sites survive the rebuild', doc.querySelector(`.additional-site[value="${sites[2].dataset.value}"]`).checked);

        // The leftover from step 1: a new main site must not leave a stale list.
        click(window, $('step2ChangeSite'));
        await wait(20);
        const prevBtnStep = () => /Step (\d)/.exec($('stepLabel').textContent)[1];
        check('Change site returns to step 1', prevBtnStep() === '1');
        click(window, sites[2]);
        await wait(150);
        click(window, $('nextBtn'));
        await wait(40);
        click(window, $('nextBtn'));
        await wait(40);
        check('the home follows a new step 1 site', home.value === sites[2].dataset.value);
        check('the extra sites follow a new step 1 site', !extras().includes(sites[2].dataset.value) && extras().includes(sites[0].dataset.value));
    }

    const ct = doc.querySelector('input[name="content_type"]');
    ct.checked = true; fire(window, ct, 'change');
    const extra = doc.querySelector('.additional-site');
    extra.checked = true; fire(window, extra, 'change');
    click(window, $('nextBtn'));
    await wait(60);
    check('the content lane skips change-only questions', [...doc.querySelectorAll('.question-group')].every((g) => g.classList.contains('hidden')) || [...doc.querySelectorAll('.question-group:not(.hidden)')].every((g) => g.dataset.appliesTo !== 'change'));
    setValue(window, $('requesterName'), 'Jo Parent');
    setValue(window, $('requesterEmail'), 'jo@example.com');
    const noDeadline = doc.querySelector('input[name="has_deadline"][value="no"]');
    noDeadline.checked = true; fire(window, noDeadline, 'change');
    click(window, $('nextBtn'));
    await wait(80);
    check('review shows the chosen main home', $('reviewContent').textContent.includes(home.selectedOptions[0].textContent.trim()));
    click(window, $('submitBtn'));
    await wait(200);
    const payload = ctx.getSubmitted();
    check('new content is sent with its main home as the site', String(payload?.site_id) === home.value);
    check('the home is not among the extra sites', !(payload?.additional_site_ids || []).map(String).includes(home.value) && payload.additional_site_ids.length === 1);
    check('no change-only answers are sent with new content', (payload?.check_answers || []).length === 0);
}

// #51: self-service types show the access form alone, with friendly tab names.
async function selfService() {
    const ctx = await loadWizard({ pages: {
        pages: [
            { id: 1, url: '/contact-us', page_title: 'Contact us', cpt_slug: 'page' },
            { id: 2, url: '/news/new-clinic', page_title: 'New clinic', cpt_slug: 'news' },
            { id: 3, url: '/jobs/nurse', page_title: 'Nurse', cpt_slug: 'vacancies' },
        ],
        cpts: ['page', 'news', 'vacancies'],
    } });
    const { window, doc } = ctx;
    const $ = (id) => doc.getElementById(id);
    await chooseSiteAndReachStepTwo(ctx);
    click(window, doc.querySelector('.lane-option[data-lane="change"]'));
    await wait(40);
    const tab = (slug) => doc.querySelector(`.cpt-tab[data-cpt="${slug}"]`);
    check('tabs use the content type name, not its slug', tab('news').textContent === 'News Articles');
    click(window, tab('vacancies'));
    await wait(30);
    check('the access form shows for a self-service type', !$('selfServiceCptMessage').classList.contains('hidden'));
    check('Next steps aside for the access form', $('navButtonGroup').classList.contains('hidden'));
    check('Back stays, as the way out of a type chosen by mistake', !$('prevBtn').classList.contains('hidden'));
    check('the access button is in sentence case', $('ssSubmitBtn').textContent.trim() === 'Request access');
    click(window, tab(''));
    await wait(30);
    check('Next and Back come back with another type', !$('navButtonGroup').classList.contains('hidden') && !$('prevBtn').classList.contains('hidden'));
}

// A site with no content designer: "Something new" is a new page whose copy the
// requester writes, sent as a change request for a page that doesn't exist yet.
async function newPageWithoutDesigner() {
    for (const structured of [false, true]) {
        const ctx = await loadWizard(structured ? { cptTypes: { pages: {
            slug: 'pages', name: 'Pages', request_mode: 'normal',
            form_config: { content_areas: [{ name: 'Body', type: 'textarea', required: true, reading_age: false }] },
        } } } : {});
        const { window, doc } = ctx;
        const $ = (id) => doc.getElementById(id);
        const label = structured ? ' (page sections)' : ' (free text)';
        doc.querySelector('.site-option').dataset.contentDesigner = '0';
        await chooseSiteAndReachStepTwo(ctx);

        if (!structured) {
            check('"Something new" says they will write the copy', /write the copy/.test($('laneContentDesc').textContent));
        }
        click(window, doc.querySelector('.lane-option[data-lane="content"]'));
        await wait(40);
        check('"Something new" asks for the new page' + label, !$('laneNewPage').classList.contains('hidden')
            && $('lanePickerWrap').classList.contains('hidden') && $('laneContentPreview').classList.contains('hidden'));
        check('the "Something new" card stays chosen' + label, doc.querySelector('.lane-option[data-lane="content"]').classList.contains('border-primary'));

        if (!structured) {
            click(window, $('nextBtn'));
            await wait(40);
            const errs = errorsIn(doc.querySelector('[data-panel="page"]'));
            check('a new page needs its type and title', errs.includes('Choose what kind of page it is') && errs.includes('Give the page a title'));
        }

        const type = $('newPageCpt');
        type.value = 'pages'; fire(window, type, 'change');
        setValue(window, $('newPageTitle'), 'Our podiatry clinic');
        click(window, $('nextBtn'));
        await wait(60);
        check('a new page skips the existing-page check' + label, $('governanceGate').classList.contains('hidden') && visible(doc, 'changes'));
        check('step 3 asks what the new page should say' + label, $('step3Heading').textContent === 'What should the new page say?');

        if (structured) {
            const box = doc.querySelector('.area-checkbox');
            box.checked = true; fire(window, box, 'change');
            await wait(20);
            const field = doc.querySelector('.structured-field');
            check('page sections need no add, change or delete', !field.querySelector('.area-action-btn') && field.dataset.actionType === 'add');
            setValue(window, field.querySelector('.sf-input'), 'We run a podiatry clinic every Tuesday.');
        } else {
            const item = doc.querySelector('.line-item');
            check('a new page\'s copy is added, with no action to pick', item.querySelector('.action-type[value="add"]').checked
                && item.querySelector('.action-type-group').parentElement.classList.contains('hidden'));
            setValue(window, item.querySelector('.item-description'), 'We run a podiatry clinic every Tuesday.');
        }
        click(window, $('nextBtn'));
        await wait(60);
        if (!$('readingAgeWarning').classList.contains('hidden')) { click(window, $('readingAgeSubmitAnyway')); await wait(40); }
        await finishChangeLane(ctx);
        check('review names the new page' + label, /New page: Our podiatry clinic/.test($('reviewContent').textContent));
        check('a new page is kept in the draft' + label, ctx.saved()?.newPage === true && ctx.saved()?.newPageTitle === 'Our podiatry clinic');

        click(window, $('submitBtn'));
        await wait(200);
        const p = ctx.getSubmitted();
        check('it is sent as a change request for a new page' + label, p?.request_type === 'change' && p?.is_new_page === true
            && p?.page_url === 'new-page' && p?.page_title === 'Our podiatry clinic' && p?.cpt_slug === 'pages');
        check('its copy is sent as added' + label, (p?.items || []).length === 1 && p.items[0].action_type === 'add'
            && p.items[0].description.includes('podiatry clinic'));
        check('no brief is sent' + label, p?.content_brief === null);
        if (ctx.errors.length) console.log('  errors:', JSON.stringify(ctx.errors.slice(0, 3)));
        check('the new-page route raised no errors' + label, ctx.errors.length === 0);
    }

    // Back on a site with a content designer, "Something new" is the brief again.
    const ctx = await loadWizard();
    const { window, doc } = ctx;
    await chooseSiteAndReachStepTwo(ctx);
    click(window, doc.querySelector('.lane-option[data-lane="content"]'));
    await wait(40);
    check('with a content designer, "Something new" is the brief', !doc.getElementById('laneContentPreview').classList.contains('hidden')
        && doc.getElementById('laneNewPage').classList.contains('hidden'));
}

// A need several websites in a group share: the form says which websites a
// change reaches, and marks the sections that are this website's own.
async function sharedNeed() {
    const reach = async (sharedWith) => {
        const ctx = await loadWizard({
            cptTypes: { pages: {
                slug: 'pages', name: 'Needs', request_mode: 'normal',
                form_config: { content_areas: [
                    { name: 'Introduction', type: 'textarea', required: false },
                    { name: 'Local useful links', type: 'textarea', required: false },
                ] },
            } },
            pages: {
                pages: [{ id: 1, url: '/needs/sleep/', title: 'Sleep', page_title: 'Sleep', cpt_slug: 'pages', ...(sharedWith ? { shared_with: sharedWith } : {}) }],
                cpts: ['pages'],
                group: { name: 'Child and family', local_sections: ['Local useful links'] },
            },
        });
        const { window, doc } = ctx;
        await chooseSiteAndReachStepTwo(ctx);
        click(window, doc.querySelector('.lane-option[data-lane="change"]'));
        await wait(40);
        click(window, doc.querySelector('.page-option'));
        await wait(40);
        await passGovernance(ctx, 'govExistingChecks');
        return doc;
    };

    let doc = await reach(['Surrey', 'Warwickshire']);
    const notice = doc.getElementById('sharedNotice');
    check('a shared need says which other websites it is on', !notice.classList.contains('hidden')
        && notice.textContent.includes('Surrey and Warwickshire'));
    const chips = [...doc.querySelectorAll('#areaAccordion .area-reach')].map((c) => c.textContent);
    check('a shared need marks shared and local sections', chips[0] === 'Every website' && chips[1] === 'This website only');

    doc = await reach(null);
    check('a need on one website says nothing about others', doc.getElementById('sharedNotice').classList.contains('hidden')
        && [...doc.querySelectorAll('#areaAccordion .area-reach')].every((c) => c.classList.contains('hidden')));
}

// A page whose website sends its current wording: a change starts from it,
// locked unless they say it's wrong, and a repeating section asks which
// entry, then fills in that entry's words.
async function liveWording() {
    const ctx = await loadWizard({
        cptTypes: { needs: {
            slug: 'needs', name: 'Needs', request_mode: 'normal',
            form_config: { content_areas: [
                { name: 'Introduction', type: 'textarea', required: false },
                { name: 'Questions and answers', type: 'group', repeatable: true, required: false,
                  sub_fields: [{ name: 'Question', type: 'text' }, { name: 'Answer', type: 'textarea' }] },
            ] },
        } },
        pages: { pages: [{ id: 1, url: '/needs/sleep/', title: 'Sleep', page_title: 'Sleep', cpt_slug: 'needs' }], cpts: ['needs'] },
        content: { sections: {
            'Introduction': 'Sleep matters.',
            'Questions and answers': [
                { Question: 'How much sleep?', Answer: 'About 10 hours.' },
                { Question: 'Is napping OK?', Answer: 'Yes, until about 3.' },
            ],
        } },
    });
    const { window, doc } = ctx;
    await chooseSiteAndReachStepTwo(ctx);
    click(window, doc.querySelector('.lane-option[data-lane="change"]'));
    await wait(40);
    click(window, doc.querySelector('.page-option'));
    await wait(40);
    await passGovernance(ctx, 'govExistingChecks');

    const [introBox, qaBox] = doc.querySelectorAll('.area-checkbox');
    introBox.checked = true; fire(window, introBox, 'change');
    qaBox.checked = true; fire(window, qaBox, 'change');
    await wait(20);
    const field = (i) => doc.querySelector(`.structured-field[data-area-index="${i}"]`);
    click(window, field(0).querySelector('.area-action-btn[data-action="change"]'));
    click(window, field(1).querySelector('.area-action-btn[data-action="change"]'));
    await wait(20);

    const current = field(0).querySelector('.sf-current');
    check('the current wording is filled in from the live page', current.value === 'Sleep matters.' && current.readOnly);
    check('and the new wording starts from it', field(0).querySelector('.sf-input').value === 'Sleep matters.');
    click(window, field(0).querySelector('.sf-live-edit'));
    check('"Not right?" lets them correct it', !current.readOnly && !field(0).querySelector('.sf-live-note'));

    const pick = field(1).querySelector('.sf-entry-select');
    check('a repeating section asks which entry', !!pick && pick.options.length === 3 && pick.options[2].textContent === 'Is napping OK?');
    pick.value = '1'; fire(window, pick, 'change');
    const inputs = [...field(1).querySelectorAll('.sf-group-input')].map((i) => i.value);
    check('picking one fills in its words', field(1).querySelector('.sf-current').value === 'Question: Is napping OK?\nAnswer: Yes, until about 3.'
        && inputs[0] === 'Is napping OK?' && inputs[1] === 'Yes, until about 3.');
}

// A documents section changed by uploading a new file: the file is the change,
// so what's there now is optional, but sent when given. Regression: it was
// dropped, and the server then refused the request at the final submit.
async function fileSectionChange() {
    const ctx = await loadWizard({ cptTypes: { pages: {
        slug: 'pages', name: 'Pages', request_mode: 'normal',
        form_config: { content_areas: [
            { name: 'Documents', type: 'file', required: false },
            { name: 'Show in menu', type: 'checkbox', required: false },
        ] },
    } } });
    const { window, doc } = ctx;
    const $ = (id) => doc.getElementById(id);
    await chooseSiteAndReachStepTwo(ctx);
    click(window, doc.querySelector('.lane-option[data-lane="change"]'));
    await wait(40);
    click(window, doc.querySelector('.page-option'));
    await wait(40);
    await passGovernance(ctx, 'govExistingChecks');
    check('a page type with sections lists them', visible(doc, 'changes') && doc.querySelectorAll('.area-checkbox').length === 2);

    const [docsBox, menuBox] = doc.querySelectorAll('.area-checkbox');
    docsBox.checked = true; fire(window, docsBox, 'change');
    menuBox.checked = true; fire(window, menuBox, 'change');
    await wait(20);
    const field = (i) => doc.querySelector(`.structured-field[data-area-index="${i}"]`);
    click(window, field(0).querySelector('.area-action-btn[data-action="change"]'));
    click(window, field(1).querySelector('.area-action-btn[data-action="change"]'));
    await wait(20);

    chooseFiles(window, field(0).querySelector('.sf-file-input'), ['leaflet-2027.pdf']);
    await wait(80);
    setValue(window, field(0).querySelector('.sf-file-title'), 'Referral leaflet 2027');
    setValue(window, field(0).querySelector('.sf-file-desc'), 'Replaces the 2026 leaflet.');
    setValue(window, field(0).querySelector('.sf-current'), 'The 2026 referral leaflet');
    const tick = field(1).querySelector('.sf-checkbox');
    tick.checked = true; fire(window, tick, 'change');

    click(window, $('nextBtn'));
    await wait(60);
    check('a checkbox change asks what is there now, on its own step', visible(doc, 'changes')
        && errorsIn(doc.querySelector('[data-panel="changes"]')).includes("Say what's there now so we can show the change"));
    setValue(window, field(1).querySelector('.sf-current'), 'No');
    click(window, $('nextBtn'));
    await wait(60);
    if (!$('readingAgeWarning').classList.contains('hidden')) { click(window, $('readingAgeSubmitAnyway')); await wait(40); }
    check('a file change moves on from step 3', !visible(doc, 'changes'));
    await finishChangeLane(ctx);

    click(window, $('submitBtn'));
    await wait(200);
    const items = ctx.getSubmitted()?.items || [];
    const docs = items.find((i) => i.content_area === 'Documents');
    const menu = items.find((i) => i.content_area === 'Show in menu');
    check('the file change sends its file', docs?.action_type === 'change' && docs.files.length === 1 && docs.files[0].title === 'Referral leaflet 2027');
    check('the file change sends what is there now', docs?.current_content === 'The 2026 referral leaflet');
    check('the checkbox change sends what is there now', menu?.current_content === 'No' && menu.description === 'Yes');
    if (ctx.errors.length) console.log('  errors:', JSON.stringify(ctx.errors.slice(0, 3)));
    check('the file change raised no errors', ctx.errors.length === 0);
}

// #21: a reload keeps the request, and Start again clears it.
async function draftsSurviveReload() {
    // Change lane, stopped at step 3.
    const a = await loadWizard();
    {
        const { window, doc } = a;
        const $ = (id) => doc.getElementById(id);
        await chooseSiteAndReachStepTwo(a);
        click(window, doc.querySelector('.lane-option[data-lane="change"]'));
        await wait(40);
        const opening = doc.querySelectorAll('#pageList input[name="wizard_page"]')[1];
        opening.checked = true; fire(window, opening, 'change');
        await passGovernance(a, 'govExistingChecks');
        const first = doc.querySelector('.line-item');
        const change = first.querySelector('.action-type[value="change"]');
        change.checked = true; fire(window, change, 'change');
        setValue(window, first.querySelector('.item-current'), 'Open Monday to Friday.');
        setValue(window, first.querySelector('.item-description'), 'Open Monday to Saturday.');
        chooseFiles(window, first.querySelector('.file-input'), ['rota.pdf']);
        click(window, $('addItemBtn'));
        await wait(20);
        const second = doc.querySelectorAll('.line-item')[1];
        const add = second.querySelector('.action-type[value="add"]');
        add.checked = true; fire(window, add, 'change');
        setValue(window, second.querySelector('.item-description'), 'Add the Saturday clinic.');
        await wait(200);
    }
    const changeDraft = a.saved();
    check('the draft keeps the line items', changeDraft?.items?.length === 2 && changeDraft.items[0].current === 'Open Monday to Friday.');
    check('the draft keeps no files', !JSON.stringify(changeDraft).includes('rota.pdf') && changeDraft.hadFiles === true);

    const b = await loadWizard({ session: changeDraft });
    {
        const { window, doc } = b;
        const $ = (id) => doc.getElementById(id);
        await wait(250);
        check('a reload returns to the saved step', visible(doc, 'changes') && /Step 3/.test($('stepLabel').textContent));
        check('a reload keeps the chosen page', doc.querySelector('#pageList .page-option.selected')?.dataset.title === 'Opening times');
        const items = doc.querySelectorAll('.line-item');
        check('a reload keeps every change', items.length === 2
            && items[0].querySelector('.action-type:checked')?.value === 'change'
            && items[0].querySelector('.item-current').value === 'Open Monday to Friday.'
            && items[0].querySelector('.item-description').value === 'Open Monday to Saturday.'
            && items[1].querySelector('.item-description').value === 'Add the Saturday clinic.');
        check('a restored draft says so and offers Start again', !$('draftRestored').classList.contains('hidden') && !!$('startAgainBtn'));
        check('a restored draft asks for files again', !$('draftFilesNote').classList.contains('hidden'));
        check('the restored change still links to its page', items[0].querySelector('.open-page-link').getAttribute('href')?.endsWith('/opening-times'));
        check('the gate is not asked again on the way back', $('governanceGate').classList.contains('hidden'));
        setValue(window, $('requesterName'), 'Sam Carer');
        await wait(150);
        click(window, $('startAgainBtn'));
        click(window, $('startAgainBtn'));
        await wait(20);
        const kept = b.saved();
        check('Start again clears the request', kept && !kept.siteId && !kept.items && !kept.lane);
        check('Start again keeps your details', kept?.requesterName === 'Sam Carer');
        if (b.errors.length) console.log('  errors:', JSON.stringify(b.errors.slice(0, 3)));
        check('restoring a change draft raised no errors', b.errors.length === 0);
    }

    // Content lane, stopped at step 4; then submitted, which clears the draft.
    const c = await loadWizard();
    {
        const { window, doc } = c;
        const $ = (id) => doc.getElementById(id);
        await chooseSiteAndReachStepTwo(c);
        click(window, doc.querySelector('.lane-option[data-lane="content"]'));
        await wait(40);
        click(window, $('nextBtn'));
        await wait(60);
        setValue(window, $('briefAchieve'), 'Fewer calls about the first appointment.');
        setValue(window, $('briefKnowOrDo'), 'What to bring.');
        const aud = doc.querySelectorAll('.brief-audience')[1];
        aud.checked = true; fire(window, aud, 'change');
        const yes = doc.querySelector('input[name="brief_exists"][value="yes"]');
        yes.checked = true; fire(window, yes, 'change');
        setValue(window, $('briefExistsDetail'), 'An old leaflet.');
        click(window, $('nextBtn'));
        await wait(60);
        const ct = doc.querySelectorAll('input[name="content_type"]')[2];
        ct.checked = true; fire(window, ct, 'change');
        const extra = doc.querySelector('.additional-site');
        extra.checked = true; fire(window, extra, 'change');
        await wait(200);
    }
    const contentDraft = c.saved();
    const d = await loadWizard({ session: contentDraft, submitOk: true });
    {
        const { window, doc } = d;
        const $ = (id) => doc.getElementById(id);
        await wait(250);
        check('a content draft returns to its step', visible(doc, 'where') && /Step 4/.test($('stepLabel').textContent));
        check('a content draft keeps the brief', $('briefAchieve').value === 'Fewer calls about the first appointment.'
            && doc.querySelectorAll('.brief-audience')[1].checked
            && doc.querySelector('input[name="brief_exists"][value="yes"]').checked
            && $('briefExistsDetail').value === 'An old leaflet.');
        check('a content draft keeps the type and extra sites', doc.querySelectorAll('input[name="content_type"]')[2].checked
            && doc.querySelector(`.additional-site[value="${contentDraft.additionalSites[0]}"]`)?.checked);
        check('a draft without files says nothing about files', $('draftFilesNote').classList.contains('hidden'));

        click(window, $('nextBtn'));
        await wait(60);
        setValue(window, $('requesterName'), 'Jo Parent');
        setValue(window, $('requesterEmail'), 'jo@example.com');
        const noDeadline = doc.querySelector('input[name="has_deadline"][value="no"]');
        noDeadline.checked = true; fire(window, noDeadline, 'change');
        click(window, $('nextBtn'));
        await wait(80);
        click(window, $('submitBtn'));
        await wait(200);
        check('submitting sends the restored brief', d.getSubmitted()?.content_brief?.achieve === 'Fewer calls about the first appointment.');
        check('a successful submit clears the draft', d.saved() === null);
        if (d.errors.length) console.log('  errors:', JSON.stringify(d.errors.slice(0, 3)));
        check('restoring a content draft raised no errors', d.errors.length === 0);
    }
}

// Bugs and ideas: "Report something that's broken" asks first whether it's
// really a page fix; ideas come from the quiet "Suggest an improvement" line.
async function bugLane() {
    const ctx = await loadWizard({ submitOk: true });
    const { window, doc } = ctx;
    const $ = (id) => doc.getElementById(id);

    await chooseSiteAndReachStepTwo(ctx);
    click(window, doc.querySelector('.lane-option[data-lane="issue"]'));
    await wait(40);
    check('the broken option asks whether it is a page fix', !$('brokenCheck').classList.contains('hidden'));
    check('the broken option hides the page picker', $('lanePickerWrap').classList.contains('hidden'));

    click(window, $('nextBtn'));
    await wait(60);
    check('the page-fix question must be answered', visible(doc, 'page')
        && errorsIn(doc.querySelector('[data-panel="page"]')).includes("Say whether it's the information on the page that's wrong"));

    const fault = doc.querySelector('input[name="broken_check"][value="fault"]');
    fault.checked = true; fire(window, fault, 'change');
    click(window, $('nextBtn'));
    await wait(60);
    check('the bug lane skips the governance gate', $('governanceGate').classList.contains('hidden'));
    check('bug step 3 asks what is wrong', visible(doc, 'issue') && /what's wrong/i.test($('issueHeading').textContent));
    check('bug step 3 hides the idea questions', $('issueIdeaFields').classList.contains('hidden'));

    click(window, $('nextBtn'));
    await wait(60);
    const issueErrors = errorsIn(doc.querySelector('[data-panel="issue"]'));
    check('an empty bug report names each missing answer', issueErrors.length === 5 && issueErrors.includes("Say what's wrong, in a sentence"));

    setValue(window, $('issueSummary'), 'The referral form goes blank');
    setValue(window, $('bugWhatHappened'), 'Pressed Submit, page went blank.');
    setValue(window, $('bugExpected'), 'A thank-you page.');
    const freq = doc.querySelector('input[name="bug_frequency"][value="every_time"]');
    freq.checked = true; fire(window, freq, 'change');
    const affects = doc.querySelector('input[name="bug_affects"][value="everyone"]');
    affects.checked = true; fire(window, affects, 'change');
    click(window, $('nextBtn'));
    await wait(60);
    check('bug step 4 asks where', visible(doc, 'issue-where'));
    check('bug step 4 pre-fills the device', !!doc.querySelector('input[name="bug_device"]:checked'));

    click(window, $('nextBtn'));
    await wait(60);
    check('where must be answered', errorsIn(doc.querySelector('[data-panel="issue-where"]')).includes('Say where it is'));

    const page = doc.querySelector('input[name="issue_where"][value="page"]');
    page.checked = true; fire(window, page, 'change');
    setValue(window, $('issueUrlInput'), 'https://elsewhere.example/page');
    click(window, $('nextBtn'));
    await wait(60);
    check('a page on another site is refused', visible(doc, 'issue-where')
        && errorsIn(doc.querySelector('[data-panel="issue-where"]')).some((e) => /isn't on/.test(e)));

    const domain = doc.querySelector('.site-option').dataset.domain;
    setValue(window, $('issueUrlInput'), `https://${domain}/referrals`);
    setValue(window, $('bugErrorMessage'), 'Error 500');
    chooseFiles(window, $('issueFileInput'), ['screenshot.png']);
    await wait(60);
    check('the screenshot is listed on the bug step', /screenshot\.png/.test($('issueFileList').textContent));

    click(window, $('nextBtn'));
    await wait(60);
    check('bug step 5 shows details and questions together', visible(doc, 'details') && visible(doc, 'questions'));
    check('the bug lane asks only bug-and-idea questions', [...doc.querySelectorAll('.question-group:not(.hidden)')].every((g) => g.dataset.appliesTo === 'issue'));
    await finishChangeLane(ctx);

    const review = $('reviewContent').textContent || '';
    check('bug review shows the problem', review.includes('The referral form goes blank') && review.includes('Every time'));
    check('bug review shows the page and screenshot', review.includes(`https://${domain}/referrals`) && review.includes('screenshot.png'));

    click(window, $('submitBtn'));
    await wait(200);
    const payload = ctx.getSubmitted();
    if (ctx.errors.length) console.log('  errors:', JSON.stringify(ctx.errors.slice(0, 3)));
    check('bug submit raised no errors', ctx.errors.length === 0);
    check('payload is a bug', payload?.request_type === 'bug' && payload?.cpt_slug === 'issue');
    check('payload carries the answers', payload?.issue?.summary === 'The referral form goes blank'
        && payload?.issue?.frequency === 'every_time' && payload?.issue?.affects === 'everyone'
        && payload?.issue?.error_message === 'Error 500' && !!payload?.issue?.device);
    check('payload carries the page', payload?.page_url === `https://${domain}/referrals`);
    check('payload carries the screenshot', payload?.brief_files?.[0]?.original_name === 'screenshot.png');
    check('payload has no line items', Array.isArray(payload?.items) && payload.items.length === 0);
}

async function ideaLane() {
    const ctx = await loadWizard({ submitOk: true });
    const { window, doc } = ctx;
    const $ = (id) => doc.getElementById(id);

    await chooseSiteAndReachStepTwo(ctx);
    click(window, doc.querySelector('.lane-option-quiet[data-lane="idea"]'));
    await wait(40);
    check('an idea skips the page-fix question', $('brokenCheck').classList.contains('hidden'));
    check('the idea line shows as chosen', doc.querySelector('.lane-option-quiet').classList.contains('border-primary')
        && !doc.querySelector('.lane-option[data-lane="issue"]').classList.contains('border-primary'));
    click(window, $('nextBtn'));
    await wait(60);
    check('idea step 3 asks about the idea', visible(doc, 'issue') && /your idea/i.test($('issueHeading').textContent));
    check('idea step 3 hides the bug questions', $('issueBugFields').classList.contains('hidden'));

    click(window, $('nextBtn'));
    await wait(60);
    check('an empty idea names each missing answer', errorsIn(doc.querySelector('[data-panel="issue"]')).length === 3);

    setValue(window, $('issueSummary'), 'Opening times on service pages');
    setValue(window, $('ideaProblem'), "Families can't find clinic times on their phone.");
    const aud = doc.querySelector('.idea-audience[value="public"]');
    aud.checked = true; fire(window, aud, 'change');
    click(window, $('nextBtn'));
    await wait(60);
    check('idea step 4 hides the device questions', $('issueBugExtras').classList.contains('hidden'));

    const site = doc.querySelector('input[name="issue_where"][value="site"]');
    site.checked = true; fire(window, site, 'change');
    setValue(window, $('ideaExampleUrl'), 'example.org/clinics');
    click(window, $('nextBtn'));
    await wait(60);
    await finishChangeLane(ctx);

    const review = $('reviewContent').textContent || '';
    check('idea review shows the idea and where', review.includes('Opening times on service pages') && review.includes('Across the whole site'));

    click(window, $('submitBtn'));
    await wait(200);
    const payload = ctx.getSubmitted();
    check('idea submit raised no errors', ctx.errors.length === 0);
    check('payload is an idea for the whole site', payload?.request_type === 'idea' && payload?.page_url === 'whole-site');
    check('payload carries the idea', payload?.issue?.problem === "Families can't find clinic times on their phone."
        && payload?.issue?.audience?.[0] === 'public' && payload?.issue?.example_url === 'https://example.org/clinics'
        && payload?.issue?.frequency === undefined);
}

// Wrong information on a page is a page fix, which goes through approval:
// answering yes moves to "Fix or update a page" on the same site.
async function brokenButReallyAPageFix() {
    const ctx = await loadWizard();
    const { window, doc } = ctx;
    const $ = (id) => doc.getElementById(id);

    await chooseSiteAndReachStepTwo(ctx);
    click(window, doc.querySelector('.lane-option[data-lane="issue"]'));
    await wait(40);
    const yes = doc.querySelector('input[name="broken_check"][value="content"]');
    yes.checked = true; fire(window, yes, 'change');
    await wait(40);
    check('yes switches to fixing a page', doc.querySelector('.lane-option[data-lane="change"]').classList.contains('border-primary')
        && !doc.querySelector('.lane-option[data-lane="issue"]').classList.contains('border-primary'));
    check('yes shows the page picker', !$('lanePickerWrap').classList.contains('hidden') && $('brokenCheck').classList.contains('hidden'));
    check('yes says why it switched', !$('switchedToFix').classList.contains('hidden') && /page fix/.test($('switchedToFix').textContent));
    check('the site is kept', !!$('siteSelect').value);

    click(window, doc.querySelector('.lane-option[data-lane="issue"]'));
    await wait(40);
    check('coming back to broken asks again', !doc.querySelector('input[name="broken_check"]:checked')
        && !$('brokenCheck').classList.contains('hidden') && $('switchedToFix').classList.contains('hidden'));
    if (ctx.errors.length) console.log('  errors:', JSON.stringify(ctx.errors.slice(0, 3)));
    check('switching to a page fix raised no errors', ctx.errors.length === 0);
}

async function issueDraftSurvivesReload() {
    const a = await loadWizard();
    {
        const { window, doc } = a;
        const $ = (id) => doc.getElementById(id);
        await chooseSiteAndReachStepTwo(a);
        click(window, doc.querySelector('.lane-option-quiet[data-lane="idea"]'));
        await wait(40);
        click(window, $('nextBtn'));
        await wait(60);
        setValue(window, $('issueSummary'), 'A map of clinics');
        setValue(window, $('ideaProblem'), 'People get lost.');
        const aud = doc.querySelector('.idea-audience[value="staff"]');
        aud.checked = true; fire(window, aud, 'change');
        click(window, $('nextBtn'));
        await wait(200);
    }
    const b = await loadWizard({ session: a.saved() });
    {
        const { doc } = b;
        const $ = (id) => doc.getElementById(id);
        await wait(250);
        check('an idea draft returns to its step', visible(doc, 'issue-where') && /Step 4/.test($('stepLabel').textContent));
        check('an idea draft keeps its answers', $('issueSummary').value === 'A map of clinics'
            && $('ideaProblem').value === 'People get lost.'
            && doc.querySelector('.idea-audience[value="staff"]').checked
            && !$('issueIdeaExtras').classList.contains('hidden'));
        check('restoring an idea draft raised no errors', b.errors.length === 0);
    }
}

// "Submit a blog post": only on a site with a blog. With a content designer it
// is the finished post, straight to the content queue; without one it is a new
// page of the blog's type, written in the change lane.
async function blogPostWithDesigner() {
    {
        const ctx = await loadWizard();
        await chooseSiteAndReachStepTwo(ctx);
        check('no blog option for a site without a blog', ctx.doc.getElementById('laneBlogCard').classList.contains('hidden'));
    }

    const ctx = await loadWizard({ submitOk: true });
    const { window, doc } = ctx;
    const $ = (id) => doc.getElementById(id);
    const siteOption = doc.querySelector('.site-option');
    siteOption.dataset.blog = '1';
    await chooseSiteAndReachStepTwo(ctx);
    check('a site with a blog offers a blog post', !$('laneBlogCard').classList.contains('hidden'));

    click(window, $('laneBlogCard'));
    await wait(40);
    check('the blog option shows as chosen', $('laneBlogCard').classList.contains('border-primary')
        && !doc.querySelector('.lane-option[data-lane="content"]').classList.contains('border-primary'));
    check('a blog post needs no page and no content-lane preview', $('lanePickerWrap').classList.contains('hidden')
        && $('laneContentPreview').classList.contains('hidden') && $('laneNewPage').classList.contains('hidden'));

    click(window, $('nextBtn'));
    await wait(60);
    check('step 3 asks for the post', visible(doc, 'blog') && $('stepTitle').textContent === 'Your post');

    click(window, $('nextBtn'));
    await wait(60);
    const errs = errorsIn(doc.querySelector('[data-panel="blog"]'));
    check('a blog post needs a title and the post', errs.includes('Give the post a title')
        && errs.includes('Add the post: type it in, or attach it as a document'));

    setValue(window, $('blogTitle'), 'Our new podiatry clinic opens in March');
    setValue(window, $('blogBody'), 'We are opening a podiatry clinic in March.');
    chooseFiles(window, $('blogFileInput'), ['clinic.jpg']);
    await wait(60);
    check('a picture is listed with the post', /clinic\.jpg/.test($('blogFileList').textContent));
    click(window, $('nextBtn'));
    await wait(60);
    check('step 4 asks the check questions', visible(doc, 'questions') && !visible(doc, 'details'));
    check('the date asked about is when it goes live', /go live/.test($('hasDeadlineLabel').textContent));
    check('a blog post is kept in the draft', ctx.saved()?.blogPost === true && ctx.saved()?.blog?.title === 'Our new podiatry clinic opens in March');

    await finishChangeLane(ctx);
    const review = $('reviewContent').textContent || '';
    check('review shows the post', review.includes('A blog post') && review.includes('Our new podiatry clinic opens in March')
        && review.includes('clinic.jpg'));

    click(window, $('submitBtn'));
    await wait(200);
    const p = ctx.getSubmitted();
    if (ctx.errors.length) console.log('  errors:', JSON.stringify(ctx.errors.slice(0, 3)));
    check('blog post submit raised no errors', ctx.errors.length === 0);
    check('it is sent as a blog post for the content queue', p?.request_type === 'content' && p?.content_type === 'blog_post'
        && p?.page_title === 'Our new podiatry clinic opens in March' && p?.cpt_slug === 'content'
        && p?.site_id === parseInt(siteOption.dataset.value) && p?.additional_site_ids?.length === 0);
    check('the post goes as its wording, with its picture', p?.content_brief?.existing_wording === 'We are opening a podiatry clinic in March.'
        && p?.brief_files?.[0]?.original_name === 'clinic.jpg');
}

async function blogPostWithoutDesigner() {
    const ctx = await loadWizard({ submitOk: true, blogCptSlug: 'pages', cptTypes: { pages: {
        slug: 'pages', name: 'Pages', request_mode: 'normal', form_config: {},
    } } });
    const { window, doc } = ctx;
    const $ = (id) => doc.getElementById(id);
    const siteOption = doc.querySelector('.site-option');
    siteOption.dataset.blog = '1';
    siteOption.dataset.contentDesigner = '0';
    await chooseSiteAndReachStepTwo(ctx);

    click(window, $('laneBlogCard'));
    await wait(40);
    check('without a designer a blog post is a new page', !$('laneNewPage').classList.contains('hidden')
        && $('laneBlogCard').classList.contains('border-primary')
        && !doc.querySelector('.lane-option[data-lane="content"]').classList.contains('border-primary'));
    check('the blog page type is chosen for them', $('newPageCpt').value === 'pages' && $('newPageCptWrap').classList.contains('hidden'));
    check('it is worded as a blog post', $('newPageIntroTitle').textContent === 'Your blog post' && /Post title/.test($('newPageTitleLabel').textContent));

    setValue(window, $('newPageTitle'), 'Our new podiatry clinic opens in March');
    click(window, $('nextBtn'));
    await wait(60);
    check('step 3 is writing the post', visible(doc, 'changes') && $('stepTitle').textContent === 'Write the post');
    setValue(window, doc.querySelector('.line-item .item-description'), 'We are opening a podiatry clinic in March.');
    click(window, $('nextBtn'));
    await wait(60);
    if (!$('readingAgeWarning').classList.contains('hidden')) { click(window, $('readingAgeSubmitAnyway')); await wait(40); }
    await finishChangeLane(ctx);
    check('review names the new blog post', /New blog post: Our new podiatry clinic opens in March/.test($('reviewContent').textContent));

    click(window, $('submitBtn'));
    await wait(200);
    const p = ctx.getSubmitted();
    check('it is sent as a change request for a new page of the blog type', p?.request_type === 'change' && p?.is_new_page === true
        && p?.cpt_slug === 'pages' && p?.page_title === 'Our new podiatry clinic opens in March');

    // Choosing "Add something new" instead puts the ordinary new-page wording back.
    const b = await loadWizard({ blogCptSlug: 'pages' });
    const opt = b.doc.querySelector('.site-option');
    opt.dataset.blog = '1';
    opt.dataset.contentDesigner = '0';
    await chooseSiteAndReachStepTwo(b);
    click(b.window, b.doc.getElementById('laneBlogCard'));
    await wait(30);
    click(b.window, b.doc.querySelector('.lane-option[data-lane="content"]'));
    await wait(30);
    check('"Add something new" is a plain new page again', b.doc.getElementById('newPageIntroTitle').textContent === 'A new page, in your words'
        && !b.doc.getElementById('newPageCptWrap').classList.contains('hidden')
        && !b.doc.getElementById('laneBlogCard').classList.contains('border-primary'));
}

async function blogDraftSurvivesReload() {
    const a = await loadWizard();
    {
        const { window, doc } = a;
        const $ = (id) => doc.getElementById(id);
        doc.querySelector('.site-option').dataset.blog = '1';
        await chooseSiteAndReachStepTwo(a);
        click(window, $('laneBlogCard'));
        await wait(40);
        click(window, $('nextBtn'));
        await wait(60);
        setValue(window, $('blogTitle'), 'Clinic news');
        setValue(window, $('blogBody'), 'The post.');
        await wait(200);
    }
    const saved = a.saved();
    const b = await loadWizard({ session: saved, blog: true });
    await wait(250);
    const $ = (id) => b.doc.getElementById(id);
    check('a blog draft returns to its step', visible(b.doc, 'blog'));
    check('a blog draft keeps the post', $('blogTitle').value === 'Clinic news' && $('blogBody').value === 'The post.');
    check('restoring a blog draft raised no errors', b.errors.length === 0);
}

console.log(`\nWizard tests against ${BASE}\n`);
await contentLane();
await changeLane();
await sitePickerKeyboard();
await siteLoading();
await questionsByLane();
await pastedAddressAndGate();
await contentHomeAndDuplicates();
await selfService();
await draftsSurviveReload();
await bugLane();
await ideaLane();
await brokenButReallyAPageFix();
await issueDraftSurvivesReload();
await fileSectionChange();
await sharedNeed();
await liveWording();
await newPageWithoutDesigner();
await blogPostWithDesigner();
await blogPostWithoutDesigner();
await blogDraftSurvivesReload();

let passed = 0;
for (const [name, ok] of results) {
    console.log(`  ${ok ? 'PASS' : 'FAIL'}  ${name}`);
    if (ok) passed++;
}
console.log(`\n${passed}/${results.length} checks passed\n`);
process.exit(passed === results.length ? 0 : 1);
