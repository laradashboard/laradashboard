{{--
    "Test connection" button for one AI provider. Tests the saved settings.
    @param string $provider  openai | claude | gemini | ollama
--}}
<div class="flex items-center gap-2" data-ai-test-connection="{{ $provider }}">
    <span class="text-xs text-gray-500 dark:text-gray-400" data-ai-test-result role="status" aria-live="polite"></span>
    <button type="button"
        class="inline-flex items-center gap-1 px-2 py-1 text-xs font-medium text-gray-700 bg-white border border-gray-200 rounded-md hover:bg-gray-50 focus-visible:ring-2 focus-visible:ring-primary dark:bg-gray-800 dark:text-gray-200 dark:border-gray-700 dark:hover:bg-gray-700"
        data-ai-test-button
        title="{{ __('Sends a short request with the saved key and model. Save your changes first.') }}"
        onclick="testAiConnection('{{ $provider }}', this)">
        <iconify-icon icon="lucide:plug-zap" width="12" height="12" aria-hidden="true"></iconify-icon>
        {{ __('Test connection') }}
    </button>
</div>
