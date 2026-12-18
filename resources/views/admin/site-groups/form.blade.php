@extends('layouts.admin')
@section('title', $group->exists ? 'Edit site group' : 'Add site group')

@section('content')
<div class="max-w-2xl">
    <x-admin.page-header
        :title="$group->exists ? 'Edit site group' : 'Add site group'"
        lede="Websites that carry the same Needs, with some sections each website keeps its own." />

    <form method="POST" action="{{ $group->exists ? route('admin.site-groups.update', $group) : route('admin.site-groups.store') }}" class="card">
        @csrf
        @if($group->exists) @method('PUT') @endif

        <x-admin.form-section title="Group" help="What the group is called, and its websites. A website can be in one group.">
            <div>
                <label for="name" class="field-label">Name</label>
                <input type="text" name="name" id="name" value="{{ old('name', $group->name) }}" required placeholder="Child and family" class="field-input">
                @error('name') <p class="field-error">{{ $message }}</p> @enderror
            </div>

            <fieldset class="mt-4">
                <legend class="field-label">Websites</legend>
                @php $ticked = collect(old('site_ids', $group->exists ? $group->sites->pluck('id')->all() : []))->map(fn ($id) => (int) $id)->all(); @endphp
                <div class="space-y-1.5">
                    @foreach($sites as $site)
                    <label class="flex items-center gap-2 text-sm text-gray-700">
                        <input type="checkbox" name="site_ids[]" value="{{ $site->id }}" @checked(in_array($site->id, $ticked, true)) class="h-4 w-4 text-primary border-gray-300 rounded">
                        {{ $site->name }}
                        @if($site->site_group_id && $site->site_group_id !== $group->id)
                            <span class="text-xs text-gray-500">(in {{ $site->group?->name }}: ticking moves it here)</span>
                        @endif
                    </label>
                    @endforeach
                </div>
                @error('site_ids') <p class="field-error">{{ $message }}</p> @enderror
            </fieldset>
        </x-admin.form-section>

        <x-admin.form-section title="Local sections" help="Sections of a need each website keeps its own version of. Every other section is shared: a change to it is made on every website in the group that has the need.">
            @php $local = old('local_sections', $group->exists ? $group->localSections() : \App\Models\SiteGroup::DEFAULT_LOCAL_SECTIONS); @endphp
            <div class="grid sm:grid-cols-2 gap-x-4 gap-y-1.5">
                @foreach($sections as $section)
                <label class="flex items-center gap-2 text-sm text-gray-700">
                    <input type="checkbox" name="local_sections[]" value="{{ $section['name'] }}" @checked(in_array($section['name'], $local, true)) class="h-4 w-4 text-primary border-gray-300 rounded">
                    {{ $section['name'] }}
                </label>
                @endforeach
            </div>
            @error('local_sections.*') <p class="field-error">{{ $message }}</p> @enderror
        </x-admin.form-section>

        <x-admin.form-section title="Approvals" help="Who signs off changes to shared sections, in place of each website's own approvers. Changes to local sections still go to the website's approvers.">
            <p class="field-help">Approvers sharing the same group name form a group: only one member of a group needs to approve.</p>
            @php $approvers = old('default_approvers', $group->default_approvers ?? []); @endphp
            <div id="approversList" class="space-y-2">
                @foreach($approvers as $index => $approver)
                <div class="flex items-center space-x-2 approver-row">
                    <input type="text" name="default_approvers[{{ $index }}][name]" value="{{ $approver['name'] ?? '' }}" required placeholder="Name" class="field-input flex-1">
                    <input type="email" name="default_approvers[{{ $index }}][email]" value="{{ $approver['email'] ?? '' }}" placeholder="Email (optional)" class="field-input flex-1">
                    <input type="text" name="default_approvers[{{ $index }}][group]" value="{{ $approver['group'] ?? '' }}" placeholder="Group (optional)" class="field-input w-40">
                    <button type="button" onclick="this.parentElement.remove()" class="text-red-500 hover:text-red-700 text-sm px-2" aria-label="Remove approver">&times;</button>
                </div>
                @endforeach
            </div>
            <button type="button" onclick="addApprover()" class="btn btn-secondary mt-2">+ Add approver</button>
            <p class="mt-2 text-xs text-gray-500">With none, changes to shared sections go to the approvers of the website the request was made on.</p>
        </x-admin.form-section>

        <x-admin.form-section title="Default assignee" help="Who requests changing shared sections go to. With none, the website's own assignee.">
            <select name="default_assignee_id" id="default_assignee_id" class="field-input" aria-label="Default assignee">
                <option value="">None</option>
                @foreach($adminUsers as $adminUser)
                    <option value="{{ $adminUser->id }}" @selected(old('default_assignee_id', $group->default_assignee_id) == $adminUser->id)>{{ $adminUser->name }}</option>
                @endforeach
            </select>
        </x-admin.form-section>

        <x-admin.form-actions>
            <button type="submit" class="btn btn-primary">{{ $group->exists ? 'Save changes' : 'Add site group' }}</button>
            <a href="{{ $group->exists ? route('admin.site-groups.show', $group) : route('admin.site-groups.index') }}" class="btn btn-quiet">Cancel</a>
        </x-admin.form-actions>
    </form>

    @if($group->exists)
    <form method="POST" action="{{ route('admin.site-groups.destroy', $group) }}" data-confirm="Delete this site group? Its websites keep their pages and their own approvers." class="mt-4">
        @csrf @method('DELETE')
        <button type="submit" class="text-sm text-red-600 hover:text-red-800">Delete site group</button>
    </form>
    @endif
</div>
<script>
function addApprover() {
    const list = document.getElementById('approversList');
    const idx = Date.now();
    const div = document.createElement('div');
    div.className = 'flex items-center space-x-2 approver-row';
    div.innerHTML = `<input type="text" name="default_approvers[${idx}][name]" required placeholder="Name" class="field-input flex-1">` +
        `<input type="email" name="default_approvers[${idx}][email]" placeholder="Email (optional)" class="field-input flex-1">` +
        `<input type="text" name="default_approvers[${idx}][group]" placeholder="Group (optional)" class="field-input w-40">` +
        `<button type="button" onclick="this.parentElement.remove()" class="text-red-500 hover:text-red-700 text-sm px-2" aria-label="Remove approver">&times;</button>`;
    list.appendChild(div);
    div.querySelector('input').focus();
}
</script>
@endsection
