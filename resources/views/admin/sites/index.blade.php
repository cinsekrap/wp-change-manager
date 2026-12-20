@extends('layouts.admin')
@section('title', 'Sites')

@section('content')
<x-admin.page-header title="Sites" lede="The websites requests can be made against.">
    <a href="{{ route('admin.sites.create') }}" class="btn btn-primary">Add site</a>
</x-admin.page-header>

{{-- Scrolls sideways on a phone rather than cutting off the actions. --}}
<div class="card overflow-x-auto">
    <table class="table">
        <thead class="bg-gray-50">
            <tr>
                <th>Name</th>
                <th>Health</th>
                <th>Domain</th>
                <th class="whitespace-nowrap w-16">Pages</th>
                <th>Assignee</th>
                <th class="w-20">Status</th>
                <th class="text-right">Actions</th>
            </tr>
        </thead>
        <tbody>
            @forelse($sites as $site)
            <tr class="hover:bg-gray-50">
                {{-- The name wraps rather than being cut off, with what the site has under it:
                     two Yes/— columns of their own pushed the actions off the edge. --}}
                <td class="min-w-[160px] max-w-[240px]">
                    <div class="font-medium text-gray-900">{{ $site->name }}</div>
                    @if($site->has_content_designer || $site->has_blog)
                        <div class="mt-1 flex flex-wrap gap-1">
                            {{-- Decides whether "Something new" asks for a brief or for the page's copy. --}}
                            @if($site->has_content_designer)
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs bg-gray-100 text-gray-700 whitespace-nowrap">Content designer</span>
                            @endif
                            @if($site->has_blog)
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs bg-gray-100 text-gray-700 whitespace-nowrap">Blog</span>
                            @endif
                        </div>
                    @endif
                </td>
                <td class="whitespace-nowrap">
                    <a href="{{ route('admin.sites.health', $site) }}" class="inline-flex flex-wrap items-center gap-1.5 hover:opacity-80" title="Site health">
                        @include('admin.partials.health-badge', ['site' => $site])
                        @if($site->is_active && ($missing = count($site->missingPages())))
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-700 border border-gray-200 whitespace-nowrap">{{ $missing }} {{ Str::plural('page', $missing) }} not found</span>
                        @endif
                        @if($site->is_active && $site->sslExpiresSoon())
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-amber-50 text-amber-800 border border-amber-200 whitespace-nowrap">SSL {{ $site->ssl_expires_at->isPast() ? 'expired' : 'expires '.$site->ssl_expires_at->format('j M') }}</span>
                        @endif
                    </a>
                    @if($site->is_active && $site->health_checked_at)
                        <div class="text-xs text-gray-500 mt-0.5">checked {{ $site->health_checked_at->diffForHumans() }}</div>
                    @endif
                </td>
                <td class="text-gray-600 truncate max-w-[160px]">{{ $site->domain }}</td>
                <td class="text-gray-600 whitespace-nowrap">{{ $site->sitemap_pages_count }}</td>
                <td class="text-gray-600 whitespace-nowrap">{{ $site->defaultAssignee?->name ?? '—' }}</td>
                <td>
                    @include('admin.partials.active-badge', ['active' => $site->is_active])
                </td>
                <td class="text-right whitespace-nowrap">
                    <div class="flex flex-col items-end space-y-1">
                        <button type="button" onclick="refreshSitemap(this, {{ $site->id }})" class="refresh-btn inline-flex items-center text-xs text-green-600 hover:text-green-800 transition-colors">
                            <svg class="w-3.5 h-3.5 mr-1 refresh-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                            <span class="refresh-label">Refresh sitemap</span>
                        </button>
                        <a href="{{ route('admin.sites.edit', $site) }}" class="inline-flex items-center text-xs font-medium text-primary hover:underline underline-offset-2 transition-colors">
                            <svg class="w-3.5 h-3.5 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                            Edit
                        </a>
                        <form method="POST" action="{{ route('admin.sites.destroy', $site) }}" data-confirm="Delete this site?">
                            @csrf @method('DELETE')
                            <button type="submit" class="inline-flex items-center text-xs text-red-600 hover:text-red-800 transition-colors">
                                <svg class="w-3.5 h-3.5 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                Delete
                            </button>
                        </form>
                    </div>
                </td>
            </tr>
            @empty
            <tr><td colspan="7" class="p-0">
                <x-admin.empty-state message="No sites yet. Requests are made against a site, so add one to get started.">
                    <a href="{{ route('admin.sites.create') }}" class="btn btn-primary btn-sm">Add site</a>
                </x-admin.empty-state>
            </td></tr>
            @endforelse
        </tbody>
    </table>
</div>

<div class="mt-4">{{ $sites->links() }}</div>

<script>
async function refreshSitemap(btn, siteId) {
    const label = btn.querySelector('.refresh-label');
    const icon = btn.querySelector('.refresh-icon');
    const originalText = label.textContent;

    btn.disabled = true;
    btn.classList.add('opacity-50');
    icon.classList.add('animate-spin');
    label.textContent = 'Refreshing...';

    try {
        const res = await fetch(`/admin/sites/${siteId}/refresh`, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                'Accept': 'application/json',
            },
        });
        const data = await res.json();

        if (data.success) {
            label.textContent = data.message;
            btn.classList.remove('text-green-600', 'hover:text-green-800');
            btn.classList.add('text-emerald-600');
            setTimeout(() => location.reload(), 1500);
        } else {
            label.textContent = data.message || 'Refresh failed';
            btn.classList.remove('text-green-600');
            btn.classList.add('text-red-600');
        }
    } catch (e) {
        label.textContent = 'Error — try again';
        btn.classList.remove('text-green-600');
        btn.classList.add('text-red-600');
    } finally {
        icon.classList.remove('animate-spin');
        btn.disabled = false;
        btn.classList.remove('opacity-50');
    }
}
</script>
@endsection
