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
    <div class="mb-6 p-4 bg-amber-50 border border-amber-200 rounded-lg">
        <p class="text-sm text-amber-800">This copy was written as one block of text, so it is all in <strong class="font-semibold">{{ $unplacedField }}</strong> for now. Move each part into the field it belongs in, then save.</p>
    </div>
@elseif($changeRequest->hasUnplacedDraft())
    {{-- No field here takes prose, so the copy is shown as written. --}}
    <div class="mb-6 p-4 bg-amber-50 border border-amber-200 rounded-lg">
        <p class="text-sm text-amber-800 mb-2">This copy was written as one block of text. Copy each part into the field it belongs in — saving the fields replaces it.</p>
        <div class="p-3 bg-white border border-amber-200 rounded-lg text-sm text-gray-700 whitespace-pre-wrap">{{ $changeRequest->draft_content }}</div>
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
                        <div class="flex justify-end mt-3">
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
<div class="pt-4 border-t border-gray-100" data-whole-draft>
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
        list.querySelectorAll('[data-repeat-row]').forEach(function (row, i) {
            row.querySelectorAll('[name]').forEach(function (input) {
                input.name = input.name.replace(/\[\d+\]/, '[' + i + ']');
            });
        });
    }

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
        counter.classList.toggle('text-amber-700', over);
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
