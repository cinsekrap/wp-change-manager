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

    const dom = new JSDOM(html, { runScripts: 'dangerously', url: BASE + '/', virtualConsole });
    const { window } = dom;

    // Stub the endpoints the wizard calls, honouring their real shapes:
    // cpts is an array of slug strings.
    let submitted = null;
    const deleted = [];
    let heldUploads = [];
    window.fetch = async (url, o = {}) => {
        const u = String(url);
        if (u.includes('/api/sitemap/status/')) {
            if (opts.delay) await wait(opts.delay);
            return { ok: true, json: async () => (opts.status || { has_data: true, needs_refresh: false }) };
        }
        if (u.includes('/api/sitemap/refresh/')) return { ok: true, json: async () => (opts.refresh || { success: true }) };
        if (u.includes('/api/pages/')) {
            return { ok: true, json: async () => ({
                pages: [
                    { id: 1, url: '/contact-us', title: 'Contact us', page_title: 'Contact us', cpt_slug: 'pages' },
                    { id: 2, url: '/opening-times', title: 'Opening times', page_title: 'Opening times', cpt_slug: 'pages' },
                ],
                cpts: ['pages'],
            }) };
        }
        if (u.includes('/api/suggestions/search')) return { ok: true, json: async () => ({ results: [] }) };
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
            return { ok: true, json: async () => ({ reference: 'CR-TEST', redirect: '/' }) };
        }
        return { ok: true, json: async () => ({}) };
    };

    return {
        window, doc: window.document, errors, warnings, deleted,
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

    await passGovernance(ctx, 'govNewChecks');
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

console.log(`\nWizard tests against ${BASE}\n`);
await contentLane();
await changeLane();
await sitePickerKeyboard();
await siteLoading();

let passed = 0;
for (const [name, ok] of results) {
    console.log(`  ${ok ? 'PASS' : 'FAIL'}  ${name}`);
    if (ok) passed++;
}
console.log(`\n${passed}/${results.length} checks passed\n`);
process.exit(passed === results.length ? 0 : 1);
