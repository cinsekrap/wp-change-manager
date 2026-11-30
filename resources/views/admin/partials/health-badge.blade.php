{{-- A site's health at a glance. Inactive sites aren't checked, so whatever
     their last result was would be out of date. --}}
@if($site->is_active)
<span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium whitespace-nowrap {{ $site->healthBadgeClasses() }}">{{ $site->healthLabel() }}</span>
@else
<span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium whitespace-nowrap bg-gray-100 text-gray-700" title="Inactive sites aren't checked">Not checked</span>
@endif
