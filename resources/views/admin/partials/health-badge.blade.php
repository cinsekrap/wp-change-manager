{{-- A site's health at a glance. Inactive sites aren't checked, so whatever
     their last result was would be out of date. --}}
@if($site->is_active)
<span class="chip chip-dot {{ $site->healthBadgeClasses() }}">{{ $site->healthLabel() }}</span>
@else
<span class="chip chip-closed" title="Inactive sites aren't checked">Not checked</span>
@endif
