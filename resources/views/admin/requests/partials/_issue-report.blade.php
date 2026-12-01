{{-- A bug report or idea: what the person told us, in the order they told it. --}}
@php
    $d = fn (string $key) => $changeRequest->issueDetail($key);
    $label = fn (string $group, ?string $key) => $key ? config("issues.{$group}.{$key}", $key) : null;
    $pageUrl = $changeRequest->issuePageUrl();
    $rows = $changeRequest->isBug()
        ? [
            'What happened' => $d('what_happened'),
            'What should have happened' => $d('expected'),
            'How often' => $label('frequency', $d('frequency')),
            'Who it affects' => $label('affects', $d('affects')),
            'Seen on' => collect([$label('device', $d('device')), $d('browser')])->filter()->join(', ') ?: null,
            'Error message' => $d('error_message'),
        ]
        : [
            'The problem it solves' => $d('problem'),
            'Who would use it' => collect($d('audience') ?? [])->map(fn ($a) => $label('audience', $a))->join(', ') ?: null,
            'How people manage now' => $d('workaround'),
            "What's driving it" => $d('driver'),
            'An example' => $d('example_url'),
        ];
@endphp
<div class="card card-body">
    <h2 class="card-title mb-4">{{ $changeRequest->isBug() ? 'The bug' : 'The idea' }}</h2>
    <dl class="space-y-4 text-sm">
        <div>
            <dt class="text-gray-500">Where</dt>
            <dd class="mt-0.5 text-gray-900 break-words">
                @if($pageUrl)
                    @if($href = \App\Support\SafeUrl::for($pageUrl))
                        <a href="{{ $href }}" target="_blank" rel="noopener" class="text-primary hover:underline">{{ $pageUrl }}</a>
                    @else
                        {{ $pageUrl }}
                    @endif
                @else
                    Across the whole site
                @endif
            </dd>
        </div>
        @foreach($rows as $title => $value)
            @if(filled($value))
            <div>
                <dt class="text-gray-500">{{ $title }}</dt>
                @if($title === 'An example' && ($href = \App\Support\SafeUrl::for($value)))
                    <dd class="mt-0.5 break-words"><a href="{{ $href }}" target="_blank" rel="noopener" class="text-primary hover:underline">{{ $value }}</a></dd>
                @else
                    <dd class="mt-0.5 text-gray-900 whitespace-pre-line break-words">{{ $value }}</dd>
                @endif
            </div>
            @endif
        @endforeach
    </dl>
</div>
