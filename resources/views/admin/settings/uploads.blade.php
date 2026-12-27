@extends('layouts.admin')
@section('title', 'File uploads')

@section('content')
<h1 class="page-title mb-2">File uploads</h1>
<p class="text-sm text-ink-3 mb-6 max-w-2xl">Choose which types of file people can upload in each part of the request form, and how big each file can be. A change applies straight away, to every website.</p>

<form method="POST" action="{{ route('admin.settings.uploads.update') }}" class="space-y-4 max-w-3xl">
    @csrf
    @method('PUT')

    @foreach($contexts as $key => $context)
        @php
            $rule = old("rules.{$key}") !== null
                ? ['categories' => old("rules.{$key}.categories", []), 'max_mb' => old("rules.{$key}.max_mb")]
                : $rules[$key];
            $alwaysOn = in_array($key, \App\Support\UploadRules::ALWAYS_ON, true);
        @endphp
        <fieldset class="card card-body" id="uploads-{{ $key }}">
            <legend class="sr-only">{{ $context['label'] }}</legend>
            <div class="flex items-start justify-between gap-4 mb-3">
                <div>
                    <h2 class="card-title">{{ $context['label'] }}</h2>
                    <p class="text-sm text-ink-3 mt-1">{{ $context['help'] }}</p>
                </div>
                @if(empty($rule['categories']))
                    <span class="flex-shrink-0 inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-sunk text-ink-3">Uploads off</span>
                @endif
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-2">
                @foreach($categories as $catKey => $category)
                    <label class="flex items-start gap-2 cursor-pointer">
                        <input type="checkbox" name="rules[{{ $key }}][categories][]" value="{{ $catKey }}"
                            @checked(in_array($catKey, $rule['categories'] ?? [], true))
                            class="mt-0.5 h-4 w-4 rounded accent-primary">
                        <span class="text-sm text-ink">{{ $category['label'] }} <span class="text-ink-3">({{ $category['help'] }})</span></span>
                    </label>
                @endforeach
            </div>
            @error("rules.{$key}.categories") <p class="field-error mt-2">{{ $message }}</p> @enderror

            <div class="mt-4 flex items-center gap-2">
                <label for="max-{{ $key }}" class="text-sm text-ink-2">Largest file</label>
                <input type="number" id="max-{{ $key }}" name="rules[{{ $key }}][max_mb]" min="1" max="{{ $maxMb }}" required
                    value="{{ $rule['max_mb'] }}" class="field-input w-24">
                <span class="text-sm text-ink-3">MB (up to {{ $maxMb }})</span>
            </div>
            @error("rules.{$key}.max_mb") <p class="field-error mt-2">{{ $message }}</p> @enderror
            @if($alwaysOn)
                <p class="text-xs text-ink-3 mt-2">At least one type must stay on here.</p>
            @endif
        </fieldset>
    @endforeach

    <div class="flex justify-end">
        <button type="submit" class="btn btn-primary">Save file upload settings</button>
    </div>
</form>
@endsection
