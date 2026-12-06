<?php

return [

    /*
    |--------------------------------------------------------------------------
    | AI Provider Configuration
    |--------------------------------------------------------------------------
    |
    | Configure the API keys for AI providers. These values will be used as
    | fallbacks when no API key is configured in the admin settings.
    |
    | Each provider also lists the models shown in Settings → Integrations
    | ("models", with an optional max output token count) and model IDs the
    | provider no longer serves ("retired"). A saved retired model is replaced
    | by the provider default at runtime, so sites keep working after a
    | provider retires a model. App\Services\Ai\AiModelCatalog reads this.
    |
    */

    'openai' => [
        'api_key' => env('OPENAI_API_KEY'),
        'model' => env('OPENAI_MODEL', 'gpt-6-luna'),
        // Image generation model. DALL-E 3 was retired from the API on 2026-05-12.
        'image_model' => env('OPENAI_IMAGE_MODEL', 'gpt-image-2.5-flare'),
        'models' => [
            'gpt-6-luna' => ['label' => 'GPT-6 Luna', 'hint' => 'Fast & Affordable'],
            'gpt-6-sol' => ['label' => 'GPT-6 Sol', 'hint' => 'Most Capable'],
        ],
        'retired' => ['gpt-4o', 'gpt-4o-mini', 'gpt-4-turbo', 'gpt-4', 'gpt-3.5-turbo'],
    ],

    'anthropic' => [
        'api_key' => env('ANTHROPIC_API_KEY'),
        'model' => env('ANTHROPIC_MODEL', 'claude-opus-5-5'),
        'models' => [
            'claude-opus-5-5' => ['label' => 'Claude Opus 5.5', 'hint' => 'Most Capable', 'max_output' => 128000],
            'claude-sonnet-5-5' => ['label' => 'Claude Sonnet 5.5', 'hint' => 'Balanced', 'max_output' => 128000],
            'claude-haiku-5-5' => ['label' => 'Claude Haiku 5.5', 'hint' => 'Fast & Affordable', 'max_output' => 128000],
        ],
        'retired' => [
            'claude-3-haiku-20240307',
            'claude-3-opus-20240229',
            'claude-3-sonnet-20240229',
            'claude-3-5-sonnet-20240620',
            'claude-3-5-sonnet-20241022',
            'claude-3-5-haiku-20241022',
            'claude-3-7-sonnet-20250219',
        ],
    ],

    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-3.6-flash'),
        'models' => [
            'gemini-3.6-flash' => ['label' => 'Gemini 3.6 Flash', 'hint' => 'Recommended'],
            'gemini-3.1-pro-preview' => ['label' => 'Gemini 3.1 Pro (preview)', 'hint' => 'Most Capable'],
        ],
        'retired' => [
            'gemini-2.0-flash',
            'gemini-2.0-flash-lite',
            'gemini-1.5-flash',
            'gemini-1.5-pro',
            'gemini-1.5-flash-8b',
            'gemini-1.5-pro-latest',
            'gemini-1.5-flash-latest',
            'gemini-1.5-flash-8b-latest',
        ],
    ],

    'ollama' => [
        'base_url' => env('OLLAMA_BASE_URL', 'http://localhost:11434'),
        'model' => env('OLLAMA_MODEL', 'llama3.2'),
        // Ollama usually runs on localhost or the private network. Set to false when it is
        // hosted publicly, so the base URL can't point at internal services.
        'allow_private_network' => (bool) env('OLLAMA_ALLOW_PRIVATE_NETWORK', true),
    ],

];
