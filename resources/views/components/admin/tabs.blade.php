@props(['tabs'])

{{-- The request page carries eleven cards. They all apply, but not at once: what
     you are working on, what you are working from, and what has happened are
     three different questions. --}}
<div class="border-b border-gray-200 mb-6" data-tabs>
    <nav class="flex gap-1 -mb-px" role="tablist" aria-label="Request sections">
        @foreach($tabs as $key => $label)
            <button type="button" data-tab="{{ $key }}" role="tab" id="tab-{{ $key }}"
                aria-controls="panel-{{ $key }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}"
                tabindex="{{ $loop->first ? '0' : '-1' }}"
                class="px-4 py-2.5 text-sm font-semibold border-b-2 transition-colors
                       {{ $loop->first
                            ? 'border-primary text-primary'
                            : 'border-transparent text-gray-500 hover:text-gray-700' }}">
                {{ $label }}
            </button>
        @endforeach
    </nav>
</div>

{{ $slot }}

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
            b.classList.toggle('border-primary', on);
            b.classList.toggle('text-primary', on);
            b.classList.toggle('border-transparent', !on);
            b.classList.toggle('text-gray-500', !on);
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
