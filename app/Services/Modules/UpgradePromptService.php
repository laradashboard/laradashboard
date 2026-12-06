<?php

declare(strict_types=1);

namespace App\Services\Modules;

use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Decides whether the sidebar "Upgrade now" prompt is shown.
 *
 * The prompt is an upsell for premium modules, so it only appears when
 * none of the configured premium modules is enabled and the user is
 * allowed to manage modules. A premium module that is present on disk
 * but disabled does not hide the prompt.
 */
class UpgradePromptService
{
    public function __construct(private readonly ModuleService $moduleService)
    {
    }

    public function shouldShow(?Authenticatable $user): bool
    {
        if (! config('laradashboard.upgrade_prompt.enabled', true)) {
            return false;
        }

        if (! $user || ! $user->can('module.view')) {
            return false;
        }

        return ! $this->hasAnyPremiumModuleEnabled();
    }

    public function url(): string
    {
        return (string) config('laradashboard.upgrade_prompt.url');
    }

    public function hasAnyPremiumModuleEnabled(): bool
    {
        $statuses = $this->moduleService->getModuleStatuses();

        foreach ((array) config('laradashboard.upgrade_prompt.modules', []) as $module) {
            if (($statuses[$this->moduleService->normalizeModuleName($module)] ?? false) === true) {
                return true;
            }
        }

        return false;
    }
}
