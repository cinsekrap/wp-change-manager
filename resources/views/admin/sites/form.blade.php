@extends('layouts.admin')
@section('title', $site->exists ? 'Edit site' : 'Add site')

@section('content')
<div class="max-w-2xl">
    <x-admin.page-header
        :title="$site->exists ? 'Edit site' : 'Add site'"
        lede="A website requests can be made against." />

    <form method="POST" action="{{ $site->exists ? route('admin.sites.update', $site) : route('admin.sites.store') }}" class="card">
        @csrf
        @if($site->exists) @method('PUT') @endif

        {{-- Site Details --}}
        <x-admin.form-section title="Site details" help="The name people choose from, and where its pages live.">

            <div>
                <label for="name" class="field-label">Name</label>
                <input type="text" name="name" id="name" value="{{ old('name', $site->name) }}" required
                    class="field-input">
                @error('name') <p class="field-error">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="domain" class="field-label">Domain</label>
                <input type="text" name="domain" id="domain" value="{{ old('domain', $site->domain) }}" required placeholder="example.nhs.uk"
                    class="field-input">
                @error('domain') <p class="field-error">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="sitemap_url" class="field-label">
                    Sitemap URL <span class="font-normal text-gray-400">(optional — auto-detected from domain)</span>
                </label>
                <input type="url" name="sitemap_url" id="sitemap_url" value="{{ old('sitemap_url', $site->sitemap_url) }}" placeholder="Leave blank to auto-detect"
                    class="field-input">
                <p class="mt-1 text-xs text-gray-500">If left blank, we'll check for <code>/sitemap_index.xml</code> and <code>/sitemap.xml</code> automatically.</p>
                @error('sitemap_url') <p class="field-error">{{ $message }}</p> @enderror
            </div>
        </x-admin.form-section>

        {{-- Approvals --}}
        <x-admin.form-section title="Approvals" help="Who signs off wording changes on this site.">

            <div>
                <label class="field-label">Default Approvers</label>
                <p class="field-help">Automatically added to every new request for this site. Approvers sharing the same group name form a group — only one member of a group needs to approve.</p>
                @php
                    $approvers = old('default_approvers', $site->default_approvers ?? []);
                @endphp
                <div id="approversList" class="space-y-2">
                    @foreach($approvers as $index => $approver)
                    <div class="flex items-center space-x-2 approver-row">
                        <input type="text" name="default_approvers[{{ $index }}][name]" value="{{ $approver['name'] ?? '' }}" required placeholder="Name"
                            class="field-input flex-1">
                        <input type="email" name="default_approvers[{{ $index }}][email]" value="{{ $approver['email'] ?? '' }}" placeholder="Email (optional)"
                            class="field-input flex-1">
                        <input type="text" name="default_approvers[{{ $index }}][group]" value="{{ $approver['group'] ?? '' }}" placeholder="Group (optional)"
                            class="field-input w-40">
                        <button type="button" onclick="this.parentElement.remove()" class="text-red-500 hover:text-red-700 text-sm px-2">&times;</button>
                    </div>
                    @endforeach
                </div>
                <button type="button" onclick="addApprover()" class="btn btn-secondary mt-2">+ Add approver</button>
            </div>

            <div class="pt-3 border-t border-gray-100">
                <div class="flex items-center">
                    <input type="hidden" name="requires_approval" value="0">
                    <input type="checkbox" name="requires_approval" id="requires_approval" value="1" {{ old('requires_approval', $site->requires_approval ?? false) ? 'checked' : '' }}
                        class="h-4 w-4 text-primary border-gray-300 rounded">
                    <label for="requires_approval" class="ml-2 text-sm text-gray-700">Require manual approval for all requests</label>
                </div>
                <p class="text-xs text-gray-500 mt-1 ml-6">When enabled, all requests will need admin review before being sent for approval, even if pre-submission checks pass.</p>
            </div>

            {{-- Without a content designer, "Something new" asks for the page's copy
                 rather than a brief, and it goes to this site's approvers. --}}
            <div class="pt-3 border-t border-gray-100">
                <div class="flex items-center">
                    <input type="hidden" name="has_content_designer" value="0">
                    <input type="checkbox" name="has_content_designer" id="has_content_designer" value="1" {{ old('has_content_designer', $site->has_content_designer ?? false) ? 'checked' : '' }}
                        class="h-4 w-4 text-primary border-gray-300 rounded">
                    <label for="has_content_designer" class="ml-2 text-sm text-gray-700">Has a content designer</label>
                </div>
                <p class="text-xs text-gray-500 mt-1 ml-6">When ticked, new content for this site starts as a brief for the content designer. When not, people asking for a new page write its copy themselves, and it's sent as a change request with the usual turnaround and approvers.</p>
            </div>

            {{-- Offers "Submit a blog post" in the wizard. A sitemap can't tell us:
                 WordPress posts often sit at the top level, like pages. --}}
            <div class="pt-3 border-t border-gray-100">
                <div class="flex items-center">
                    <input type="hidden" name="has_blog" value="0">
                    <input type="checkbox" name="has_blog" id="has_blog" value="1" {{ old('has_blog', $site->has_blog ?? false) ? 'checked' : '' }}
                        class="h-4 w-4 text-primary border-gray-300 rounded">
                    <label for="has_blog" class="ml-2 text-sm text-gray-700">Has a blog</label>
                </div>
                <p class="text-xs text-gray-500 mt-1 ml-6">When ticked, people can submit a finished blog post for this site. With a content designer, it goes straight into the content design queue with no approval. Without one, it's sent as a new page with the usual approvers, using the content type set for blog posts under Configuration › Content types.</p>
            </div>
        </x-admin.form-section>

        {{-- Default Assignee --}}
        <x-admin.form-section title="Default assignee" help="Who new requests for this site go to.">

            <div>
                <p class="field-help">New requests for this site will be automatically assigned to this user.</p>
                <select name="default_assignee_id" id="default_assignee_id"
                    class="field-input">
                    <option value="">None</option>
                    @foreach($adminUsers as $adminUser)
                        <option value="{{ $adminUser->id }}" {{ old('default_assignee_id', $site->default_assignee_id) == $adminUser->id ? 'selected' : '' }}>
                            {{ $adminUser->name }}
                        </option>
                    @endforeach
                </select>
                @error('default_assignee_id') <p class="field-error">{{ $message }}</p> @enderror
            </div>
        </x-admin.form-section>

        {{-- Site Status --}}
        <x-admin.form-section title="Availability" help="Whether this site can be chosen when making a request.">

            <div class="flex items-center">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" name="is_active" id="is_active" value="1" {{ old('is_active', $site->is_active ?? true) ? 'checked' : '' }}
                    class="h-4 w-4 text-primary border-gray-300 rounded">
                <label for="is_active" class="ml-2 text-sm text-gray-700">Active</label>
            </div>
            <p class="text-xs text-gray-500 -mt-3 ml-6">Inactive sites won't appear in the public wizard.</p>
        </x-admin.form-section>

        <x-admin.form-actions>
            <button type="submit" class="btn btn-primary">{{ $site->exists ? 'Save changes' : 'Add site' }}</button>
            <a href="{{ route('admin.sites.index') }}" class="btn btn-quiet">Cancel</a>
        </x-admin.form-actions>
    </form>

    {{-- The plugin fetches this website's approved changes from here and
         says how each went. Nothing here connects to WordPress. --}}
    @if($site->exists && auth()->user()->isSuperAdmin())
    <div id="connector" class="card mt-6">
        <x-admin.form-section title="WordPress connector" help="Lets an editor make this website's approved changes from inside WordPress, under Tools › ACME Change, and ticks each one off here.">
            @if(session('connection_code'))
                <div class="rounded-lg border border-primary/30 bg-primary/5 p-4 mb-4">
                    <p class="text-sm font-medium text-gray-900">Connection code for {{ $site->name }}</p>
                    <p class="mt-1 text-xs text-gray-600">Paste this into Settings › ACME Change in this website's WordPress. It's shown once: make a new one if it's lost.</p>
                    <textarea readonly rows="4" class="field-input mt-2 font-mono text-xs" onclick="this.select()" aria-label="Connection code">{{ session('connection_code') }}</textarea>
                </div>
            @endif

            <p class="text-sm text-gray-700">
                @if($site->plugin_key_hash)
                    Connected.
                    @if($site->plugin_seen_at) Last heard from {{ $site->plugin_seen_at->diffForHumans() }}. @else Not heard from yet. @endif
                @else
                    Not connected.
                @endif
            </p>
            <div class="mt-3 flex flex-wrap items-center gap-2">
                <a href="{{ route('admin.sites.wordpress-setup', $site) }}" class="btn btn-primary">{{ \App\Support\ConnectorSetup::allDone($site) ? 'Check the WordPress setup' : 'Set up WordPress step by step' }}</a>
                <a href="{{ route('admin.connector.plugin') }}" class="btn btn-secondary">Download the plugin</a>
                <form method="POST" action="{{ route('admin.sites.connector-key', $site) }}" @if($site->plugin_key_hash) data-confirm="Make a new connection code? The old one stops working, so paste the new one into WordPress straight away." @endif>
                    @csrf
                    <button type="submit" class="btn btn-secondary">{{ $site->plugin_key_hash ? 'Make a new connection code' : 'Make a connection code' }}</button>
                </form>
                @if($site->plugin_key_hash)
                <form method="POST" action="{{ route('admin.sites.connector-disconnect', $site) }}" data-confirm="Disconnect WordPress? The plugin stops fetching changes until a new code is pasted in.">
                    @csrf @method('DELETE')
                    <button type="submit" class="text-sm text-red-600 hover:text-red-800">Disconnect</button>
                </form>
                @endif
            </div>
        </x-admin.form-section>
    </div>
    @endif
</div>
<script>
function addApprover() {
    const list = document.getElementById('approversList');
    const idx = list.children.length;
    const div = document.createElement('div');
    div.className = 'flex items-center space-x-2 approver-row';
    div.innerHTML = `<input type="text" name="default_approvers[${idx}][name]" required placeholder="Name" class="field-input flex-1">` +
        `<input type="email" name="default_approvers[${idx}][email]" placeholder="Email (optional)" class="field-input flex-1">` +
        `<input type="text" name="default_approvers[${idx}][group]" placeholder="Group (optional)" class="field-input w-40">` +
        `<button type="button" onclick="this.parentElement.remove()" class="text-red-500 hover:text-red-700 text-sm px-2">&times;</button>`;
    list.appendChild(div);
    div.querySelector('input').focus();
}
</script>
@endsection
