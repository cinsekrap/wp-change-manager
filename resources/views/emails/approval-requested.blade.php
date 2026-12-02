@extends('emails.layout')

@section('subject', $emailSubject ?? config('app.name'))

@section('content')
    <h2 style="margin:0 0 16px;color:#44403c;font-size:20px;font-weight:700;">
        @if($askedAgain)
            Please check the revised copy
        @else
            {{ $isContentRequest ? 'Your clinical expertise is needed' : 'Your approval is needed' }}
        @endif
    </h2>

    <p style="margin:0 0 16px;">
        Hi {{ $approverName }},
    </p>

    <p style="margin:0 0 16px;">
        {!! nl2br(e($customBody ?? $defaultBody)) !!}
    </p>

    @if($isContentRequest && ($expertise ?? null))
    <p style="margin:0 0 16px;">
        We asked you because of your expertise in <strong>{{ $expertise }}</strong>.
    </p>
    @endif

    @if($askedAgain)
    <div style="margin:0 0 16px;padding:12px 16px;background-color:#F0FDFA;border:1px solid #99F6E4;border-radius:8px;">
        <p style="margin:0;font-size:14px;color:#115E59;">
            <strong>Why you're getting this again:</strong>
            @switch($askedAgain)
                @case(\App\Mail\ApprovalRequested::ASKED_FOR_CHANGES)
                    you asked for changes to the last version, and the copy has been revised. Please check it now covers what you asked for.
                    @break
                @case(\App\Mail\ApprovalRequested::APPROVED_EARLIER)
                    you approved an earlier version, but the copy has changed since then, so your approval doesn't cover this version.
                    @break
                @default
                    a colleague asked for changes to the version we sent you before, and this is the revised copy. Please check this version instead.
            @endswitch
        </p>
        @if($theirNotes)
        <p style="margin:8px 0 0;font-size:13px;color:#115E59;">
            What you said: &ldquo;{{ $theirNotes }}&rdquo;
        </p>
        @endif
    </div>
    @endif

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 16px;border-collapse:collapse;">
        <tr>
            <td style="padding:8px 12px;border-bottom:1px solid #e7e5e4;font-weight:600;width:140px;color:#44403c;">Reference</td>
            <td style="padding:8px 12px;border-bottom:1px solid #e7e5e4;color:#44403c;">{{ $reference }}</td>
        </tr>
        {{-- Clinicians are asked as subject matter experts: where the content
             ends up isn't what they are checking, and often changes. --}}
        @unless($isContentRequest)
        <tr>
            <td style="padding:8px 12px;border-bottom:1px solid #e7e5e4;font-weight:600;color:#44403c;">{{ $siteNames && str_contains($siteNames, ',') ? 'Sites' : 'Site' }}</td>
            <td style="padding:8px 12px;border-bottom:1px solid #e7e5e4;color:#44403c;">{{ $siteNames ?: $siteName }}</td>
        </tr>
        @endunless
        @if($isAccessRequest)
        <tr>
            <td style="padding:8px 12px;border-bottom:1px solid #e7e5e4;font-weight:600;color:#44403c;">Access to</td>
            <td style="padding:8px 12px;border-bottom:1px solid #e7e5e4;color:#44403c;">{{ $cptName }}</td>
        </tr>
        <tr>
            <td style="padding:8px 12px;border-bottom:1px solid #e7e5e4;font-weight:600;color:#44403c;">Access for</td>
            <td style="padding:8px 12px;border-bottom:1px solid #e7e5e4;color:#44403c;">{{ $recipientName }} ({{ $recipientEmail }})</td>
        </tr>
        <tr>
            <td style="padding:8px 12px;border-bottom:1px solid #e7e5e4;font-weight:600;color:#44403c;">Requested by</td>
            <td style="padding:8px 12px;border-bottom:1px solid #e7e5e4;color:#44403c;">{{ $requesterName }}</td>
        </tr>
        @elseif($isContentRequest)
        {{-- No item count: content is one piece of copy, read in full on the page. --}}
        <tr>
            <td style="padding:8px 12px;border-bottom:1px solid #e7e5e4;font-weight:600;color:#44403c;">Content</td>
            <td style="padding:8px 12px;border-bottom:1px solid #e7e5e4;color:#44403c;">{{ $pageTitle }}</td>
        </tr>
        @else
        <tr>
            <td style="padding:8px 12px;border-bottom:1px solid #e7e5e4;font-weight:600;color:#44403c;">Page</td>
            <td style="padding:8px 12px;border-bottom:1px solid #e7e5e4;color:#44403c;">{{ $isNewPage ? 'New page: ' : '' }}{{ $pageTitle }}</td>
        </tr>
        <tr>
            <td style="padding:8px 12px;border-bottom:1px solid #e7e5e4;font-weight:600;color:#44403c;">Requested by</td>
            <td style="padding:8px 12px;border-bottom:1px solid #e7e5e4;color:#44403c;">{{ $requesterName }}</td>
        </tr>
        <tr>
            <td style="padding:8px 12px;border-bottom:1px solid #e7e5e4;font-weight:600;color:#44403c;">Changes</td>
            <td style="padding:8px 12px;border-bottom:1px solid #e7e5e4;color:#44403c;">{{ $itemCount }} {{ Str::plural('item', $itemCount) }}</td>
        </tr>
        @endif
    </table>

    @if($deadlineDate)
    <div style="margin:0 0 24px;padding:12px 16px;background-color:#FEF3C7;border:1px solid #FDE68A;border-radius:8px;">
        <p style="margin:0;font-size:13px;color:#92400E;">
            <strong>Note:</strong> The requester has asked for this to be completed by <strong>{{ $deadlineDate->format('j M Y') }}</strong>. Your timely response will help us meet this request. This is not a deadline for your approval — but the sooner we hear from you, the sooner we can get started.
        </p>
    </div>
    @endif

    <p style="margin:0 0 8px;">
        You can review the full details and respond using the button below:
    </p>

    {{-- CTA Button --}}
    <table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 auto 24px;">
        <tr>
            <td style="border-radius:8px;background-color:#0f766e;">
                <a href="{{ $approvalUrl }}" target="_blank" style="display:inline-block;padding:12px 32px;color:#ffffff;font-size:15px;font-weight:600;text-decoration:none;border-radius:8px;">
                    {{ $isContentRequest ? ($askedAgain ? 'Read the revised copy' : 'Read the copy') : 'Review and respond' }}
                </a>
            </td>
        </tr>
    </table>

    <p style="margin:0 0 8px;font-size:13px;color:#78716c;">
        @if($isAccessRequest)
            <strong>What does approval mean?</strong> By approving, you're confirming that you're happy for {{ $recipientName }} to be given access to manage this content directly. They'll need to complete training and confirm they're competent before access is set up. If you have concerns, you can reject the request with a note explaining why.
        @elseif($isContentRequest)
            <strong>What does signing off mean?</strong> By signing off, you're confirming that this copy is clinically safe and accurate as written. Your name is recorded against that exact wording as the clinician who signed it off. We're not asking for comments on style or wording — our content designer looks after that. If something is clinically wrong, unsafe or missing, choose "Ask for changes" — your notes go to the content designer, who will revise the copy and ask you again.
            @if(($otherClinicians ?? 0) > 0)
                We've also asked {{ $otherClinicians }} {{ Str::plural('colleague', $otherClinicians) }}; only one of you needs to check it, so the first to answer decides.
            @endif
        @else
            <strong>What does approval mean?</strong> By approving, you're confirming that you're happy for the marketing team to make the requested changes to the website. If you have concerns or need changes to the request, you can reject it with a note explaining why.
        @endif
    </p>

    <p style="margin:16px 0 0;font-size:13px;color:#a8a29e;">
        This link is unique to you and works until {{ ($otherClinicians ?? 0) > 0 ? 'you or a colleague answer' : 'you respond' }}. Please do not forward this email.
    </p>
@endsection
