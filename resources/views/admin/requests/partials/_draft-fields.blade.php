@php
    $fields = $changeRequest->contentFields();
    $unplacedField = $changeRequest->unplacedDraftField();
    $values = $unplacedField
        ? [$unplacedField => $changeRequest->draft_content]
        : ($changeRequest->draft_fields ?? []);

    // A field renders one of three ways: a single input, a group of sub-fields,
    // or a group that repeats.
    $inputTypes = ['text' => 'text', 'date' => 'date'];
@endphp

@if($unplacedField)
    <div class="mb-6 p-4 bg-you-soft rounded-xl">
        <p class="text-sm text-you">This copy was written as one block of text, so it is all in <strong class="font-semibold">{{ $unplacedField }}</strong> for now. Move each part into the field it belongs in, then save.</p>
    </div>
@elseif($changeRequest->hasUnplacedDraft())
    {{-- No field here takes prose, so the copy is shown as written. --}}
    <div class="mb-6 p-4 bg-you-soft rounded-xl">
        <p class="text-sm text-you mb-2">This copy was written as one block of text. Copy each part into the field it belongs in — saving the fields replaces it.</p>
        <div class="p-3 bg-white border border-line rounded-xl text-sm text-gray-700 whitespace-pre-wrap">{{ $changeRequest->draft_content }}</div>
    </div>
@endif

@foreach($fields as $field)
    @php
        $name = $field['name'];
        $type = $field['type'] ?? 'text';
        $repeats = ! empty($field['repeatable']);
        $subs = $field['sub_fields'] ?? [];
        $id = 'f'.\Illuminate\Support\Str::slug($name);
        $value = $values[$name] ?? null;
        $measured = ! empty($field['reading_age']);
    @endphp

    <div class="mb-6" data-field="{{ $name }}">
        <label class="field-label" @if(! $subs) for="{{ $id }}" @endif>
            {{ $name }}
            @if(! empty($field['required'])) <span class="text-status-error">*</span> @endif
        </label>
        @if(! empty($field['help']))
            <p class="field-help">{{ $field['help'] }}</p>
        @endif

        @if($type === 'file')
            <p class="text-xs text-gray-500">Attach files to the request rather than here.</p>

        @elseif($subs && $repeats)
            @php $rows = collect($value)->filter()->values(); @endphp
            <div data-repeat-list="{{ $name }}" class="space-y-3">
                @foreach($rows->isEmpty() ? [[]] : $rows as $i => $row)
                    <div class="card card-body" data-repeat-row>
                        {{-- Drag by the handle only, so selecting text in a field never moves the entry. --}}
                        <div class="flex items-center gap-2 -mt-1 mb-2">
                            <button type="button" data-repeat-handle
                                class="inline-flex items-center gap-1.5 rounded-md px-1.5 py-1 text-xs text-ink-3 hover:bg-sunk hover:text-ink cursor-grab active:cursor-grabbing touch-none select-none"
                                aria-label="Drag to move this entry in {{ $name }}" title="Drag to move">
                                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><circle cx="7" cy="5" r="1.4"/><circle cx="13" cy="5" r="1.4"/><circle cx="7" cy="10" r="1.4"/><circle cx="13" cy="10" r="1.4"/><circle cx="7" cy="15" r="1.4"/><circle cx="13" cy="15" r="1.4"/></svg>
                                <span data-repeat-position>{{ $i + 1 }}</span>
                            </button>
                        </div>
                        @foreach($subs as $sub)
                            @php $sn = $sub['name']; @endphp
                            <div class="field {{ $loop->last ? 'mb-0' : '' }}">
                                <label class="field-label text-xs">{{ $sn }}</label>
                                @if(($sub['type'] ?? 'text') === 'text')
                                    <input type="text" name="fields[{{ $name }}][{{ $i }}][{{ $sn }}]" data-sub="{{ $sn }}"
                                        value="{{ $row[$sn] ?? '' }}" class="field-input">
                                @else
                                    <textarea rows="2" name="fields[{{ $name }}][{{ $i }}][{{ $sn }}]" data-sub="{{ $sn }}" data-autogrow
                                        @if($measured) data-reading-age-live @endif
                                        class="field-input">{{ $row[$sn] ?? '' }}</textarea>
                                    @if($measured) <div class="mt-1 text-xs text-right" data-reading-age-live-badge></div> @endif
                                @endif
                            </div>
                        @endforeach
                        {{-- In the flow, under the entry it removes: a button pinned to
                             the corner sat over the first field. --}}
                        <div class="flex flex-wrap justify-end gap-2 mt-3">
                            <button type="button" data-repeat-move="-1" class="btn btn-secondary btn-sm">Move up</button>
                            <button type="button" data-repeat-move="1" class="btn btn-secondary btn-sm">Move down</button>
                            <button type="button" data-repeat-remove class="btn btn-danger btn-sm">Remove</button>
                        </div>
                    </div>
                @endforeach
            </div>
            {{-- The visible label leans on the button sitting under its own list;
                 the accessible name says which list, since a page has several. --}}
            <button type="button" data-repeat-add="{{ $name }}" class="btn btn-secondary btn-sm mt-3"
                aria-label="Add another entry to {{ $name }}">
                Add another
            </button>

        @elseif($subs)
            <div class="card card-body">
                @foreach($subs as $sub)
                    @php $sn = $sub['name']; @endphp
                    <div class="field {{ $loop->last ? 'mb-0' : '' }}">
                        <label class="field-label text-xs">{{ $sn }}</label>
                        @if(($sub['type'] ?? 'text') === 'text')
                            <input type="text" name="fields[{{ $name }}][{{ $sn }}]" data-sub="{{ $sn }}"
                                value="{{ is_array($value) ? ($value[$sn] ?? '') : '' }}" class="field-input">
                        @else
                            <textarea rows="2" name="fields[{{ $name }}][{{ $sn }}]" data-sub="{{ $sn }}" data-autogrow
                                @if($measured) data-reading-age-live @endif
                                class="field-input">{{ is_array($value) ? ($value[$sn] ?? '') : '' }}</textarea>
                            @if($measured) <div class="mt-1 text-xs text-right" data-reading-age-live-badge></div> @endif
                        @endif
                    </div>
                @endforeach
            </div>

        @elseif(isset($inputTypes[$type]))
            <input type="{{ $inputTypes[$type] }}" id="{{ $id }}" name="fields[{{ $name }}]"
                value="{{ is_array($value) ? '' : $value }}"
                @if(! empty($field['placeholder'])) placeholder="{{ $field['placeholder'] }}" @endif
                class="field-input">
            @if($type === 'text') @include('admin.requests.partials._word-count') @endif

        @else
            <textarea id="{{ $id }}" name="fields[{{ $name }}]" rows="5" data-autogrow
                @if(! empty($field['placeholder'])) placeholder="{{ $field['placeholder'] }}" @endif
                @if($measured) data-reading-age-live @endif
                class="field-input">{{ is_array($value) ? '' : $value }}</textarea>
            @include('admin.requests.partials._word-count')
            {{-- A badge only: the save gate reads the whole draft below, since a
                 short field never has enough words to score on its own. --}}
            @if($measured) <div class="mt-1 text-xs text-right" data-reading-age-live-badge></div> @endif
        @endif
    </div>
