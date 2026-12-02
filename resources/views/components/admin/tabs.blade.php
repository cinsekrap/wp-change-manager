@props(['tabs'])

{{-- The request page carries eleven cards. They all apply, but not at once: what
     you are working on, what you are working from, and what has happened are
     three different questions. --}}
{{-- Folder tabs on a tray: the selected tab is the same surface as the tray
     its cards sit on, so it reads as what you are looking at, not a row of
     links above it. --}}
<div data-tabs>
    <nav class="relative z-10 flex gap-1 -mb-px" role="tablist" aria-label="Request sections">
        @foreach($tabs as $key => $label)
            <button type="button" data-tab="{{ $key }}" role="tab" id="tab-{{ $key }}"
                aria-controls="panel-{{ $key }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}"
                tabindex="{{ $loop->first ? '0' : '-1' }}"
                class="px-4 py-2.5 text-sm font-semibold rounded-t-lg border border-b-0 transition-colors
                       {{ $loop->first
                            ? 'bg-gray-100 border-gray-200 text-gray-900'
                            : 'border-transparent text-gray-500 hover:text-gray-800 hover:bg-gray-100/60' }}">
                {{ $label }}
            </button>
        @endforeach
    </nav>
    <div class="bg-gray-100 border border-gray-200 rounded-b-xl rounded-tr-xl p-3 sm:p-4">
        {{ $slot }}
    </div>
</div>

<script>
(function () {
    var root = document.querySelector('[data-tabs]');
    if (!root) return;
    var buttons = Array.prototype.slice.call(root.querySelectorAll('[data-tab]'));
    var panels = Array.prototype.slice.call(document.querySelectorAll('[data-tab-panel]'));
    var keys = buttons.map(function (b) { return b.dataset.tab; });

    // The panels are written by the page, not this component, so they are tied
    // to their tabs here.
    panels.forEach(function (p) {
        p.setAttribute('role', 'tabpanel');
        if (!p.id) p.id = 'panel-' + p.dataset.tabPanel;
        p.setAttribute('aria-labelledby', 'tab-' + p.dataset.tabPanel);
        p.tabIndex = 0;
    });

    function show(key) {
        buttons.forEach(function (b) {
            var on = b.dataset.tab === key;
            ['bg-gray-100', 'border-gray-200', 'text-gray-900'].forEach(function (c) { b.classList.toggle(c, on); });
            ['border-transparent', 'text-gray-500', 'hover:text-gray-800', 'hover:bg-gray-100/60'].forEach(function (c) { b.classList.toggle(c, !on); });
            b.setAttribute('aria-selected', on ? 'true' : 'false');
            b.tabIndex = on ? 0 : -1;
        });
        panels.forEach(function (p) { p.hidden = p.dataset.tabPanel !== key; });
        // Survives a reload, so an admin who refreshes stays where they were.
        history.replaceState(null, '', '#' + key);
    }

    buttons.forEach(function (b) {
        b.addEventListener('click', function () { show(b.dataset.tab); });

        // Arrow keys move between tabs, as a tab list is expected to behave.
        b.addEventListener('keydown', function (e) {
            var i = buttons.indexOf(b);
            var to = { ArrowRight: i + 1, ArrowLeft: i - 1, Home: 0, End: buttons.length - 1 }[e.key];
            if (to === undefined) return;
            e.preventDefault();
            var next = buttons[(to + buttons.length) % buttons.length];
            show(next.dataset.tab);
            next.focus();
        });
    });

    // A link into the page can name a tab, or an element inside one.
    function resolve(wanted) {
        if (keys.indexOf(wanted) !== -1) return { key: wanted, owner: null };
        var owner = wanted && document.getElementById(wanted);
        var panel = owner && owner.closest('[data-tab-panel]');
        return panel ? { key: panel.dataset.tabPanel, owner: owner } : null;
    }

    function open(target) {
        show(target.key);
        // show() rewrites the address to the tab; keep the element named, so
        // the browser still scrolls to it.
        if (target.owner) history.replaceState(null, '', '#' + target.owner.id);
    }

    var wanted = (location.hash || '').replace('#', '');

    // A form sent back with an error opens on the tab holding it. The address
    // carries no hash after a redirect, so the error would sit there unseen.
    if (!wanted) {
        var error = panels.map(function (p) { return p.querySelector('.field-error'); }).filter(Boolean)[0];
        if (error) wanted = error.closest('[data-tab-panel]').dataset.tabPanel;
    }

    open(resolve(wanted) || { key: keys[0], owner: null });

    // Links within the page, such as the stage's "Next:" line, name a tab or
    // a field inside one.
    window.addEventListener('hashchange', function () {
        var target = resolve((location.hash || '').replace('#', ''));
        if (!target) return;
        open(target);
        if (target.owner) {
            target.owner.scrollIntoView({ block: 'center' });
            if (target.owner.focus) target.owner.focus({ preventScroll: true });
        }
    });
})();
</script>
