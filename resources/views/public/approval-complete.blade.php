@extends('layouts.public')
@section('title', 'Response recorded')
@section('minimal-header', true)

@php
    // Asking for changes sends content back to the designer and anything else
    // back to the requester; shown in amber. Declining is shown in red.
    $askedForChanges = $status === 'rejected';
    $decision = match (true) {
        $status === 'approved' => $changeRequest->isContentRequest() ? 'Signed off' : 'Approved',
        $askedForChanges => 'You asked for changes',
        $status === 'declined' => 'Declined',
        default => ucfirst($status),
    };
@endphp

@section('content')
<div class="card p-8 text-center">
    <div class="w-16 h-16 rounded-full flex items-center justify-center mx-auto mb-4
        @if($status === 'approved') bg-done-soft @elseif($askedForChanges) bg-you-soft @else bg-urgent-soft @endif
    ">
        @if($status === 'approved')
            <svg class="w-8 h-8 text-done" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
            </svg>
        @elseif($askedForChanges)
            <svg class="w-8 h-8 text-you" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
            </svg>
        @else
            <svg class="w-8 h-8 text-urgent" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
            </svg>
        @endif
    </div>

    <h1 class="page-title mb-2">Thank you</h1>
    <p class="text-ink-2 mb-6">Your response has been recorded.</p>

    <div class="bg-sunk rounded-2xl px-6 py-4 inline-block mb-6">
        <p class="text-sm text-ink-3">Your decision</p>
        <p class="text-xl font-bold @if($status === 'approved') text-done @elseif($askedForChanges) text-you @else text-urgent @endif">
            {{ $decision }}
        </p>
        <p class="text-sm text-ink-3 mt-1">{{ $changeRequest->subjectDescription() }} · {{ $changeRequest->reference }}</p>
    </div>

    @if($status === 'approved' && $changeRequest->isContentRequest())
        <p class="text-ink-2 mb-6 max-w-md mx-auto">
            Your name is recorded against this copy as the clinician who signed it off.
        </p>
    @endif

    @if($askedForChanges && $changeRequest->isContentRequest())
        <p class="text-ink-2 mb-6 max-w-md mx-auto">
            Your notes have gone to the person writing this copy, the content designer. They will revise it and ask you again once it is ready.
        </p>
    @elseif($askedForChanges)
        <p class="text-ink-2 mb-6 max-w-md mx-auto">
            Your notes have gone to {{ $changeRequest->requester_name ?: 'the requester' }}. Once they have updated the request, you will be asked to approve it again.
        </p>
    @endif

    <p class="text-sm text-ink-3">You can close this page.</p>

    @include('public.partials.approval-queue')
</div>
@endsection
