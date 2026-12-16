@extends('layouts.public')
@section('title', 'Request submitted')

@section('content')
<div class="card p-8 text-center">
    <div class="w-16 h-16 bg-done-soft rounded-full flex items-center justify-center mx-auto mb-4">
        <svg class="w-8 h-8 text-done" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
        </svg>
    </div>

    <h1 class="page-title mb-2">{{ match (true) {
        $changeRequest->isBlogPost() => 'Blog post received',
        $changeRequest->isContentRequest() => 'Suggestion received',
        $changeRequest->isBug() => 'Fault report received',
        $changeRequest->isIdea() => 'Idea received',
        default => 'Request submitted',
    } }}</h1>
    <p class="text-ink-2 mb-6">
        @if($changeRequest->isAccessRequest())
            Your access request has been received.
        @elseif($changeRequest->isBlogPost())
            Thanks for your post. A content designer will pick it up and publish it on the blog.
        @elseif($changeRequest->isContentRequest())
            Thanks — your content suggestion has been received.
        @elseif($changeRequest->isIssue())
            Thanks for telling us.
        @else
            Your website change request has been received.
        @endif
    </p>

    <div class="bg-sunk rounded-lg p-4 inline-block mb-6">
        <p class="text-sm text-ink-3">Your reference number</p>
        <p class="text-2xl font-bold text-primary font-mono">{{ $changeRequest->reference }}</p>
    </div>

    <div class="text-sm text-ink-3 space-y-1 mb-8">
        @if($changeRequest->isContentRequest())
            {{-- Content can be for several sites; the primary is one of them, so
                 it is listed once here rather than again on a line of its own. --}}
            @php $siteNames = $changeRequest->allSites()->pluck('name'); @endphp
            <p><strong>{{ $siteNames->count() > 1 ? 'Sites' : 'Site' }}:</strong> {{ $siteNames->isEmpty() ? 'Not yet decided' : $siteNames->join(', ') }}</p>
            <p><strong>Content type:</strong> {{ config("content-types.{$changeRequest->content_type}.label", 'New content') }}</p>
        @else
            <p><strong>Site:</strong> {{ $changeRequest->site?->name ?? 'Not yet decided' }}</p>
        @endif
        @if($changeRequest->isAccessRequest())
            <p><strong>Access to:</strong> {{ $changeRequest->cptType->name ?? $changeRequest->cpt_slug }}</p>
            <p><strong>Access for:</strong> {{ $changeRequest->access_recipient_name }}</p>
        @elseif($changeRequest->isIssue())
            <p><strong>{{ $changeRequest->isBug() ? 'The problem' : 'Your idea' }}:</strong> {{ $changeRequest->subjectDescription() }}</p>
            <p class="break-all"><strong>Where:</strong> {{ $changeRequest->issuePageUrl() ?? 'Across the whole site' }}</p>
        @elseif(! $changeRequest->isContentRequest())
            <p><strong>Page:</strong> {{ $changeRequest->page_title ?: $changeRequest->page_url }}</p>
            <p><strong>Changes:</strong> {{ $changeRequest->items->count() }} item(s)</p>
        @endif
    </div>

    <p class="text-sm text-ink-2 mb-6">
        @if($changeRequest->isAccessRequest())
            Please keep your reference number for your records. Once the request is approved, {{ $changeRequest->access_recipient_name }} will receive a training email — access is granted after they confirm they've completed the training.
        @elseif($changeRequest->isContentRequest())
            Please keep your reference number. A content designer will read your brief and work out what it needs. New content takes time to plan and write, so this usually takes a while — we'll email you when it moves forward.
        @elseif($changeRequest->isBug())
            Please keep your reference number. We'll look into it and email you when we know more. If we need anything else from you, we'll ask.
        @elseif($changeRequest->isIdea())
            Please keep your reference number. We'll consider it alongside our other plans for the site and email you once we've decided whether to go ahead.
        @else
            Please keep your reference number for your records. The marketing team will review your request shortly.
        @endif
    </p>

    <p class="text-sm text-ink-3 mb-6">You can <a href="{{ route('tracking') }}" class="text-primary underline decoration-primary/30 underline-offset-2 hover:decoration-current font-medium">track the status of your request</a> at any time.</p>

    @if($changeRequest->isContentRequest() && ! $changeRequest->isBlogPost())
    {{-- The one moment someone cares that the queue exists. It does not appear
         there until we have written a public title for it, so this promises a
         list to look at, not that theirs is on it yet. --}}
    <p class="text-sm text-ink-3 mb-6">
        Once we've written it up it will appear on our
        <a href="{{ route('suggestions') }}" class="text-primary underline decoration-primary/30 underline-offset-2 hover:decoration-current font-medium">list of content suggestions</a>,
        where you can follow its progress.
    </p>
    @endif

    <a href="{{ route('wizard') }}" class="btn btn-primary">
        Submit another request
    </a>
</div>
@endsection
