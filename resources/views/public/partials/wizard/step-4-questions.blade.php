{{-- Step 4: Check questions --}}
<div class="card card-body wizard-step hidden" data-step="4" data-panel="questions">
    <h2 class="text-[22px] font-[680] tracking-[-0.015em] text-ink mb-2">Before you submit</h2>
    <p class="text-sm text-ink-3 mb-4">Please answer the following questions.</p>

    <div class="mb-6 p-4 bg-sunk rounded-lg">
        <p id="hasDeadlineLabel" class="text-sm font-medium text-ink-2 mb-2">Is this needed by a specific date? <span class="text-urgent">*</span></p>
        <div id="hasDeadlineGroup" class="flex space-x-4 mb-3" role="radiogroup" aria-labelledby="hasDeadlineLabel">
            <label class="flex items-center space-x-2 cursor-pointer">
                <input type="radio" name="has_deadline" value="yes" id="hasDeadlineYes" class="h-4 w-4 text-primary border-line">
                <span class="text-sm text-ink-2">Yes</span>
            </label>
            <label class="flex items-center space-x-2 cursor-pointer">
                <input type="radio" name="has_deadline" value="no" id="hasDeadlineNo" class="h-4 w-4 text-primary border-line">
                <span class="text-sm text-ink-2">No</span>
            </label>
        </div>
        <div id="deadlineFields" class="hidden space-y-3">
            <div>
                <label for="deadlineDate" class="block text-xs font-medium text-ink-3 mb-1">When is this needed by?</label>
                <input type="date" id="deadlineDate" min="{{ now()->addDay()->format('Y-m-d') }}" class="field-input">
                <p class="mt-1 text-xs text-ink-3">Must be at least 1 day from today.</p>
            </div>
            <div>
                <label for="deadlineReason" class="block text-xs font-medium text-ink-3 mb-1">Why is this date important?</label>
                <input type="text" id="deadlineReason" placeholder="e.g. Service launch, event date, campaign go-live..."
                    class="field-input">
            </div>
        </div>
    </div>

    <div id="checkQuestions" class="space-y-6">
        @foreach($questions as $question)
        {{-- Every active question is on the page; the script shows the ones for the chosen lane. --}}
        <div class="question-group" data-question-id="{{ $question->id }}" data-required="{{ $question->is_required ? '1' : '0' }}" data-applies-to="{{ $question->applies_to ?? 'change' }}">
            <p class="text-sm font-medium text-ink-2 mb-2" id="check-q-label-{{ $question->id }}">
                <span class="question-text">{{ $question->question_text }}</span>
                @if($question->is_required) <span class="text-urgent" aria-hidden="true">*</span> @endif
            </p>
            <div class="question-options space-y-2" role="radiogroup" aria-labelledby="check-q-label-{{ $question->id }}">
                @foreach($question->options as $option)
                @php $optLabel = is_array($option) ? $option['label'] : $option; @endphp
                @php $optPass = is_array($option) ? (!empty($option['pass']) ? '1' : '0') : '0'; @endphp
                <label class="flex items-center space-x-2 cursor-pointer">
                    <input type="radio" name="check_q_{{ $question->id }}" value="{{ $optLabel }}" data-pass="{{ $optPass }}"
                        class="h-4 w-4 text-primary border-line">
                    <span class="text-sm text-ink-2">{{ $optLabel }}</span>
                </label>
                @endforeach
            </div>
            {{-- Shown when an answer that doesn't pass is chosen: it stops the request
                 going straight to approval, and the requester should know. --}}
            <p class="check-note hidden mt-2 text-sm text-you bg-you-soft border border-you/30 rounded-lg px-3 py-2" aria-live="polite"></p>
        </div>
        @endforeach
    </div>
</div>
