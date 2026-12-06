{{--
    Settings → AI Models: the model list per provider. Built-in models come from config/ai.php;
    the admin's changes are stored on top (AiModelCatalogOverrides) and can be reset per provider.
--}}
<x-layouts.backend-layout :breadcrumbs="$breadcrumbs">
    <div class="space-y-6">
        @if ($errors->any())
            <div class="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-700 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300" role="alert">
                <ul class="list-disc space-y-1 pl-5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <x-card>
            <x-slot name="header">
                <div class="flex items-center gap-2">
                    <iconify-icon icon="lucide:sparkles" width="20" height="20" class="text-primary"></iconify-icon>
                    {{ __('AI Models') }}
                </div>
            </x-slot>

            <div class="space-y-4">
                <p class="text-sm text-gray-600 dark:text-gray-400">
                    {{ __('Choose which models appear in the Model pickers on Settings → Integrations. Add a model as soon as a provider releases it, hide ones you don\'t use, and mark models the provider no longer serves as retired.') }}
                </p>

                <form method="POST" action="{{ route('admin.settings.ai-models.auto-swap') }}" class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-gray-200 p-4 dark:border-gray-700">
                    @csrf
                    <div>
                        <p class="text-sm font-medium text-gray-800 dark:text-gray-200">{{ __('Replace retired models automatically') }}</p>
                        <p class="text-xs text-gray-500 dark:text-gray-400">
                            {{ $catalog->replacesRetiredModels()
                                ? __('On: if a saved model is retired, the provider default is used instead, so AI keeps working.')
                                : __('Off: saved models are called as they are, even when marked retired. Calls fail if the provider no longer serves them.') }}
                        </p>
                    </div>
                    <input type="hidden" name="enabled" value="{{ $catalog->replacesRetiredModels() ? '0' : '1' }}">
                    <button type="submit" class="btn {{ $catalog->replacesRetiredModels() ? 'btn-default' : 'btn-primary' }} btn-sm">
                        {{ $catalog->replacesRetiredModels() ? __('Turn off') : __('Turn on') }}
                    </button>
                </form>
            </div>
        </x-card>

        @foreach ($providers as $provider)
            @php
                $models = $catalog->models($provider);
                $defaultModel = $catalog->defaultModel($provider);
                $shippedRetired = $catalog->shippedRetired($provider);
            @endphp
            <x-card id="ai-models-{{ $provider }}">
                <x-slot name="header">
                    <div class="flex w-full flex-wrap items-center justify-between gap-2">
                        <span>{{ $catalog->label($provider) }}</span>
                        <form method="POST" action="{{ route('admin.settings.ai-models.reset') }}">
                            @csrf
                            <input type="hidden" name="provider" value="{{ $provider }}">
                            <button type="submit" class="text-xs font-normal text-gray-500 underline hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200">
                                {{ __('Reset to built-in list') }}
                            </button>
                        </form>
                    </div>
                </x-slot>

                <div class="overflow-x-auto">
                    <table class="table">
                        <thead class="table-thead">
                            <tr class="table-tr">
                                <th class="table-thead-th">{{ __('Model') }}</th>
                                <th class="table-thead-th">{{ __('Status') }}</th>
                                <th class="table-thead-th">{{ __('Max output') }}</th>
                                <th class="table-thead-th table-thead-th-last">{{ __('Actions') }}</th>
                            </tr>
                        </thead>
                        <tbody class="table-tbody">
                            @foreach ($models as $modelId => $model)
                                <tr class="table-tr">
                                    <td class="table-td">
                                        <p class="text-sm font-medium text-gray-800 dark:text-gray-200">
                                            {{ $model['label'] }}@if ($model['hint']) <span class="text-xs font-normal text-gray-500">({{ __($model['hint']) }})</span>@endif
                                        </p>
                                        <code class="text-xs text-gray-500 dark:text-gray-400">{{ $modelId }}</code>
                                    </td>
                                    <td class="table-td">
                                        <div class="flex flex-wrap gap-1">
                                            @if ($modelId === $defaultModel)
                                                <span class="badge badge-success">{{ __('Default') }}</span>
                                            @endif
                                            @if ($model['retired'])
                                                <span class="badge badge-warning">{{ __('Retired') }}</span>
                                            @elseif ($model['hidden'])
                                                <span class="badge badge-secondary">{{ __('Hidden') }}</span>
                                            @else
                                                <span class="badge badge-info">{{ __('Offered') }}</span>
                                            @endif
                                            <span class="badge">{{ $model['custom'] ? __('Added by you') : __('Built-in') }}</span>
                                        </div>
                                    </td>
                                    <td class="table-td text-sm text-gray-600 dark:text-gray-400">
                                        {{ $model['max_output'] ? number_format($model['max_output']) : '—' }}
                                    </td>
                                    <td class="table-td">
                                        @php
                                            $actions = [];
                                            if (! $model['hidden'] && ! $model['retired'] && $modelId !== $defaultModel) {
                                                $actions['make_default'] = __('Make default');
                                            }
                                            $actions[$model['hidden'] ? 'show' : 'hide'] = $model['hidden'] ? __('Show') : __('Hide');
                                            if (! in_array($modelId, $shippedRetired, true)) {
                                                $actions[$model['retired'] ? 'restore' : 'retire'] = $model['retired'] ? __('Not retired') : __('Mark retired');
                                            }
                                            if ($model['custom']) {
                                                $actions['delete'] = __('Delete');
                                            }
                                        @endphp
                                        <div class="flex flex-wrap gap-2">
                                            @foreach ($actions as $action => $actionLabel)
                                                <form method="POST" action="{{ route('admin.settings.ai-models.update') }}">
                                                    @csrf
                                                    @method('PATCH')
                                                    <input type="hidden" name="provider" value="{{ $provider }}">
                                                    <input type="hidden" name="model" value="{{ $modelId }}">
                                                    <input type="hidden" name="action" value="{{ $action }}">
                                                    <button type="submit" class="btn btn-sm {{ $action === 'delete' ? 'btn-danger' : 'btn-default' }}">
                                                        {{ $actionLabel }}
                                                    </button>
                                                </form>
                                            @endforeach
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($shippedRetired !== [])
                    <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">
                        {{ __('Always treated as retired: :models', ['models' => implode(', ', $shippedRetired)]) }}
                    </p>
                @endif

                <form method="POST" action="{{ route('admin.settings.ai-models.store') }}" class="mt-4 grid grid-cols-1 gap-3 border-t border-gray-200 pt-4 md:grid-cols-4 md:items-end dark:border-gray-700">
                    @csrf
                    <input type="hidden" name="provider" value="{{ $provider }}">
                    <div>
                        <label for="ai_model_{{ $provider }}_id" class="form-label text-sm">{{ __('Model ID') }}</label>
                        <input type="text" id="ai_model_{{ $provider }}_id" name="model" required maxlength="100" class="form-control text-sm" placeholder="{{ array_key_first($models) }}" value="{{ old('provider') === $provider ? old('model') : '' }}">
                    </div>
                    <div>
                        <label for="ai_model_{{ $provider }}_label" class="form-label text-sm">{{ __('Label (optional)') }}</label>
                        <input type="text" id="ai_model_{{ $provider }}_label" name="label" maxlength="100" class="form-control text-sm" value="{{ old('provider') === $provider ? old('label') : '' }}">
                    </div>
                    <div>
                        <label for="ai_model_{{ $provider }}_max" class="form-label text-sm">{{ __('Max output tokens (optional)') }}</label>
                        <input type="number" id="ai_model_{{ $provider }}_max" name="max_output" min="256" max="1000000" class="form-control text-sm" value="{{ old('provider') === $provider ? old('max_output') : '' }}">
                    </div>
                    <div>
                        <button type="submit" class="btn btn-primary w-full">
                            <iconify-icon icon="lucide:plus" width="16" height="16"></iconify-icon>
                            {{ __('Add model') }}
                        </button>
                    </div>
                </form>
            </x-card>
        @endforeach
    </div>
</x-layouts.backend-layout>
