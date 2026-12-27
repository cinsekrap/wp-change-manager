@extends('layouts.public')
@section('title', 'Being updated')
@section('minimal-header', true)

@section('content')
<div class="card p-8 text-center">
    <div class="w-16 h-16 rounded-full flex items-center justify-center mx-auto mb-4 bg-you-soft">
        <svg class="w-8 h-8 text-you" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
        </svg>
    </div>

    <h1 class="page-title mb-2">Being updated</h1>
    <p class="text-ink-2 mb-6">Hi {{ $approver->displayName() }}, an approver asked for changes to {{ $changeRequest->subjectDescription() }} ({{ $changeRequest->reference }}), so {{ $changeRequest->requester_name ?: 'the requester' }} is updating it. You'll get an email to approve the updated version.</p>

    <p class="text-sm text-ink-3">You can close this page.</p>
</div>
@endsection
