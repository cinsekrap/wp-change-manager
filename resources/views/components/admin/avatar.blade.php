@props(['name' => null, 'size' => null])
{{-- A person as a face: their initials, in a colour picked from their name so
     they keep it everywhere. No name (nobody assigned) shows a quiet blank. --}}
@php
    $name = trim((string) $name);
    $words = preg_split('/\s+/', preg_replace('/^(Dr|Mr|Mrs|Ms|Miss|Prof)\.?\s+/i', '', $name)) ?: [];
    $initials = $name === '' ? '' : mb_strtoupper(mb_substr($words[0], 0, 1).(count($words) > 1 ? mb_substr(end($words), 0, 1) : ''));
    $tone = $name === '' ? 'avatar-none' : ['avatar-1', 'avatar-2', 'avatar-3', 'avatar-4', 'avatar-5', 'avatar-6'][crc32(mb_strtolower($name)) % 6];
    $sizeClass = ['sm' => 'avatar-sm', 'lg' => 'avatar-lg'][$size] ?? '';
@endphp
<span {{ $attributes->merge(['class' => "avatar {$sizeClass} {$tone}"]) }} @if($name !== '') title="{{ $name }}" @endif aria-hidden="true">{{ $initials }}</span>
