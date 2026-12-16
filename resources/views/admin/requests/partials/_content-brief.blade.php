{{-- The brief is the whole substance of a content request; without it the content
     designer has nothing to work from. --}}
@if($changeRequest->isContentRequest())
@php $brief = $changeRequest->content_brief ?? []; @endphp
<div class="card card-body mb-6">
    <div class="flex flex-wrap items-start justify-between gap-3 mb-4">
        <h2 class="card-title">{{ $changeRequest->isBlogPost() ? 'The post' : 'The brief' }}</h2>
        <div class="flex flex-wrap items-center gap-3">
            @if($changeRequest->content_type && config("content-types.{$changeRequest->content_type}"))
                @php $type = config("content-types.{$changeRequest->content_type}"); @endphp
                <span class="text-xs text-gray-500 border border-line rounded-full px-3 py-1 whitespace-nowrap">
                    {{ $type['label'] }} — <strong class="font-bold text-gray-700">{{ $type['tag'] }}</strong>
                </span>
            @else
                <span class="text-xs text-gray-500">Job not chosen yet</span>
            @endif
            <a href="{{ route('admin.requests.brief.edit', $changeRequest) }}" class="btn btn-secondary btn-sm">{{ $changeRequest->isBlogPost() ? 'Edit' : 'Edit brief' }}</a>
        </div>
    </div>

    @if($changeRequest->isBlogPost())
    {{-- A blog post arrives finished, with none of the brief's questions asked. --}}
    <dl class="space-y-4">
        <div>
            <dt class="text-xs font-medium text-gray-500 uppercase tracking-wide mb-1">Title</dt>
            <dd class="text-sm text-gray-700">{{ $changeRequest->page_title ?: '—' }}</dd>
        </div>
        <div>
            <dt class="text-xs font-medium text-gray-500 uppercase tracking-wide mb-1">The post</dt>
            <dd class="text-sm text-gray-700 whitespace-pre-wrap">{{ filled($brief['existing_wording'] ?? null) ? $brief['existing_wording'] : 'Sent as a document: see the files below.' }}</dd>
        </div>
        @if($changeRequest->deadline_date)
        <div>
            <dt class="text-xs font-medium text-gray-500 uppercase tracking-wide mb-1">Wanted live by</dt>
            <dd class="text-sm text-gray-700">{{ $changeRequest->deadline_date->format('j M Y') }}@if($changeRequest->deadline_reason) <span class="block text-gray-500 mt-1">{{ $changeRequest->deadline_reason }}</span>@endif</dd>
        </div>
        @endif
    </dl>
    @else
    <dl class="space-y-4">
        <div>
            <dt class="text-xs font-medium text-gray-500 uppercase tracking-wide mb-1">What it's trying to achieve</dt>
            <dd class="text-sm text-gray-700 whitespace-pre-wrap">{{ $brief['achieve'] ?? '—' }}</dd>
        </div>
        <div>
            <dt class="text-xs font-medium text-gray-500 uppercase tracking-wide mb-1">Who it's for</dt>
            <dd class="text-sm text-gray-700">
                @php $audiences = config('content-audiences'); @endphp
                {{ collect($brief['audience'] ?? [])->map(fn ($a) => $audiences[$a] ?? $a)->join(', ') ?: '—' }}
            </dd>
        </div>
        <div>
            <dt class="text-xs font-medium text-gray-500 uppercase tracking-wide mb-1">What they should know or do</dt>
            <dd class="text-sm text-gray-700 whitespace-pre-wrap">{{ $brief['know_or_do'] ?? '—' }}</dd>
        </div>
        @if(!empty($brief['measure']))
        <div>
            <dt class="text-xs font-medium text-gray-500 uppercase tracking-wide mb-1">How we'll know it worked</dt>
            <dd class="text-sm text-gray-700">{{ $brief['measure'] }}</dd>
        </div>
        @endif
        <div>
            <dt class="text-xs font-medium text-gray-500 uppercase tracking-wide mb-1">Does something like this already exist?</dt>
            <dd class="text-sm text-gray-700">
                {{ ['yes' => 'Yes, something similar', 'no' => 'No', 'not_sure' => 'Not sure'][$brief['already_exists'] ?? ''] ?? '—' }}
                @if(!empty($brief['already_exists_detail']))
                    <span class="block text-gray-500 mt-1">{{ $brief['already_exists_detail'] }}</span>
                @endif
            </dd>
        </div>
        @if(!empty($brief['existing_wording']))
        <div>
            <dt class="text-xs font-medium text-gray-500 uppercase tracking-wide mb-1">Existing wording to work from</dt>
            <dd class="text-sm text-gray-700 whitespace-pre-wrap">{{ $brief['existing_wording'] }}</dd>
        </div>
        @endif
    </dl>
    @endif

    @if($changeRequest->watchers->isNotEmpty())
    <div class="mt-6 pt-5 border-t border-line-soft">
        <h3 class="text-sm font-semibold text-gray-700 mb-1">Following this suggestion</h3>
        <p class="text-xs text-gray-500 mb-3">People who asked to be told when it moves. Only confirmed addresses are emailed.</p>
        <ul class="space-y-2">
            @foreach($changeRequest->watchers as $watcher)
                <li class="flex items-center justify-between p-2 border border-line rounded-xl">
                    <span class="text-sm text-gray-700">{{ $watcher->email }}</span>
                    <span class="flex items-center gap-3">
                        <span class="text-xs {{ $watcher->confirmed_at ? 'text-gray-500' : 'text-you' }}">
                            {{ $watcher->confirmed_at ? 'confirmed' : 'not confirmed — not emailed' }}
                        </span>
                        <form method="POST" action="{{ route('admin.requests.watcher.remove', [$changeRequest, $watcher]) }}"
                              data-confirm="Remove {{ $watcher->email }} from this suggestion?">
                            @csrf @method('DELETE')
                            <button type="submit" class="text-xs text-urgent hover:underline">Remove</button>
                        </form>
                    </span>
                </li>
            @endforeach
        </ul>
    </div>
    @endif

    {{-- The only title safe to publish: written here, not taken from the requester. --}}
    <form method="POST" action="{{ route('admin.requests.public-title', $changeRequest) }}" class="mt-6 pt-5 border-t border-line-soft">
        @csrf @method('PATCH')
        <label for="publicTitle" class="field-label">Public title</label>
        <p class="field-help">
            Shown on the public suggestions list and used by the duplicate check. Until you set one, this suggestion does not appear publicly at all.
        </p>
        <div class="flex flex-wrap gap-2">
            <input type="text" name="public_title" id="publicTitle" maxlength="255"
                value="{{ old('public_title', $changeRequest->public_title) }}"
                placeholder="e.g. What happens at your first appointment"
                class="field-input flex-1 min-w-64">
            <button type="submit" class="btn btn-primary">Save</button>
        </div>
        @error('public_title') <p class="field-error">{{ $message }}</p> @enderror
    </form>
</div>
@endif
