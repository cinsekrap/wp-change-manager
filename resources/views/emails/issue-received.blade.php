@extends('emails.layout')

@section('subject', $emailSubject ?? config('app.name'))

@section('content')
    <div style="margin:0 0 24px;padding:16px 20px;background-color:#f5f5f4;border-left:4px solid #0f766e;border-radius:4px;">
        <h2 style="margin:0 0 4px;color:#0f766e;font-size:20px;font-weight:700;">{{ $isBug ? 'We have your fault report' : 'We have your idea' }}</h2>
        <p style="margin:0;color:#0f766e;font-size:14px;">Reference {{ $reference }}</p>
    </div>

    <p style="margin:0 0 16px;">
        {!! nl2br(e($bodyText)) !!}
    </p>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 16px;border-collapse:collapse;">
        <tr>
            <td style="padding:8px 12px;border-bottom:1px solid #e7e5e4;font-weight:600;width:140px;color:#44403c;">{{ $isBug ? 'The problem' : 'Your idea' }}</td>
            <td style="padding:8px 12px;border-bottom:1px solid #e7e5e4;color:#44403c;">{{ $summary }}</td>
        </tr>
        <tr>
            <td style="padding:8px 12px;border-bottom:1px solid #e7e5e4;font-weight:600;color:#44403c;">Site</td>
            <td style="padding:8px 12px;border-bottom:1px solid #e7e5e4;color:#44403c;">{{ $siteName }}</td>
        </tr>
        <tr>
            <td style="padding:8px 12px;border-bottom:1px solid #e7e5e4;font-weight:600;color:#44403c;">Where</td>
            <td style="padding:8px 12px;border-bottom:1px solid #e7e5e4;color:#44403c;word-break:break-all;">{{ $pageUrl ?? 'Across the whole site' }}</td>
        </tr>
    </table>

    <p style="margin:24px 0 0;font-size:13px;color:#78716c;">
        You can check progress at any time using <a href="{{ $trackingUrl }}" style="color:#0f766e;">your tracking link</a>.
    </p>
@endsection
