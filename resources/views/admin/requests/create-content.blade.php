{{-- Creates content, and edits the brief of any content request afterwards: the
     same questions either way, so a question skipped at creation is never final. --}}
@php
    $editing = isset($changeRequest);
    $brief = $editing ? ($changeRequest->content_brief ?? []) : [];
    // What a field shows: what was just sent back with an error, else what is
    // stored, else nothing.
    $value = fn (string $key, $stored = null) => old($key, $editing ? $stored : null);
@endphp
@extends('layouts.admin')
@section('title', $editing ? 'Edit brief' : 'New content')

@section('content')
@if($editing)
    <a href="{{ route('admin.requests.show', $changeRequest) }}#brief" class="text-sm text-gray-500 hover:text-gray-700">&larr; Back to {{ $changeRequest->reference }}</a>
    <x-admin.page-header title="Edit brief" :lede="$changeRequest->reference.' · '.$changeRequest->subjectDescription()" />
@else
    <x-admin.page-header title="New content"
        lede="For content the team wants, rather than something someone has asked for." />
@endif

<form method="POST" action="{{ $editing ? route('admin.requests.brief.update', $changeRequest) : route('admin.requests.content.store') }}" class="card max-w-3xl">
    @csrf
    @if($editing) @method('PATCH') @endif

    <x-admin.form-section title="What it is" :help="$editing ? 'Fill in whatever you know now. Changes are recorded in the history.' : 'Only the working title is needed. Fill in whatever else you know.'">
        <div class="space-y-5">
            <div>
                <label for="page_title" class="field-label">Working title @unless($editing)<span class="text-red-500">*</span>@endunless</label>
                <p class="field-help">
                    What the team calls it while it's being written. The public title is set {{ $editing ? 'on the Brief tab' : 'later' }}.
                </p>
                <input type="text" name="page_title" id="page_title" @unless($editing) required @endunless maxlength="255"
                    value="{{ $value('page_title', $changeRequest->page_title ?? null) }}"
                    placeholder="e.g. First appointment explainer for community podiatry"
                    class="field-input">
                @error('page_title') <p class="field-error">{{ $message }}</p> @enderror
            </div>

            <div>
                <span class="field-label">What job does it do?</span>
                <p class="field-help">Sets the page type it lands on, and the fields the copy is written in. Skip if you haven't decided.</p>
                @if($editing && filled($changeRequest->draft_content))
                    <p class="field-help">Changing it to a different page type keeps the copy written so far, for you to move into the new fields.</p>
                @endif
                <div class="space-y-2">
                    @foreach($contentTypes as $key => $type)
                        <label class="flex items-start gap-3 p-3 border border-gray-200 rounded-lg cursor-pointer hover:border-primary has-[:checked]:border-primary has-[:checked]:bg-gray-100">
                            <input type="radio" name="content_type" value="{{ $key }}" @checked($value('content_type', $changeRequest->content_type ?? null) === $key)
                                class="mt-0.5 h-4 w-4 text-primary border-gray-300 accent-primary">
                            <span>
                                <span class="block text-sm text-gray-700">{{ $type['label'] }}</span>
                                <span class="block text-xs text-gray-500 mt-0.5">{{ $type['help'] }}</span>
                            </span>
                            <span class="ml-auto text-xs text-gray-500 border border-gray-200 rounded-full px-3 py-1 whitespace-nowrap self-start">{{ $type['tag'] }}</span>
                        </label>
                    @endforeach
                </div>
                @error('content_type') <p class="field-error">{{ $message }}</p> @enderror
            </div>
        </div>
    </x-admin.form-section>

    <x-admin.form-section title="Where it lives" help="Content can go on more than one site. Leave blank if you haven't decided.">
        <div class="space-y-5">
            <div>
                <label for="site_id" class="field-label">Main home</label>
                <select name="site_id" id="site_id"
                    class="field-input">
                    <option value="">Not yet decided</option>
                    @foreach($sites as $site)
                        <option value="{{ $site->id }}" @selected((string) $value('site_id', $changeRequest->site_id ?? null) === (string) $site->id)>{{ $site->name }}</option>
                    @endforeach
                </select>
                @error('site_id') <p class="field-error">{{ $message }}</p> @enderror
            </div>

            <div>
                <span class="block text-sm font-medium text-gray-700 mb-2">Also appears on</span>
                @php
                    $also = (array) ($value('additional_site_ids', $editing ? $changeRequest->additionalSites->pluck('id')->all() : []) ?? []);
                    $home = (string) $value('site_id', $changeRequest->site_id ?? null);
                @endphp
                {{-- The main home is not also somewhere else it appears, so its chip
                     is hidden and left out of the post while it is the main home. --}}
                <div class="flex flex-wrap gap-2" data-also-appears>
                    @foreach($sites as $site)
                        @php $isHome = $home === (string) $site->id; @endphp
                        <label class="cursor-pointer" @if($isHome) hidden @endif>
                            <input type="checkbox" class="sr-only peer" name="additional_site_ids[]" value="{{ $site->id }}"
                                @checked(in_array($site->id, $also)) @disabled($isHome)>
                            <span class="inline-block text-sm px-4 py-2 rounded-full bg-gray-100 text-gray-700 peer-checked:bg-primary peer-checked:text-white peer-focus-visible:ring-2 peer-focus-visible:ring-primary">{{ $site->name }}</span>
                        </label>
                    @endforeach
                </div>
            </div>
        </div>
    </x-admin.form-section>

    <x-admin.form-section title="The brief" help="What the clinical approver reads alongside the copy.">
        <div class="space-y-5">
            <div>
                <label for="briefAchieve" class="field-label">What is it trying to achieve?</label>
                <textarea name="brief[achieve]" id="briefAchieve" rows="3"
                    placeholder="e.g. Stop people ringing to ask what happens at their first appointment."
                    class="field-input">{{ $value('brief.achieve', $brief['achieve'] ?? null) }}</textarea>
                @error('brief.achieve') <p class="field-error">{{ $message }}</p> @enderror
            </div>

            <div>
                <span class="block text-sm font-medium text-gray-700 mb-2">Who is it for?</span>
                {{-- Older briefs hold a single audience as a string. --}}
                @php $chosen = (array) ($value('brief.audience', $brief['audience'] ?? []) ?? []); @endphp
                <div class="flex flex-wrap gap-2">
                    @foreach($audiences as $key => $label)
                        <label class="cursor-pointer">
                            <input type="checkbox" class="sr-only peer" name="brief[audience][]" value="{{ $key }}"
                                @checked(in_array($key, $chosen))>
                            <span class="inline-block text-sm px-4 py-2 rounded-full bg-gray-100 text-gray-700 peer-checked:bg-primary peer-checked:text-white peer-focus-visible:ring-2 peer-focus-visible:ring-primary">{{ $label }}</span>
                        </label>
                    @endforeach
                </div>
            </div>

            <div>
                <label for="briefKnowOrDo" class="field-label">What should they know, or do?</label>
                <textarea name="brief[know_or_do]" id="briefKnowOrDo" rows="2"
                    class="field-input">{{ $value('brief.know_or_do', $brief['know_or_do'] ?? null) }}</textarea>
                @error('brief.know_or_do') <p class="field-error">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="briefMeasure" class="field-label">How will we know it worked?</label>
                <input type="text" name="brief[measure]" id="briefMeasure" value="{{ $value('brief.measure', $brief['measure'] ?? null) }}"
                    class="field-input">
                @error('brief.measure') <p class="field-error">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="briefExists" class="field-label">Does something like this already exist?</label>
                <select name="brief[already_exists]" id="briefExists"
                    class="field-input">
                    <option value="">Not checked yet</option>
                    @foreach(['no' => 'No', 'yes' => 'Yes, something similar', 'not_sure' => 'Not sure'] as $key => $label)
                        <option value="{{ $key }}" @selected($value('brief.already_exists', $brief['already_exists'] ?? null) === $key)>{{ $label }}</option>
                    @endforeach
                </select>
                <textarea name="brief[already_exists_detail]" rows="2" placeholder="What you found, and why this is still needed"
                    aria-label="What you found, and why this is still needed"
                    class="field-input mt-2">{{ $value('brief.already_exists_detail', $brief['already_exists_detail'] ?? null) }}</textarea>
                @error('brief.already_exists_detail') <p class="field-error">{{ $message }}</p> @enderror
            </div>

            {{-- A summary or wording pasted from old content: something to work from,
                 not the copy, so it is kept with the brief and not measured. --}}
            <div>
                <label for="briefExistingWording" class="field-label">Existing wording to work from</label>
                <p class="field-help">A summary, or wording copied from something this replaces. It stays with the brief; the copy itself is written {{ $editing ? 'on The work tab' : 'later' }}.</p>
                <textarea name="brief[existing_wording]" id="briefExistingWording" rows="8"
                    class="field-input">{{ $value('brief.existing_wording', $brief['existing_wording'] ?? null) }}</textarea>
                @error('brief.existing_wording') <p class="field-error">{{ $message }}</p> @enderror
            </div>
        </div>
    </x-admin.form-section>

    {{-- Owner and priority are changed from the request page's sidebar, so
         editing asks only for the date. --}}
    <x-admin.form-section :title="$editing ? 'When' : 'Who and when'" :help="$editing ? 'Any date it is needed by.' : 'Ownership, priority and any date it is needed by.'">
        <div class="grid gap-5 sm:grid-cols-2">
            @unless($editing)
                <div>
                    <label for="assigned_to" class="field-label">Owner</label>
                    <select name="assigned_to" id="assigned_to"
                        class="field-input">
                        <option value="">Unassigned</option>
                        @foreach($adminUsers as $user)
                            <option value="{{ $user->id }}" @selected((string) old('assigned_to', auth()->id()) === (string) $user->id)>{{ $user->name }}</option>
                        @endforeach
                    </select>
                    @error('assigned_to') <p class="field-error">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="priority" class="field-label">Priority</label>
                    <select name="priority" id="priority"
                        class="field-input">
                        @foreach(\App\Models\ChangeRequest::PRIORITIES as $priority)
                            <option value="{{ $priority }}" @selected(old('priority', 'normal') === $priority)>{{ ucfirst($priority) }}</option>
                        @endforeach
                    </select>
                </div>
            @endunless

            <div>
                <label for="deadline_date" class="field-label">Needed by</label>
                <input type="date" name="deadline_date" id="deadline_date"
                    value="{{ $value('deadline_date', isset($changeRequest) ? $changeRequest->deadline_date?->format('Y-m-d') : null) }}"
                    class="field-input">
                @error('deadline_date') <p class="field-error">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="deadline_reason" class="field-label">Why then?</label>
                <input type="text" name="deadline_reason" id="deadline_reason" value="{{ $value('deadline_reason', $changeRequest->deadline_reason ?? null) }}"
                    class="field-input">
                @error('deadline_reason') <p class="field-error">{{ $message }}</p> @enderror
            </div>
        </div>
    </x-admin.form-section>

    <x-admin.form-actions>
        <button type="submit" class="btn btn-primary">{{ $editing ? 'Save brief' : 'Create content' }}</button>
        <a href="{{ $editing ? route('admin.requests.show', $changeRequest).'#brief' : route('admin.requests.index') }}" class="btn btn-quiet">Cancel</a>
    </x-admin.form-actions>
</form>
<script>
// Keep the main home out of "Also appears on" as the main home changes.
(function () {
    var home = document.getElementById('site_id');
    if (!home) return;
    home.addEventListener('change', function () {
        document.querySelectorAll('[data-also-appears] input[name="additional_site_ids[]"]').forEach(function (cb) {
            var isHome = cb.value === home.value;
            cb.disabled = isHome;
            cb.closest('label').hidden = isHome;
        });
    });
})();
</script>
@endsection
