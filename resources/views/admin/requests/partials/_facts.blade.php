{{-- Where the request stands, at a glance, from what it already holds. Not
     instructions: the team know their jobs. Each fact is said here once. --}}
@php
    $cr = $changeRequest;
    $facts = [];
    $date = fn ($d) => $d->isCurrentYear() ? $d->format('D j M') : $d->format('j M Y');

    if ($cr->isContentRequest()) {
        $approvers = $cr->approvers;
        $names = fn ($list) => $list->map(fn ($a) => $a->displayName())->join(', ', ' and ');
        $out = $approvers->filter(fn ($a) => $a->isOutForDecision());
        $unasked = $approvers->filter(fn ($a) => $a->awaitingEmail());
        $askedForChanges = $approvers->where('status', 'rejected');

        if (in_array($cr->status, ['in_progress', 'awaiting_approval', 'approved', 'scheduled', 'done', 'on_hold', 'awaiting_user'], true) || $approvers->isNotEmpty()) {
            $signOff = match (true) {
                (bool) $cr->approval_overridden => ['Approved without a clinician',
                    'by '.($cr->approvalOverriddenByUser->name ?? 'a super admin').($cr->approval_overridden_at ? ', '.$cr->approval_overridden_at->format('j M') : '')],
                $cr->isCopySignedOff() => ['Signed off', 'by '.($cr->clinicalDecider()?->displayName() ?? 'a clinician')],
                $askedForChanges->isNotEmpty() => ['Changes asked for', 'by '.$names($askedForChanges)],
                $out->isNotEmpty() => [
                    $out->count() === 1 ? 'With '.$out->first()->displayName() : 'With '.$out->count().' clinicians',
                    'sent '.$out->min('requested_at')->format('j M, H:i'),
                ],
                $unasked->isNotEmpty() => ['Not sent yet', $names($unasked).' chosen'],
                $cr->skipsClinicalSignOff() => ['Not needed', 'a blog post'],
                default => ['No clinician yet', null],
            };
            $facts[] = ['label' => 'Clinical sign-off', 'value' => $signOff[0], 'sub' => $signOff[1]];
        }

        if ($cr->deadline_date) {
            $facts[] = ['label' => 'Needed by', 'value' => $date($cr->deadline_date), 'sub' => $cr->deadline_reason ? \Illuminate\Support\Str::limit($cr->deadline_reason, 60) : $cr->deadline_date->diffForHumans(),
                'tone' => $cr->deadline_date->isPast() && $cr->isActive() ? 'text-urgent' : null];
        }

        if (filled($cr->draft_content)) {
            $words = str_word_count(strip_tags($cr->draft_content));
            $grade = \App\Support\ReadingAge::grade($cr->draft_content);
            $facts[] = ['label' => 'The copy', 'value' => $words.' '.str('word')->plural($words), 'sub' => $grade ? 'Reading age '.$grade : null];
        }

        if ($cr->isActive()) {
            $days = $cr->daysInCurrentStage();
            $facts[] = ['label' => 'In this stage', 'value' => $days === 0 ? 'Since today' : $days.' '.str('day')->plural($days),
                'sub' => $cr->status === 'scheduled' && $cr->scheduled_date ? 'Scheduled for '.$cr->scheduled_date->format('D j M') : null,
                'attr' => 'data-stage-line', 'text' => $days === 0 ? 'In this stage since today' : 'In this stage for '.$days.' '.str('day')->plural($days)];
        }
    } else {
        if ($sla = $cr->slaSummary()) {
            $facts[] = ['label' => 'Turnaround', 'sla' => $sla];
        }

        if ($cr->isIssue()) {
            $facts[] = ['label' => 'Reported', 'value' => $date($cr->created_at), 'sub' => $cr->created_at->diffForHumans()];
        }

        if ($cr->deadline_date) {
            $facts[] = ['label' => 'Deadline', 'value' => $date($cr->deadline_date), 'sub' => $cr->deadline_reason ? \Illuminate\Support\Str::limit($cr->deadline_reason, 60) : $cr->deadline_date->diffForHumans(),
                'tone' => $cr->deadline_date->isPast() && $cr->isActive() ? 'text-urgent' : null];
        }

        if ($cr->status === 'scheduled' && $cr->scheduled_date) {
            $facts[] = ['label' => 'Scheduled for', 'value' => $date($cr->scheduled_date), 'sub' => $cr->scheduled_date->diffForHumans()];
        }

        if ($cr->request_type === 'change' && ($total = $cr->items->count()) > 0) {
            $done = $cr->items->where('status', 'done')->count();
            $facts[] = ['label' => 'Progress', 'progress' => [$done, $total]];
        }
    }

    $slaTone = ['on_track' => 'text-done', 'at_risk' => 'text-you', 'overdue' => 'text-urgent', 'paused' => 'text-ink-2'];
    $pageHref = $cr->request_type === 'change' && ! $cr->is_new_page ? \App\Support\SafeUrl::for($cr->page_url) : null;
@endphp
@if($facts || $pageHref)
<div class="facts mb-5" data-facts>
    @foreach($facts as $fact)
        @if(isset($fact['sla']))
            <div class="fact" data-sla-line>
                <span class="fact-label">{{ $fact['label'] }}</span>
                <span class="fact-value {{ $slaTone[$fact['sla']['state']] }}"><span data-sla-chip @if($fact['sla']['detail']) title="{{ ucfirst($fact['sla']['detail']) }}" @endif>{{ $fact['sla']['text'] }}</span></span>
                @if($fact['sla']['detail'])<span class="fact-sub">{{ $fact['sla']['detail'] }}</span>@endif
            </div>
        @elseif(isset($fact['progress']))
            @php [$done, $total] = $fact['progress']; @endphp
            <div class="fact gap-1.5">
                <span class="fact-label">{{ $fact['label'] }}</span>
                <span class="fact-value tnum">{{ $done }} of {{ $total }} done</span>
                <span class="block h-1.5 overflow-hidden rounded-full bg-line"><span class="block h-1.5 rounded-full bg-done-bar" style="width: {{ round($done / $total * 100) }}%"></span></span>
            </div>
        @else
            <div class="fact" @if($fact['attr'] ?? null) {{ $fact['attr'] }} @endif>
                <span class="fact-label">{{ $fact['label'] }}</span>
                <span class="fact-value {{ $fact['tone'] ?? '' }}">{{ $fact['value'] }}</span>
                @if($fact['sub'] ?? null)<span class="fact-sub">{{ $fact['sub'] }}</span>@endif
                @if($fact['text'] ?? null)<span class="sr-only">{{ $fact['text'] }}</span>@endif
            </div>
        @endif
    @endforeach
    @if($pageHref)
        <div class="fact justify-center">
            <a href="{{ $pageHref }}" target="_blank" rel="noopener" class="btn btn-secondary btn-sm self-start">
                Open the page
                <svg class="size-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M14 4h6v6M10 14L20 4M19 13v6a1 1 0 01-1 1H5a1 1 0 01-1-1V6a1 1 0 011-1h6"/></svg>
            </a>
        </div>
    @endif
</div>
@endif
