{{--
    Model picker for one AI provider, built from config/ai.php via AiModelCatalog.
    @param string $provider  openai | claude | gemini
--}}
@php
    $aiCatalog = app(\App\Services\Ai\AiModelCatalog::class);
    $modelOptions = $aiCatalog->options($provider);
    $savedModel = $aiCatalog->savedModel($provider);
    $savedIsRetired = $aiCatalog->savedModelIsRetired($provider);
    $selectedModel = $aiCatalog->resolve($provider);
    // Keep a custom model the admin saved (not in the list and not retired) so saving the form doesn't drop it.
    $keepsRetired = $savedIsRetired && ! $aiCatalog->replacesRetiredModels();
    $customModel = $savedModel !== null && (! $savedIsRetired || $keepsRetired) && ! isset($modelOptions[$savedModel]) ? $savedModel : null;
@endphp
<div class="flex items-center justify-between">
    <label for="ai_{{ $provider }}_model" class="form-label text-sm">
        {{ __('Model') }}
    </label>
    <a href="{{ route('admin.settings.ai-models.index') }}#ai-models-{{ $provider }}" class="text-xs text-primary hover:underline">
        {{ __('Manage models') }}
    </a>
</div>
<select name="ai_{{ $provider }}_model" id="ai_{{ $provider }}_model" class="form-control text-sm">
    @foreach ($modelOptions as $modelId => $modelOption)
        <option value="{{ $modelId }}" @selected($selectedModel === $modelId)>
            {{ $modelOption['label'] }}@isset($modelOption['hint']) ({{ __($modelOption['hint']) }})@endisset
        </option>
    @endforeach
    @if ($customModel)
        <option value="{{ $customModel }}" selected>{{ $customModel }} ({{ $keepsRetired ? __('Retired') : __('Custom') }})</option>
    @endif
</select>
@if ($savedIsRetired)
    <p class="mt-1.5 text-xs text-amber-700 dark:text-amber-400" role="status">
        <iconify-icon icon="lucide:alert-triangle" width="12" height="12" aria-hidden="true"></iconify-icon>
        @if ($aiCatalog->replacesRetiredModels())
            {{ __(':saved is no longer offered by the provider, so :model is used instead. Save to keep this choice.', ['saved' => $savedModel, 'model' => $selectedModel]) }}
        @else
            {{ __(':saved is marked retired but is still used, because automatic replacement is off in AI Models. Calls fail if the provider no longer serves it.', ['saved' => $savedModel]) }}
        @endif
    </p>
@endif
