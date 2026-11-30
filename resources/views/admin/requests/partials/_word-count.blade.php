{{-- Words so far against the field's limit, kept up to date as you type by the
     script in _draft-fields. Expects $field, $id and $value. --}}
@if(! empty($field['word_limit']))
    @php
        $limit = (int) $field['word_limit'];
        $count = is_string($value) ? count(preg_split('/\s+/', trim($value), -1, PREG_SPLIT_NO_EMPTY)) : 0;
    @endphp
    <p class="mt-1 text-xs text-right {{ $count > $limit ? 'text-amber-700 font-medium' : 'text-gray-500' }}"
        data-word-count-for="{{ $id }}" data-limit="{{ $limit }}">
        <span data-word-count>{{ $count }}</span> / ~{{ $limit }} words
    </p>
@endif
