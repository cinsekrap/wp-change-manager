@extends('layouts.public')
@section('title', 'Request a website change')

@section('content')
{{-- Shown when a reload brings back a request someone had started. --}}
<div id="draftRestored" class="hidden mb-6 p-4 bg-wait-soft border border-wait/30 rounded-lg flex flex-col sm:flex-row sm:items-center gap-3">
    <p class="flex-1 text-sm text-wait">
        We've kept what you entered earlier.
        <span id="draftFilesNote" class="hidden">Files aren't kept, so attach any you need again.</span>
    </p>
    <button type="button" id="startAgainBtn" class="btn btn-secondary btn-sm self-start sm:self-auto">Start again</button>
</div>

@include('public.partials.wizard.progress-bar')

<form id="wizardForm" class="space-y-6">
    @csrf

    @include('public.partials.wizard.step-1-site')
    @include('public.partials.wizard.step-2-page')
    @include('public.partials.wizard.step-3-changes')
    @include('public.partials.wizard.step-3-brief')
    @include('public.partials.wizard.step-3-blog')
    @include('public.partials.wizard.step-3-issue')
    @include('public.partials.wizard.step-4-where-it-lives')
    @include('public.partials.wizard.step-4-issue-where')
    @include('public.partials.wizard.step-4-questions')
    @include('public.partials.wizard.step-5-details')
    @include('public.partials.wizard.step-6-review')
</form>

@include('public.partials.wizard.loading-overlay')
@include('public.partials.wizard.navigation')
@include('public.partials.wizard.line-item-template')
@endsection

@section('scripts')
@include('public.partials.wizard.wizard-scripts')
@endsection
