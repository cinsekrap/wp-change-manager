@php
// Only the priorities that change what you do get a colour.
$priorityChips = [
    'low' => 'chip-plain',
    'normal' => 'chip-plain',
    'high' => 'chip-you',
    'urgent' => 'chip-urgent',
];
$chip = $priorityChips[$priority ?? 'normal'] ?? 'chip-plain';
@endphp
<span class="chip {{ $chip }}">{{ ucfirst($priority ?? 'normal') }}</span>
