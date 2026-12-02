{{-- Single source for status pills. Labels and colours live on the model so the
     views that show a status cannot drift apart. Pass requestType so a content
     request reads in its own words. --}}
<span class="chip chip-dot {{ \App\Models\ChangeRequest::statusColor($status) }}">{{ \App\Models\ChangeRequest::statusLabel($status, $requestType ?? null) }}</span>
