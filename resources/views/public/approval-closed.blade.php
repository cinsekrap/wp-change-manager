@extends('layouts.public')
@section('title', 'Request closed')
@section('minimal-header', true)

@section('content')
<div class="card p-8 text-center">
    <div class="w-16 h-16 rounded-full flex items-center justify-center mx-auto mb-4 bg-gray-100">
        <svg class="w-8 h-8 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 12H4"/>
        </svg>
    </div>

    <h1 class="page-title mb-2">Request closed</h1>
    <p class="text-gray-600 mb-6">Hi {{ $approver->displayName() }}, {{ $changeRequest->subjectDescription() }} ({{ $changeRequest->reference }}) has been {{ strtolower(\App\Models\ChangeRequest::statusLabel($changeRequest->status, $changeRequest->request_type)) }}, so your {{ $changeRequest->isContentRequest() ? 'review' : 'approval' }} is no longer needed.</p>

    <p class="text-sm text-gray-500">You can close this page.</p>
</div>
@endsection
