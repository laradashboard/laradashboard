<?php

declare(strict_types=1);

namespace App\Http\Requests\Setting;

use App\Models\Setting;
use App\Services\Ai\AiModelCatalog;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAiModelRequest extends FormRequest
{
    public const ACTIONS = ['hide', 'show', 'retire', 'restore', 'make_default', 'delete'];

    public function authorize(): bool
    {
        return $this->user()?->can('manage', Setting::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $catalog = app(AiModelCatalog::class);

        return [
            'provider' => ['required', 'string', Rule::in($catalog->managedProviders())],
            'action' => ['required', 'string', Rule::in(self::ACTIONS)],
            'model' => [
                'required', 'string',
                function (string $attribute, mixed $value, Closure $fail) use ($catalog): void {
                    $provider = (string) $this->input('provider');
                    $model = (string) $value;

                    if (! $catalog->supports($provider) || ! $catalog->isKnown($provider, $model)) {
                        $fail(__('This model is not in the list.'));

                        return;
                    }

                    $action = (string) $this->input('action');

                    if ($action === 'delete' && ! $catalog->isCustom($provider, $model)) {
                        $fail(__('Built-in models can be hidden but not deleted.'));
                    }

                    if ($action === 'make_default' && ! isset($catalog->options($provider)[$model])) {
                        $fail(__('Show or restore this model before making it the default.'));
                    }

                    // Keep at least one model to pick from.
                    $removesLastOption = in_array($action, ['hide', 'retire', 'delete'], true)
                        && array_keys($catalog->options($provider)) === [$model];

                    if ($removesLastOption) {
                        $fail(__('Keep at least one model available for this provider.'));
                    }
                },
            ],
        ];
    }
}
