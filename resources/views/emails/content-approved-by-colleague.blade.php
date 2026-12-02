@extends('emails.layout')

@section('subject', $emailSubject ?? config('app.name'))

@section('content')
    <h2 style="margin:0 0 4px;color:#44403c;font-size:20px;font-weight:700;">No longer needed</h2>
    <p style="margin:0 0 20px;color:#57534e;font-size:14px;">{{ $contentTitle }} &middot; {{ $reference }}</p>

    <p style="margin:0 0 16px;">
        Hi {{ $approverName }},
    </p>

    <p style="margin:0 0 16px;color:#44403c;font-size:15px;line-height:1.6;">
        {!! nl2br(e($bodyText)) !!}
    </p>

    <p style="margin:0 0 8px;font-size:13px;color:#78716c;">
        Only one clinician needs to check each piece of content, so the link in our earlier email no longer works.
    </p>
@endsection
