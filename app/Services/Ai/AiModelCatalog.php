<?php

declare(strict_types=1);

namespace App\Services\Ai;

use Illuminate\Support\Facades\Log;

/**
 * Single source of truth for AI providers and their models.
 *
 * Reads the per-provider "model", "models" and "retired" keys in config/ai.php, the admin's
 * changes from Settings → AI Models (AiModelCatalogOverrides) and the saved choice in settings
 * (ai_<provider>_model). Every place that needs a model ID (the service, the command processor,
 * the settings screens, site health) asks here.
 */
class AiModelCatalog
{
    /**
     * Provider key used in settings => key used in config/ai.php.
     */
    private const CONFIG_KEYS = [
        'openai' => 'openai',
        'claude' => 'anthropic',
        'gemini' => 'gemini',
        'ollama' => 'ollama',
    ];

    private const LABELS = [
        'openai' => 'OpenAI',
        'claude' => 'Claude (Anthropic)',
        'gemini' => 'Gemini (Google)',
        'ollama' => 'Ollama (Local)',
    ];

    /**
     * Retired models already reported in this process, so the log isn't flooded.
     *
     * @var array<string, true>
     */
    private static array $warned = [];

    public function __construct(private readonly AiModelCatalogOverrides $overrides)
    {
    }

    /**
     * @return list<string>
     */
    public function providers(): array
    {
        return array_keys(self::CONFIG_KEYS);
    }

    public function supports(?string $provider): bool
    {
        return $provider !== null && isset(self::CONFIG_KEYS[$provider]);
    }

    public function label(string $provider): string
    {
        return self::LABELS[$provider] ?? $provider;
    }

    /**
     * Providers whose model list admins manage. Ollama models are local, so they're typed in.
     *
     * @return list<string>
     */
    public function managedProviders(): array
    {
        return array_values(array_filter(
            $this->providers(),
            fn (string $provider): bool => (array) config($this->configKey($provider).'.models', []) !== []
        ));
    }

    /**
     * Every known model with its state, for the AI Models screen: shipped models first, then
     * the ones the admin added.
     *
     * @return array<string, array{label: string, hint: ?string, max_output: ?int, custom: bool, hidden: bool, retired: bool}>
     */
    public function models(string $provider): array
    {
        $overrides = $this->overrides->forProvider($provider);
        $models = [];

        foreach ((array) config($this->configKey($provider).'.models', []) as $id => $model) {
            $models[(string) $id] = [
                'label' => (string) ($model['label'] ?? $id),
                'hint' => isset($model['hint']) ? (string) $model['hint'] : null,
                'max_output' => isset($model['max_output']) ? (int) $model['max_output'] : null,
                'custom' => false,
            ];
        }

        foreach ($overrides['custom'] as $id => $model) {
            $models[(string) $id] ??= [
                'label' => (string) ($model['label'] ?? $id),
                'hint' => null,
                'max_output' => isset($model['max_output']) ? (int) $model['max_output'] : null,
                'custom' => true,
            ];
        }

        foreach ($models as $id => $model) {
            $models[$id]['hidden'] = in_array($id, $overrides['hidden'], true);
            $models[$id]['retired'] = $this->isRetired($provider, $id);
        }

        return $models;
    }

    /**
     * Models offered in the model pickers: known, not hidden and not retired.
     *
     * @return array<string, array{label: string, hint: ?string, max_output: ?int, custom: bool, hidden: bool, retired: bool}>
     */
    public function options(string $provider): array
    {
        return array_filter(
            $this->models($provider),
            fn (array $model): bool => ! $model['hidden'] && ! $model['retired']
        );
    }

    /**
     * Models config/ai.php ships as retired (the admin can't un-retire these, only turn off the swap).
     *
     * @return list<string>
     */
    public function shippedRetired(string $provider): array
    {
        return array_values((array) config($this->configKey($provider).'.retired', []));
    }

    public function isKnown(string $provider, string $model): bool
    {
        return isset($this->models($provider)[$model]);
    }

    public function isCustom(string $provider, string $model): bool
    {
        return $this->models($provider)[$model]['custom'] ?? false;
    }

    /**
     * The admin's default when it's offered, else the configured default unless it's retired or
     * hidden (e.g. an old GEMINI_MODEL=gemini-1.5-flash left in .env), else the first offered model.
     */
    public function defaultModel(string $provider): string
    {
        $options = $this->options($provider);
        $chosen = $this->overrides->forProvider($provider)['default'];

        if ($chosen !== null && isset($options[$chosen])) {
            return $chosen;
        }

        $configured = trim((string) config($this->configKey($provider).'.model', ''));
        $hidden = $this->models($provider)[$configured]['hidden'] ?? false;

        if ($configured !== '' && ! $hidden && ! $this->isRetired($provider, $configured)) {
            return $configured;
        }

        return (string) (array_key_first($options) ?? $configured);
    }

    /**
     * The model the admin saved in settings, as stored (may be retired or empty).
     */
    public function savedModel(string $provider): ?string
    {
        $saved = config("settings.ai_{$provider}_model");

        return is_string($saved) && trim($saved) !== '' ? trim($saved) : null;
    }

    public function isRetired(string $provider, string $model): bool
    {
        return in_array($model, $this->shippedRetired($provider), true)
            || in_array($model, $this->overrides->forProvider($provider)['retired'], true);
    }

    /**
     * True when the admin's saved model is one the provider no longer serves.
     */
    public function savedModelIsRetired(string $provider): bool
    {
        $saved = $this->savedModel($provider);

        return $saved !== null && $this->isRetired($provider, $saved);
    }

    /**
     * The model to call: the saved choice, else the default. A retired saved model
     * resolves to the default and logs one warning per process.
     */
    public function resolve(string $provider): string
    {
        $saved = $this->savedModel($provider);

        if ($saved === null) {
            return $this->defaultModel($provider);
        }

        if ($this->isRetired($provider, $saved) && $this->replacesRetiredModels()) {
            $default = $this->defaultModel($provider);

            if (! isset(self::$warned["{$provider}:{$saved}"])) {
                self::$warned["{$provider}:{$saved}"] = true;
                Log::warning('Saved AI model is retired, using the provider default instead', [
                    'provider' => $provider,
                    'saved_model' => $saved,
                    'used_model' => $default,
                ]);
            }

            return $default;
        }

        return $saved;
    }

    /**
     * Admins can turn off the automatic swap (Settings → AI Models) to keep calling a model
     * the catalog lists as retired, e.g. when their provider or proxy still serves it.
     */
    public function replacesRetiredModels(): bool
    {
        $value = config('settings.'.AiModelCatalogOverrides::AUTO_SWAP_SETTING_KEY);

        // Not saved yet means on.
        return $value === null || $value === '' || filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    public function maxOutputTokens(string $provider, string $model): ?int
    {
        $max = $this->models($provider)[$model]['max_output'] ?? null;

        return is_int($max) ? $max : null;
    }

    private function configKey(string $provider): string
    {
        return 'ai.'.(self::CONFIG_KEYS[$provider] ?? $provider);
    }
}
