@extends('emails.layout')

@section('subject', $emailSubject ?? config('app.name'))

@section('content')
    <div style="margin:0 0 24px;padding:16px 20px;background-color:#FFFBEB;border-left:4px solid #D97706;border-radius:4px;">
        <h2 style="margin:0 0 4px;color:#92400E;font-size:20px;font-weight:700;">Still waiting for approval</h2>
        <p style="margin:0;color:#B45309;font-size:14px;">Reference {{ $reference }} — past our usual turnaround time.</p>
    </div>

    <p style="margin:0 0 16px;">
        {!! nl2br(e($customBody ?? $defaultBody)) !!}
    </p>

    <div style="margin:0 0 24px;padding:12px 16px;background-color:#f5f5f4;border-radius:8px;">
        <p style="margin:0;font-size:13px;color:#44403c;">
            <strong>What this means:</strong> your request needs approval before we can make the change. It has been with {{ $waitingOn }}{{ $askedOn ? ' since '.$askedOn : '' }}. As soon as it's approved, we'll pick it up.
        </p>
    </div>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 24px;border-collapse:collapse;">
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
        @else
        <tr>
            <td style="padding:8px 12px;border-bottom:1px solid #e7e5e4;font-weight:600;color:#44403c;">Page</td>
            <td style="padding:8px 12px;border-bottom:1px solid #e7e5e4;color:#44403c;">{{ $pageTitle }}</td>
        </tr>
        @endif
        <tr>
            <td style="padding:8px 12px;border-bottom:1px solid #e7e5e4;font-weight:600;color:#44403c;">Status</td>
            <td style="padding:8px 12px;border-bottom:1px solid #e7e5e4;color:#44403c;"><strong>Waiting for approval</strong></td>
        </tr>
    </table>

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
