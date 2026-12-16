@extends('emails.layout')

@section('subject', $emailSubject ?? config('app.name'))

@section('content')
    {{-- Status-specific heading with colour accent --}}
    @if($isIssue)
    @include('emails.partials.issue-status-message')
    @else
    @if($rawStatus === 'done')
    <div style="margin:0 0 24px;padding:16px 20px;background-color:#ECFDF5;border-left:4px solid #059669;border-radius:4px;">
        <h2 style="margin:0 0 4px;color:#065F46;font-size:20px;font-weight:700;">{{ $isAccessRequest ? 'Access has been set up' : ($isContentRequest ? 'Your content is live' : 'Your changes are complete') }}</h2>
        <p style="margin:0;color:#047857;font-size:14px;">Reference {{ $reference }} — {{ $isContentRequest ? 'published.' : 'all done.' }}</p>
    </div>
    @elseif($rawStatus === 'training')
    <div style="margin:0 0 24px;padding:16px 20px;background-color:#F0F9FF;border-left:4px solid #0284C7;border-radius:4px;">
        <h2 style="margin:0 0 4px;color:#075985;font-size:20px;font-weight:700;">Approved — training underway</h2>
        <p style="margin:0;color:#0369A1;font-size:14px;">Reference {{ $reference }} — awaiting training confirmation.</p>
    </div>
    @elseif($rawStatus === 'trained')
    <div style="margin:0 0 24px;padding:16px 20px;background-color:#F0FDFA;border-left:4px solid #0D9488;border-radius:4px;">
        <h2 style="margin:0 0 4px;color:#115E59;font-size:20px;font-weight:700;">Training confirmed</h2>
        <p style="margin:0;color:#0F766E;font-size:14px;">Reference {{ $reference }} — access is being set up.</p>
    </div>
    @elseif($rawStatus === 'declined' || $rawStatus === 'cancelled')
    <div style="margin:0 0 24px;padding:16px 20px;background-color:#FEF2F2;border-left:4px solid #DC2626;border-radius:4px;">
        <h2 style="margin:0 0 4px;color:#991B1B;font-size:20px;font-weight:700;">Your request has been {{ strtolower($newStatusLabel) }}</h2>
        <p style="margin:0;color:#B91C1C;font-size:14px;">Reference {{ $reference }}</p>
    </div>
    @elseif($rawStatus === 'approved')
    <div style="margin:0 0 24px;padding:16px 20px;background-color:#EFF6FF;border-left:4px solid #2563EB;border-radius:4px;">
        <h2 style="margin:0 0 4px;color:#1E40AF;font-size:20px;font-weight:700;">{{ $isContentRequest ? ($approvedBy ? 'The copy has been approved' : 'The copy has been clinically approved') : 'Your request has been approved' }}</h2>
        <p style="margin:0;color:#1D4ED8;font-size:14px;">Reference {{ $reference }} — {{ $isContentRequest ? 'ready to publish.' : 'now in the queue.' }}</p>
    </div>
    @elseif($rawStatus === 'referred' || $rawStatus === 'requires_referral')
    <div style="margin:0 0 24px;padding:16px 20px;background-color:#FFF7ED;border-left:4px solid #EA580C;border-radius:4px;">
        <h2 style="margin:0 0 4px;color:#9A3412;font-size:20px;font-weight:700;">Your request is awaiting approval</h2>
        <p style="margin:0;color:#C2410C;font-size:14px;">Reference {{ $reference }} — referred for review.</p>
    </div>
    @elseif($rawStatus === 'scheduled')
    <div style="margin:0 0 24px;padding:16px 20px;background-color:#F5F3FF;border-left:4px solid #7C3AED;border-radius:4px;">
        <h2 style="margin:0 0 4px;color:#5B21B6;font-size:20px;font-weight:700;">Your request has been scheduled</h2>
        <p style="margin:0;color:#6D28D9;font-size:14px;">Reference {{ $reference }} — work is underway.</p>
    </div>
    @elseif($rawStatus === 'awaiting_user')
    <div style="margin:0 0 24px;padding:16px 20px;background-color:#EFF6FF;border-left:4px solid #2563EB;border-radius:4px;">
        <h2 style="margin:0 0 4px;color:#1E40AF;font-size:20px;font-weight:700;">We need a response from you</h2>
        <p style="margin:0;color:#1D4ED8;font-size:14px;">Reference {{ $reference }} — awaiting your response.</p>
    </div>
    @else
    <div style="margin:0 0 24px;padding:16px 20px;background-color:#f5f5f4;border-left:4px solid #0f766e;border-radius:4px;">
        <h2 style="margin:0 0 4px;color:#44403c;font-size:20px;font-weight:700;">Your request has been updated</h2>
        <p style="margin:0;color:#78716c;font-size:14px;">Reference {{ $reference }} — status changed to {{ $newStatusLabel }}.</p>
    </div>
    @endif

    {{-- What this means — contextual message up front --}}
    @if($rawStatus === 'done')
    <p style="margin:0 0 16px;">
        @if($isAccessRequest)
            Access to {{ $cptName }} has been set up for {{ $recipientName }}. They can now manage this content directly.
        @elseif($isContentRequest)
            The content you suggested has been published. Thank you for suggesting it.
        @else
            The changes you requested have been completed. Please check the page and let us know if anything doesn't look right.
        @endif
    </p>
    @if($pageUrl)
    <table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 24px;">
        <tr>
            <td style="border-radius:8px;background-color:#059669;">
                <a href="{{ $pageUrl }}" target="_blank" style="display:inline-block;padding:12px 32px;color:#ffffff;font-size:15px;font-weight:600;text-decoration:none;border-radius:8px;">
                    View your page
                </a>
            </td>
        </tr>
    </table>
    @endif
    @elseif($rawStatus === 'declined' || $rawStatus === 'cancelled')
        @if($rejectionReason)
        <div style="margin:0 0 20px;padding:12px 16px;background-color:#FEF2F2;border:1px solid #FECACA;border-radius:8px;">
            <p style="margin:0 0 4px;font-size:13px;font-weight:600;color:#991B1B;">Reason provided:</p>
            <p style="margin:0;color:#44403c;">{{ $rejectionReason }}</p>
        </div>
        @endif
    <p style="margin:0 0 16px;">
        If you have any questions about this decision, please contact the marketing team.
    </p>
    @elseif($rawStatus === 'training')
    <p style="margin:0 0 16px;">
        Your access request has been approved. A training email has been sent to {{ $recipientName }} — access will be set up once they've watched the video and confirmed they're competent.
    </p>
    @elseif($rawStatus === 'trained')
    <p style="margin:0 0 16px;">
        {{ $recipientName }} has confirmed they've completed the training. The team is now setting up their access and will confirm once it's ready.
    </p>
    @elseif($rawStatus === 'approved')
    <p style="margin:0 0 16px;">
        @if($isAccessRequest)
            Your access request has been approved. {{ $recipientName }} will receive a training email shortly — access will be set up once they've completed the training.
        @elseif($isContentRequest && $approvedBy)
            {{ $approvedBy }} approved the copy without clinical sign-off. The content team will publish it next, and we'll email you when it is live.
        @elseif($isContentRequest)
            A clinician has checked the copy and approved it. The content team will publish it next, and we'll email you when it is live.
        @else
            Your request has been approved and is now in the queue to be actioned by the marketing team. Please note that approved requests are scheduled based on priority and team capacity — we'll update you when work is complete.
        @endif
    </p>
    @elseif($rawStatus === 'scheduled')
    <p style="margin:0 0 16px;">
        Your request has been scheduled for implementation. You'll receive a further update once the changes have been made.
    </p>
    @elseif($rawStatus === 'referred' || $rawStatus === 'requires_referral')
    <p style="margin:0 0 16px;">
        Your request is being referred for approval. This is a standard part of our process for some types of changes. You'll receive an update once a decision has been made.
    </p>
    @elseif($rawStatus === 'awaiting_user')
    <p style="margin:0 0 16px;">
        Our team needs to hear from you before this request can continue. While we wait, our usual turnaround targets and any requested deadline are paused. Please respond using the button below — you can reply with a comment or update your original request.
    </p>
    @if($respondUrl)
    <table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 24px;">
        <tr>
            <td style="border-radius:8px;background-color:#2563EB;">
                <a href="{{ $respondUrl }}" target="_blank" style="display:inline-block;padding:12px 32px;color:#ffffff;font-size:15px;font-weight:600;text-decoration:none;border-radius:8px;">
                    Respond to this request
                </a>
            </td>
        </tr>
    </table>
    @endif
    @else
    <p style="margin:0 0 16px;">
        {!! nl2br(e($customBody ?? $defaultBody)) !!}
    </p>
    @endif
    @endif

    {{-- Request context --}}
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 16px;border-collapse:collapse;">
        <tr>
            <td style="padding:8px 12px;border-bottom:1px solid #e7e5e4;font-weight:600;width:140px;color:#44403c;">Site</td>
            <td style="padding:8px 12px;border-bottom:1px solid #e7e5e4;color:#44403c;">{{ $siteName }}</td>
        </tr>
        @if($isAccessRequest)
        <tr>
            <td style="padding:8px 12px;border-bottom:1px solid #e7e5e4;font-weight:600;color:#44403c;">Access to</td>
            <td style="padding:8px 12px;border-bottom:1px solid #e7e5e4;color:#44403c;">{{ $cptName }}</td>
        </tr>
        <tr>
            <td style="padding:8px 12px;border-bottom:1px solid #e7e5e4;font-weight:600;color:#44403c;">Access for</td>
            <td style="padding:8px 12px;border-bottom:1px solid #e7e5e4;color:#44403c;">{{ $recipientName }}</td>
        </tr>
        @elseif($isIssue)
        <tr>
            <td style="padding:8px 12px;border-bottom:1px solid #e7e5e4;font-weight:600;color:#44403c;">{{ $isBug ? 'The problem' : 'Your idea' }}</td>
            <td style="padding:8px 12px;border-bottom:1px solid #e7e5e4;color:#44403c;">{{ $pageTitle }}</td>
        </tr>
        <tr>
            <td style="padding:8px 12px;border-bottom:1px solid #e7e5e4;font-weight:600;color:#44403c;">Where</td>
            <td style="padding:8px 12px;border-bottom:1px solid #e7e5e4;color:#44403c;word-break:break-all;">{{ $pageUrl ?? 'Across the whole site' }}</td>
        </tr>
        @else
        <tr>
            <td style="padding:8px 12px;border-bottom:1px solid #e7e5e4;font-weight:600;color:#44403c;">{{ ($isContentRequest ?? false) ? 'Content' : 'Page' }}</td>
            <td style="padding:8px 12px;border-bottom:1px solid #e7e5e4;color:#44403c;">{{ (!($isContentRequest ?? false) && $isNewPage) ? 'New page: ' : '' }}{{ $pageTitle }}</td>
        </tr>
        @endif
        <tr>
            <td style="padding:8px 12px;border-bottom:1px solid #e7e5e4;font-weight:600;color:#44403c;">Status</td>
            <td style="padding:8px 12px;border-bottom:1px solid #e7e5e4;color:#44403c;">{{ $oldStatusLabel }} &rarr; <strong>{{ $newStatusLabel }}</strong></td>
        </tr>
    </table>

    {{-- What was requested --}}
    @if($items->isNotEmpty() && !$isAccessRequest)
    <div style="margin:0 0 24px;padding:12px 16px;background-color:#f5f5f4;border-radius:8px;">
        <p style="margin:0 0 8px;font-size:13px;font-weight:600;color:#44403c;">Changes requested ({{ $itemCount }}):</p>
        @foreach($items as $item)
        <p style="margin:0 0 4px;font-size:13px;color:#78716c;">
            @if($item->action_type === 'add')
                <span style="color:#059669;font-weight:600;">Add</span>
            @elseif($item->action_type === 'change')
                <span style="color:#2563EB;font-weight:600;">Change</span>
            @elseif($item->action_type === 'delete')
                <span style="color:#DC2626;font-weight:600;">Remove</span>
            @endif
            {{ $item->content_area ? '— ' . $item->content_area : '' }}
        </p>
        @endforeach
        @if($itemCount > 5)
        <p style="margin:4px 0 0;font-size:12px;color:#a8a29e;">+ {{ $itemCount - 5 }} more {{ Str::plural('item', $itemCount - 5) }}</p>
        @endif
    </div>
    @endif

    {{-- Progress indicator --}}
    @php
        if ($isAccessRequest) {
            $steps = ['requested', 'referred', 'approved', 'training', 'trained', 'done'];
            $stepLabels = ['Submitted', 'Referred', 'Approved', 'Training', 'Confirmed', 'Complete'];
        } elseif ($isContentRequest ?? false) {
            // The content lane has its own shape; the change-lane steps left every
            // dot grey, so an email announcing progress showed none.
            // Named as the admin names them, so the two never disagree.
            $steps = ['suggested', 'scoped', 'in_progress', 'awaiting_approval', 'approved', 'done'];
            // A blog post needs no clinical sign-off, so it has no approval steps to show.
            if ($changeRequest->skipsClinicalSignOff() && ! in_array($rawStatus, ['awaiting_approval', 'approved', 'scheduled'], true)) {
                $steps = ['suggested', 'scoped', 'in_progress', 'done'];
            }
            $stepLabels = array_map(fn ($step) => \App\Models\ChangeRequest::statusLabel($step, 'content'), $steps);
        } elseif ($isIssue) {
            $steps = $isBug
                ? ['requested', 'investigating', 'confirmed', 'in_development', 'scheduled', 'done']
                : ['requested', 'planned', 'in_development', 'scheduled', 'done'];
            $stepLabels = array_map(fn ($step) => $step === 'requested' ? 'Submitted' : \App\Models\ChangeRequest::statusLabel($step, $isBug ? 'bug' : 'idea'), $steps);
        } else {
            $steps = ['requested', 'referred', 'approved', 'scheduled', 'done'];
            $stepLabels = ['Submitted', 'Referred', 'Approved', 'Scheduled', 'Complete'];
        }
        $isTerminal = in_array($rawStatus, \App\Models\ChangeRequest::REASONED_CLOSING_STATUSES);
        $currentIndex = array_search($rawStatus, $steps);
        if ($currentIndex === false && !$isTerminal) {
            // Statuses that sit between steps rather than on one: show the step
            // they have already passed rather than resetting the bar to zero.
            $currentIndex = match ($rawStatus) {
                'requires_referral' => 0,
                'on_hold', 'awaiting_user' => max(0, ($currentIndex = array_search($changeRequest->previous_status ?? '', $steps)) === false ? 0 : $currentIndex),
                'scheduled' => array_search('approved', $steps) ?: 0,
                default => -1,
            };
        }
    @endphp
    @if(!$isTerminal)
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 24px;border-collapse:collapse;">
        <tr>
            @foreach($steps as $i => $step)
                @php
                    $isComplete = $i <= $currentIndex;
                    $isCurrent = $i === $currentIndex;
                    $dotColor = $isComplete ? '#0f766e' : '#d6d3d1';
                    $dotSize = $isCurrent ? '14' : '10';
                    $lineColor = ($i > 0 && $i <= $currentIndex) ? '#0f766e' : '#d6d3d1';
                    $labelWeight = $isCurrent ? '700' : '400';
                    $labelColor = $isCurrent ? '#0f766e' : ($isComplete ? '#44403c' : '#a8a29e');
                @endphp
                <td style="text-align:center;vertical-align:top;width:{{ 100 / count($steps) }}%;padding:0;">
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;">
                        <tr>
                            {{-- The line sits in a 2px div: a cell is as tall as the dot beside it. --}}
                            <td style="width:50%;padding:0;vertical-align:middle;"><div style="height:2px;line-height:2px;font-size:0;background-color:{{ $i === 0 ? 'transparent' : $lineColor }};">&nbsp;</div></td>
                            <td style="width:14px;height:14px;padding:0;vertical-align:middle;">
                                <div style="width:{{ $dotSize }}px;height:{{ $dotSize }}px;border-radius:50%;background-color:{{ $dotColor }};margin:0 auto;{{ $isCurrent ? 'box-shadow:0 0 0 3px rgba(15,118,110,0.2);' : '' }}"></div>
                            </td>
                            <td style="width:50%;padding:0;vertical-align:middle;"><div style="height:2px;line-height:2px;font-size:0;background-color:{{ $i === count($steps) - 1 ? 'transparent' : ($i < $currentIndex ? '#0f766e' : '#d6d3d1') }};">&nbsp;</div></td>
                        </tr>
                    </table>
                    <p style="margin:6px 0 0;font-size:10px;font-weight:{{ $labelWeight }};color:{{ $labelColor }};line-height:1.2;">{{ $stepLabels[$i] }}</p>
                </td>
            @endforeach
        </tr>
    </table>
    @endif

    <p style="margin:0 0 24px;font-size:14px;color:#78716c;">
        You can view the full details of your request at any time:
    </p>

    {{-- CTA Button --}}
    <table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 auto;">
        <tr>
            <td style="border-radius:8px;background-color:#0f766e;">
                <a href="{{ $trackingUrl }}" target="_blank" style="display:inline-block;padding:12px 32px;color:#ffffff;font-size:15px;font-weight:600;text-decoration:none;border-radius:8px;">
                    Track your request
                </a>
            </td>
        </tr>
    </table>
@endsection
