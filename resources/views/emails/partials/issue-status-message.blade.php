{{-- Status-change heading and message for a bug report or idea. Neither is
     approved or timed, so the change lane's wording would promise the wrong
     things. --}}
@php
    $banner = fn (string $bg, string $border, string $title, string $titleColor, string $sub) => compact('bg', 'border', 'title', 'titleColor', 'sub');
    $thing = $isBug ? 'fault report' : 'idea';
    $b = match ($rawStatus) {
        'done' => $banner('#ECFDF5', '#059669', $isBug ? "It's fixed" : "It's live", '#065F46', 'released.'),
        'investigating' => $banner('#F0F9FF', '#0284C7', "We're looking into it", '#075985', 'being investigated.'),
        'confirmed' => $banner('#FFF7ED', '#EA580C', 'Fault confirmed', '#9A3412', 'on our list to fix.'),
        'planned' => $banner('#EFF6FF', '#2563EB', "We're going to do this", '#1E40AF', 'planned.'),
        'in_development' => $banner('#EFF6FF', '#2563EB', 'Being worked on', '#1E40AF', 'in development.'),
        'scheduled' => $banner('#F5F3FF', '#7C3AED', 'Planned for an update', '#5B21B6', 'scheduled.'),
        'awaiting_user' => $banner('#EFF6FF', '#2563EB', 'We need a response from you', '#1E40AF', 'awaiting your response.'),
        'cant_reproduce' => $banner('#f5f5f4', '#78716c', "We couldn't make it happen", '#44403c', 'closed.'),
        'working_as_intended' => $banner('#f5f5f4', '#78716c', 'Working as intended', '#44403c', 'closed.'),
        'duplicate' => $banner('#f5f5f4', '#78716c', 'Already reported', '#44403c', 'closed.'),
        'declined' => $banner('#FEF2F2', '#DC2626', 'Not planned', '#991B1B', 'closed.'),
        'cancelled' => $banner('#f5f5f4', '#78716c', "Your {$thing} has been cancelled", '#44403c', 'closed.'),
        default => $banner('#f5f5f4', '#0f766e', "Your {$thing} has been updated", '#44403c', 'now '.$newStatusLabel.'.'),
    };
    $message = match ($rawStatus) {
        'done' => $isBug
            ? "The problem you reported has been fixed. If you still see it, please let us know."
            : 'Your idea is now live on the site. Thank you for suggesting it.',
        'investigating' => "We're trying to make the problem happen ourselves so we can find the cause. If we need anything else from you, we'll ask.",
        'confirmed' => "We've found the problem and it's on our list to fix. We'll email you when it's fixed.",
        'planned' => "We're going to do this. It's on our plans for the site, and we'll email you as it moves forward.",
        'in_development' => "We're working on this now. It will go out with a future update to the site.",
        'scheduled' => "This is planned for an update to the site. We'll email you once it's out.",
        'awaiting_user' => "We need to hear from you before we can go further. Please reply using the button below.",
        'cant_reproduce' => "We tried, but couldn't make this problem happen ourselves, so we've closed the report. If it happens again, please report it with as much detail as you can — a screenshot helps most.",
        'working_as_intended' => "We've looked into this, and the site is working the way it was designed to.",
        'duplicate' => "Someone has already told us about this, so we're tracking it there instead.",
        'declined' => "We've decided not to go ahead with this idea.",
        'cancelled' => "Your {$thing} has been cancelled and won't be taken further.",
        default => null,
    };
    $reasonTitle = match ($rawStatus) {
        'cant_reproduce' => 'What we tried:',
        'working_as_intended' => 'Why it works this way:',
        default => 'Reason:',
    };
@endphp
<div style="margin:0 0 24px;padding:16px 20px;background-color:{{ $b['bg'] }};border-left:4px solid {{ $b['border'] }};border-radius:4px;">
    <h2 style="margin:0 0 4px;color:{{ $b['titleColor'] }};font-size:20px;font-weight:700;">{{ $b['title'] }}</h2>
    <p style="margin:0;color:{{ $b['titleColor'] }};font-size:14px;">Reference {{ $reference }} — {{ $b['sub'] }}</p>
</div>

<p style="margin:0 0 16px;">
    {{ $message ?? '' }}
    @if(!$message)
        {!! nl2br(e($customBody ?? $defaultBody)) !!}
    @endif
</p>

@if($duplicateOfReference)
<p style="margin:0 0 16px;">
    It's being tracked as <strong>{{ $duplicateOfReference }}</strong>.
</p>
@endif

@if($rejectionReason && in_array($rawStatus, \App\Models\ChangeRequest::REASONED_CLOSING_STATUSES, true))
<div style="margin:0 0 20px;padding:12px 16px;background-color:#f5f5f4;border:1px solid #e7e5e4;border-radius:8px;">
    <p style="margin:0 0 4px;font-size:13px;font-weight:600;color:#44403c;">{{ $reasonTitle }}</p>
    <p style="margin:0;color:#44403c;">{{ $rejectionReason }}</p>
</div>
@endif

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
