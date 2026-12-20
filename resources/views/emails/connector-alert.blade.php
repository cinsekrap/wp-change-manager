@extends('emails.layout')

@section('subject', $emailSubject ?? config('app.name'))

@section('content')
    <h2 style="margin:0 0 16px;color:#44403c;font-size:20px;font-weight:700;">
        {{ $siteName }}: WordPress connection {{ $event }}
    </h2>

    <p style="margin:0 0 16px;">{{ $detail }}</p>

    <p style="margin:0 0 24px;">{!! nl2br(e($body)) !!}</p>

    <table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 auto;">
        <tr>
            <td style="border-radius:8px;background-color:#0f766e;">
                <a href="{{ $adminUrl }}" target="_blank" style="display:inline-block;padding:12px 32px;color:#ffffff;font-size:15px;font-weight:600;text-decoration:none;border-radius:8px;">
                    Open the website's settings
                </a>
            </td>
        </tr>
    </table>

    <p style="margin:24px 0 0;font-size:13px;color:#78716c;text-align:center;">
        Every connection change is also in the <a href="{{ $auditUrl }}" style="color:#0f766e;">audit log</a>.
    </p>
@endsection
