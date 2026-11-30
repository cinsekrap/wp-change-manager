{{-- Line item template --}}
<template id="lineItemTemplate">
    <div class="line-item border-2 border-gray-200 rounded-lg p-4" data-item-id="">
        <div class="flex justify-between items-start mb-3">
            <span class="text-sm font-medium text-gray-500 item-number">Change #1</span>
            <button type="button" class="remove-item text-red-500 hover:text-red-700 hover:bg-red-50 text-sm px-2 py-1 rounded transition-colors">&times; Remove</button>
        </div>
        <div class="space-y-3">
            <div>
                <p class="action-type-label block text-xs font-medium text-gray-500 mb-1">Action type <span class="text-red-500">*</span></p>
                <div class="action-type-group flex space-x-4" role="radiogroup">
                    <label class="flex items-center space-x-1 cursor-pointer">
                        <input type="radio" name="" value="add" class="action-type h-4 w-4 text-primary border-gray-300">
                        <span class="text-sm">Add</span>
                    </label>
                    <label class="flex items-center space-x-1 cursor-pointer">
                        <input type="radio" name="" value="change" class="action-type h-4 w-4 text-primary border-gray-300">
                        <span class="text-sm">Change</span>
                    </label>
                    <label class="flex items-center space-x-1 cursor-pointer">
                        <input type="radio" name="" value="delete" class="action-type h-4 w-4 text-primary border-gray-300">
                        <span class="text-sm">Delete</span>
                    </label>
                </div>
            </div>
            <div class="content-area-container">
                <label class="block text-xs font-medium text-gray-500 mb-1">Content area <span class="text-gray-500 font-normal">(optional)</span></label>
            </div>
            {{-- Current content (changes only) --}}
            <div class="item-current-container hidden">
                {{-- Neutral until it's actually wrong: a red box here read as an error before anyone had typed. --}}
                <div class="flex flex-wrap items-baseline justify-between gap-x-3 mb-1">
                    <label class="block text-xs font-medium text-gray-500">Current content <span class="text-red-500">*</span></label>
                    {{-- So the wording can be copied from the live page rather than retyped. --}}
                    <a href="#" target="_blank" rel="noopener noreferrer" class="open-page-link hidden text-xs text-primary underline decoration-primary/30 underline-offset-2 hover:decoration-current">Open this page in a new tab</a>
                </div>
                <textarea class="field-input item-current"
                    rows="3" placeholder="Paste exactly what's on the page now, so we can see what changes..."></textarea>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-500 mb-1">
                    <span class="item-description-label">Description</span> <span class="text-red-500">*</span>
                    <button type="button" class="reset-to-current hidden ml-2 text-xs font-normal text-primary underline decoration-primary/30 underline-offset-2 hover:decoration-current">reset to current</button>
                </label>
                <textarea class="field-input item-description"
                    rows="3" placeholder="Describe the change you need in detail..."></textarea>
            </div>
            {{-- Live diff preview (changes only) --}}
            <div class="diff-preview-container hidden">
                <p class="block text-xs font-medium text-gray-500 mb-1">Preview of your changes</p>
                <div class="diff-preview text-sm text-gray-800 whitespace-pre-wrap leading-relaxed p-3 bg-gray-50 border border-gray-200 rounded-lg min-h-[2.5rem]"></div>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-500 mb-1">Attachments <span class="text-gray-500 font-normal">(max 5 files, 128MB each)</span></label>
                <input type="file" class="file-input text-sm file:mr-4 file:py-2 file:px-4 file:rounded-md file:border-0 file:text-sm file:font-medium file:bg-primary/10 file:text-primary hover:file:bg-primary/20 cursor-pointer" multiple accept=".jpg,.jpeg,.png,.gif,.pdf,.doc,.docx,.xls,.xlsx,.pptx,.mp4,.mov,.webm,.avi">
                <div class="file-list mt-2 space-y-1" aria-live="polite"></div>
            </div>
        </div>
    </div>
</template>
