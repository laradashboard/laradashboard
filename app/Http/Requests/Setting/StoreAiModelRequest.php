<?php

declare(strict_types=1);

namespace App\Http\Requests\Setting;

use App\Models\Setting;
use App\Services\Ai\AiModelCatalog;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAiModelRequest extends FormRequest
{
    /**
     * Provider model IDs: letters, digits and . _ : / - (e.g. gpt-6-luna, models/gemini-3.6-flash).
     */
    public const MODEL_ID_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9._:\/-]{0,99}$/';

    public function authorize(): bool
    {
        return $this->user()?->can('manage', Setting::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'model' => trim((string) $this->input('model')),
            'label' => trim((string) $this->input('label')),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $catalog = app(AiModelCatalog::class);

        return [
            'provider' => ['required', 'string', Rule::in($catalog->managedProviders())],
            'model' => [
                'required', 'string', 'regex:'.self::MODEL_ID_PATTERN,
                function (string $attribute, mixed $value, Closure $fail) use ($catalog): void {
                    $provider = (string) $this->input('provider');

                    if ($catalog->supports($provider) && $catalog->isKnown($provider, (string) $value)) {
                        $fail(__('This model is already in the list.'));
                    }
                },
            ],
            'label' => ['nullable', 'string', 'max:100'],
            'max_output' => ['nullable', 'integer', 'min:256', 'max:1000000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'model.regex' => __('Use the model ID exactly as the provider documents it, for example gpt-6-luna.'),
        ];
    }
}
