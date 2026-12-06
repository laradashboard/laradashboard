<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Services\SettingService;

/**
 * The admin's changes to the shipped model list (Settings → AI Models), kept in one
 * setting so config/ai.php stays the default and "Reset" simply drops the changes.
 *
 * Shape of settings.ai_model_catalog (JSON), per provider:
 *   custom:  [model id => ['label' => string, 'max_output' => ?int]]  models the admin added
 *   hidden:  [model id, ...]  shipped or custom models taken out of the picker
 *   retired: [model id, ...]  models the admin marked as no longer served
 *   default: ?string          the admin's default model
 */
class AiModelCatalogOverrides
{
    public const SETTING_KEY = 'ai_model_catalog';

    public const AUTO_SWAP_SETTING_KEY = 'ai_replace_retired_models';

    public function __construct(private readonly SettingService $settings)
    {
    }

    /**
     * @return array{custom: array<string, array{label: string, max_output: ?int}>, hidden: list<string>, retired: list<string>, default: ?string}
     */
    public function forProvider(string $provider): array
    {
        $stored = $this->all()[$provider] ?? [];

        return [
            'custom' => is_array($stored['custom'] ?? null) ? $stored['custom'] : [],
            'hidden' => array_values(array_filter((array) ($stored['hidden'] ?? []), 'is_string')),
            'retired' => array_values(array_filter((array) ($stored['retired'] ?? []), 'is_string')),
            'default' => is_string($stored['default'] ?? null) ? $stored['default'] : null,
        ];
    }

    public function addModel(string $provider, string $model, string $label, ?int $maxOutput): void
    {
        $this->change($provider, function (array $overrides) use ($model, $label, $maxOutput): array {
            $overrides['custom'][$model] = ['label' => $label, 'max_output' => $maxOutput];

            return $overrides;
        });
    }

    /**
     * Delete a model the admin added. Shipped models can only be hidden.
     */
    public function removeModel(string $provider, string $model): void
    {
        $this->change($provider, function (array $overrides) use ($model): array {
            unset($overrides['custom'][$model]);
            $overrides['hidden'] = $this->without($overrides['hidden'], $model);
            $overrides['retired'] = $this->without($overrides['retired'], $model);

            if ($overrides['default'] === $model) {
                $overrides['default'] = null;
            }

            return $overrides;
        });
    }

    public function setHidden(string $provider, string $model, bool $hidden): void
    {
        $this->toggleIn('hidden', $provider, $model, $hidden);
    }

    public function setRetired(string $provider, string $model, bool $retired): void
    {
        $this->toggleIn('retired', $provider, $model, $retired);
    }

    public function setDefault(string $provider, string $model): void
    {
        $this->change($provider, function (array $overrides) use ($model): array {
            $overrides['default'] = $model;

            return $overrides;
        });
    }

    /**
     * Drop the admin's changes for one provider, so the shipped list applies again.
     */
    public function reset(string $provider): void
    {
        $all = $this->all();
        unset($all[$provider]);
        $this->save($all);
    }

    public function setAutoSwap(bool $enabled): void
    {
        $this->settings->addSetting(self::AUTO_SWAP_SETTING_KEY, $enabled ? '1' : '0');
        config(['settings.'.self::AUTO_SWAP_SETTING_KEY => $enabled ? '1' : '0']);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function all(): array
    {
        $raw = config('settings.'.self::SETTING_KEY);
        $decoded = is_array($raw) ? $raw : json_decode((string) $raw, true);

        return is_array($decoded) ? $decoded : [];
    }

    private function toggleIn(string $list, string $provider, string $model, bool $add): void
    {
        $this->change($provider, function (array $overrides) use ($list, $model, $add): array {
            $overrides[$list] = $this->without($overrides[$list], $model);

            if ($add) {
                $overrides[$list][] = $model;
            }

            return $overrides;
        });
    }

    /**
     * @param  callable(array): array  $mutate
     */
    private function change(string $provider, callable $mutate): void
    {
        $all = $this->all();
        $all[$provider] = $mutate($this->forProvider($provider));
        $this->save($all);
    }

    /**
     * @param  array<string, mixed>  $all
     */
    private function save(array $all): void
    {
        $json = json_encode($all, JSON_UNESCAPED_SLASHES);

        $this->settings->addSetting(self::SETTING_KEY, $json);
        // Keep this request consistent with what was just stored.
        config(['settings.'.self::SETTING_KEY => $json]);
    }

    /**
     * @param  list<string>  $list
     * @return list<string>
     */
    private function without(array $list, string $model): array
    {
        return array_values(array_filter($list, fn (string $item): bool => $item !== $model));
    }
}
