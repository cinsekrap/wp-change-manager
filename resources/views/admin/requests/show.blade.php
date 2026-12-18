@extends('layouts.admin')
@section('title', $changeRequest->reference)

@section('content')
@include('admin.requests.partials._header')

@include('admin.requests.partials._alerts')

@include('admin.requests.partials._facts')

@include('admin.requests.partials._status-notes')

@php
    // A brief belongs to content. Change and access requests get two tabs, not an
    // empty third one.
    $tabs = $changeRequest->isContentRequest()
        ? ['work' => 'The work', 'brief' => $changeRequest->isBlogPost() ? 'The post' : 'Brief', 'history' => 'History']
        : ['work' => $changeRequest->request_type === 'change' ? 'The changes' : 'The work', 'history' => 'History'];

    // A count of notes and questions, so a colleague's note gets noticed.
    $noteCount = $changeRequest->notes->filter->isConversation()->count();
    if ($noteCount) {
        $tabs['history'] = 'History <span class="seg-count">'.$noteCount.'</span>';
    }
@endphp

<div class="grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_360px] gap-7 items-start">
    <div class="min-w-0">
        <x-admin.tabs :tabs="$tabs">
            <div data-tab-panel="work" class="space-y-5">
                @if($changeRequest->isAccessRequest())
                    @include('admin.requests.partials._summary-card-access')
                @else
                    @include('admin.requests.partials._content-draft')

                    @if($changeRequest->isIssue())
                        @include('admin.requests.partials._issue-report')
                        @include('admin.requests.partials._brief-files', [
                            'filesTitle' => 'Screenshots and files',
                            'filesHelp' => 'What the requester sent with the report.',
                        ])
                        @include('admin.requests.partials._check-answers')
                    @elseif(!$changeRequest->isContentRequest())
                        @include('admin.requests.partials._items')
                        @include('admin.requests.partials._check-answers')
                    @endif
                @endif

                @include('admin.requests.partials._add-note')
            </div>

            @if($changeRequest->isContentRequest())
                <div data-tab-panel="brief" class="space-y-5" hidden>
                    @include('admin.requests.partials._content-brief')
                    @include('admin.requests.partials._brief-files')
                    @include('admin.requests.partials._check-answers')
                </div>
            @endif

            <div data-tab-panel="history" class="space-y-5" hidden>
                @include('admin.requests.partials._activity')

                @include('admin.requests.partials._audit-trail')

                @unless($changeRequest->isAccessRequest())
                    @include('admin.requests.partials._sidebar-page-history')
                @endunless
            </div>
        </x-admin.tabs>
    </div>

    {{-- The people on it, its approvals, and the facts that don't change. --}}
    <aside class="space-y-4">
        @include('admin.requests.partials._sidebar-people')

        @if($changeRequest->isAcrossGroup())
            @include('admin.requests.partials._group-websites')
        @endif

        @if($changeRequest->isAccessRequest())
            @include('admin.requests.partials._sidebar-training')
        @endif

        {{-- Bugs and ideas are never approved one by one. --}}
        @unless($changeRequest->isIssue())
            @include('admin.requests.partials._sidebar-approvals')
        @endunless

        @include('admin.requests.partials._sidebar-details')
    </aside>
</div>
@endsection
