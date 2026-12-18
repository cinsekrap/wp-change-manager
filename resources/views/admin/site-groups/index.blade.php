@extends('layouts.admin')
@section('title', 'Site groups')

@section('content')
<x-admin.page-header title="Site groups" lede="Websites that share their Needs. A need on more than one website in a group says the same thing on each, apart from its local sections, so one change covers them all.">
    <a href="{{ route('admin.site-groups.create') }}" class="btn btn-primary">Add site group</a>
</x-admin.page-header>

<div class="card overflow-x-auto">
    <table class="table">
        <thead class="bg-gray-50">
            <tr>
                <th>Name</th>
                <th>Websites</th>
                <th class="whitespace-nowrap">Shared needs</th>
                <th class="text-right w-32">Actions</th>
            </tr>
        </thead>
        <tbody>
            @forelse($groups as $group)
            <tr class="hover:bg-gray-50">
                <td class="font-medium text-gray-900"><a href="{{ route('admin.site-groups.show', $group) }}" class="hover:underline underline-offset-2">{{ $group->name }}</a></td>
                <td class="text-gray-600">{{ $group->sites->pluck('name')->join(', ') ?: '—' }}</td>
                <td class="text-gray-600 whitespace-nowrap">{{ $group->shared_pages_count }}</td>
                <td class="text-right whitespace-nowrap">
                    <a href="{{ route('admin.site-groups.edit', $group) }}" class="text-xs font-medium text-primary hover:underline underline-offset-2">Edit</a>
                </td>
            </tr>
            @empty
            <tr><td colspan="4" class="p-0">
                <x-admin.empty-state message="No site groups yet. Group websites that carry the same Needs, so a change to one is made on all of them.">
                    <a href="{{ route('admin.site-groups.create') }}" class="btn btn-primary btn-sm">Add site group</a>
                </x-admin.empty-state>
            </td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
