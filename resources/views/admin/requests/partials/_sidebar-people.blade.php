{{-- Who is involved, as people: who asked, and who has it. Priority sits with
     the owner, because both are about who does what next. --}}
@php $cr = $changeRequest; @endphp
<div class="card card-body space-y-4">
    <p class="group-label">People</p>

    <div class="flex items-center gap-3" data-requester>
        @if($cr->requester_email)
            <x-admin.avatar :name="$cr->requester_name ?: $cr->requester_email" size="lg" />
            <div class="min-w-0 flex-1">
                <p class="truncate font-[650]">{{ $cr->requester_name ?: $cr->requester_email }}</p>
                <p class="text-xs text-ink-3">
                    {{ $cr->isAccessRequest() ? 'Requested by' : 'Asked for this' }}{{ $cr->requester_role ? ' · '.$cr->requester_role : '' }}{{ $cr->requester_phone ? ' · '.$cr->requester_phone : '' }}
                </p>
                <a href="mailto:{{ $cr->requester_email }}" class="block truncate text-xs text-primary hover:underline">{{ $cr->requester_email }}</a>
            </div>
        @elseif($cr->isFromDriftCheck())
            {{-- Opened by the weekly check, not a person: say so plainly, so nobody looks for someone to reply to. --}}
            <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-wait-soft text-wait" aria-hidden="true">
                <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
            </span>
            <div class="min-w-0 flex-1">
                <p class="font-[650]">Drift check</p>
                <p class="text-xs text-ink-3">Opened automatically &middot; nobody to reply to</p>
            </div>
        @else
            {{-- Content the team started itself: nobody asked for it, so there is nobody to write back to. --}}
            <x-admin.avatar size="lg" />
            <p class="text-sm text-ink-3">No requester &mdash; {{ $cr->requester_name ? 'opened by the '.Str::after($cr->requester_name, 'ACME Change ') : 'started by the content team' }}</p>
        @endif
    </div>

    @if($cr->isAccessRequest())
    <div class="flex items-center gap-3">
        <x-admin.avatar :name="$cr->access_recipient_name" size="lg" />
        <div class="min-w-0 flex-1">
            <p class="truncate font-[650]">{{ $cr->access_recipient_name ?: '—' }}</p>
            <p class="text-xs text-ink-3">Access for</p>
            @if($cr->access_recipient_email)
                <a href="mailto:{{ $cr->access_recipient_email }}" class="block truncate text-xs text-primary hover:underline">{{ $cr->access_recipient_email }}</a>
            @endif
        </div>
    </div>
    @endif

    <form method="POST" action="{{ route('admin.requests.assign', $cr) }}" class="flex items-center gap-3">
        @csrf @method('PATCH')
        <x-admin.avatar :name="$cr->assignee?->name" size="lg" />
        <div class="min-w-0 flex-1">
            <label for="assignedTo" class="text-xs text-ink-3">Owner</label>
            <select name="assigned_to" id="assignedTo" onchange="this.form.submit()" class="field-input mt-0.5 py-1.5">
                <option value="">Unassigned</option>
                @foreach($adminUsers as $admin)
                    <option value="{{ $admin->id }}" {{ $cr->assigned_to == $admin->id ? 'selected' : '' }}>{{ $admin->name }}</option>
                @endforeach
            </select>
        </div>
    </form>

    <form method="POST" action="{{ route('admin.requests.priority', $cr) }}" class="border-t border-line-soft pt-4">
        @csrf @method('PATCH')
        <label for="prioritySelect" class="text-xs text-ink-3">Priority</label>
        <select name="priority" id="prioritySelect" onchange="this.form.submit()" class="field-input mt-0.5 py-1.5">
            @foreach(\App\Models\ChangeRequest::PRIORITIES as $p)
                <option value="{{ $p }}" {{ ($cr->priority ?? 'normal') === $p ? 'selected' : '' }}>{{ ucfirst($p) }}</option>
            @endforeach
        </select>
    </form>
</div>