@endforeach

{{-- The text clinicians approve is every field run together, so that is what
     gets one reading age and the check on saving. --}}
<div class="pt-4 border-t border-line-soft" data-whole-draft>
    <p class="text-xs text-gray-500 text-right">The whole draft, as the clinical approver reads it</p>
    <textarea id="draftWhole" hidden aria-hidden="true" tabindex="-1">{{ $changeRequest->draft_content }}</textarea>
    @include('partials.reading-age', ['field' => 'draftWhole'])
</div>

<script>
(function () {
    // Indexes are rewritten across the whole list after every change. Numbering a
    // new row by the row count collides after a middle row is removed — two rows
    // share an index and one is silently lost on save.
    function renumber(list) {
        var rows = list.querySelectorAll('[data-repeat-row]');
        rows.forEach(function (row, i) {
            row.querySelectorAll('[name]').forEach(function (input) {
                input.name = input.name.replace(/\[\d+\]/, '[' + i + ']');
            });
            var position = row.querySelector('[data-repeat-position]');
            if (position) position.textContent = i + 1;
            // Nowhere to move to: the button stays put rather than doing nothing.
            var up = row.querySelector('[data-repeat-move="-1"]');
            var down = row.querySelector('[data-repeat-move="1"]');
            if (up) up.disabled = i === 0;
            if (down) down.disabled = i === rows.length - 1;
        });
    }

    // The order is what gets saved, and what the clinician reads, so the
    // whole-draft text and anything watching for unsaved changes hear of it.
    function moved(list) {
        renumber(list);
        var first = list.querySelector('[name]');
        if (first) first.dispatchEvent(new Event('input', { bubbles: true }));
    }

    document.querySelectorAll('[data-repeat-list]').forEach(renumber);

    // Move up and Move down: the same as dragging, from the keyboard.
    document.addEventListener('click', function (e) {
        var button = e.target.closest('[data-repeat-move]');
        if (!button) return;
        var row = button.closest('[data-repeat-row]');
        var list = row.parentElement;
        if (button.dataset.repeatMove === '-1' && row.previousElementSibling) {
            list.insertBefore(row, row.previousElementSibling);
        } else if (button.dataset.repeatMove === '1' && row.nextElementSibling) {
            list.insertBefore(row.nextElementSibling, row);
        } else {
            return;
        }
        moved(list);
        // Keep focus on the entry that moved, so pressing again keeps moving it.
        (button.disabled ? row.querySelector('[data-repeat-move]:not([disabled])') : button)?.focus();
    });

    // Dragging by the handle, with pointer events so it works with a mouse,
    // a pen or a finger. Entries swap as the pointer passes their middle.
    document.addEventListener('pointerdown', function (e) {
        var handle = e.target.closest('[data-repeat-handle]');
        if (!handle || e.button > 0) return;
        var row = handle.closest('[data-repeat-row]');
        var list = row.parentElement;
        if (list.querySelectorAll('[data-repeat-row]').length < 2) return;

        e.preventDefault();
        // Listened for on the whole page: moving the entry takes the handle out of
        // the page for a moment, which would end a capture on the handle itself.
        row.classList.add('ring-2', 'ring-primary', 'shadow-lg', 'relative', 'z-10');
        var changed = false;

        function onMove(ev) {
            if (ev.pointerId !== e.pointerId) return;
            var rows = Array.prototype.filter.call(list.querySelectorAll('[data-repeat-row]'), function (r) { return r !== row; });
            var before = null;
            for (var i = 0; i < rows.length; i++) {
                var box = rows[i].getBoundingClientRect();
                if (ev.clientY < box.top + box.height / 2) { before = rows[i]; break; }
            }
            if (before !== row.nextElementSibling && !(before === null && row === list.lastElementChild)) {
                list.insertBefore(row, before);
                changed = true;
            }
            // Keep the entry in view when dragging near the window's edge.
            if (ev.clientY < 60) window.scrollBy(0, -12);
            else if (ev.clientY > window.innerHeight - 60) window.scrollBy(0, 12);
        }
        function onUp(ev) {
            if (ev.pointerId !== e.pointerId) return;
            window.removeEventListener('pointermove', onMove);
            window.removeEventListener('pointerup', onUp);
            window.removeEventListener('pointercancel', onUp);
            row.classList.remove('ring-2', 'ring-primary', 'shadow-lg', 'relative', 'z-10');
            if (changed) moved(list);
        }
        window.addEventListener('pointermove', onMove);
        window.addEventListener('pointerup', onUp);
        window.addEventListener('pointercancel', onUp);
    });

    // A row is cloned from one that is already there, so its markup lives in one
    // place rather than being written twice.
    document.querySelectorAll('[data-repeat-add]').forEach(function (button) {
        button.addEventListener('click', function () {
            var list = document.querySelector('[data-repeat-list="' + button.dataset.repeatAdd + '"]');
            var rows = list.querySelectorAll('[data-repeat-row]');
            var copy = rows[rows.length - 1].cloneNode(true);

            copy.querySelectorAll('[name]').forEach(function (input) {
                if (input.tagName === 'TEXTAREA') { input.textContent = ''; }
                input.value = '';
            });

            list.appendChild(copy);
            renumber(list);
            // Repaint what was cloned along with the row: its badge still shows
            // the reading age of the row it was copied from.
            copy.querySelectorAll('[name]').forEach(function (input) {
                input.dispatchEvent(new Event('input', { bubbles: true }));
            });
        });
    });

    // Words so far against each field's limit.
    function countWords(input) {
        var counter = input.id && document.querySelector('[data-word-count-for="' + input.id + '"]');
        if (!counter) return;
        var count = input.value.trim() ? input.value.trim().split(/\s+/).length : 0;
        var over = count > Number(counter.dataset.limit);
        counter.querySelector('[data-word-count]').textContent = count;
        counter.classList.toggle('text-you', over);
        counter.classList.toggle('font-medium', over);
        counter.classList.toggle('text-gray-500', !over);
    }

    // The draft as ChangeRequest::renderDraftFields writes it down: each field's
    // name over its entries, sub-fields as "name: value". That is the text the
    // clinician approves, so it is the text the reading age is taken from.
    function renderWhole(form) {
        var out = [];
        form.querySelectorAll('[data-field]').forEach(function (block) {
            var list = block.querySelector('[data-repeat-list]');
            var entries = list ? list.querySelectorAll('[data-repeat-row]') : [block];
            Array.prototype.forEach.call(entries, function (entry) {
                var parts = [];
                entry.querySelectorAll('[name^="fields["]').forEach(function (input) {
                    var v = input.value.trim();
                    if (v) parts.push(input.dataset.sub ? input.dataset.sub + ': ' + v : v);
                });
                if (parts.length) out.push(block.dataset.field + '\n' + parts.join('\n'));
            });
        });
        return out.join('\n\n');
    }

    document.addEventListener('input', function (e) {
        var input = e.target;
        if (!input.name || input.name.indexOf('fields[') !== 0) return;
        countWords(input);

        var whole = input.form && input.form.querySelector('#draftWhole');
        if (whole) {
            whole.value = renderWhole(input.form);
            whole.dispatchEvent(new Event('input'));
        }
    });

    // Removing the only row would leave nothing to clone from, so it empties.
    document.addEventListener('click', function (e) {
        var remove = e.target.closest('[data-repeat-remove]');
        if (!remove) return;

        var row = remove.closest('[data-repeat-row]');
        var list = row.parentElement;

        if (list.querySelectorAll('[data-repeat-row]').length > 1) {
            row.remove();
            renumber(list);
            // Nothing typed, but the draft is shorter by a row.
            var left = list.querySelector('[name]');
            if (left) left.dispatchEvent(new Event('input', { bubbles: true }));
        } else {
            row.querySelectorAll('[name]').forEach(function (input) {
                input.value = '';
                input.dispatchEvent(new Event('input', { bubbles: true }));
            });
        }
    });
})();
</script>
