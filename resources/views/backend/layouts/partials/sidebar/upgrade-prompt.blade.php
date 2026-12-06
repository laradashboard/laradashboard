{{--
    Sidebar "Upgrade now" card.
    Shown only when no premium module (CRM, Dashboard Pro) is enabled.
    See App\Services\Modules\UpgradePromptService and config('laradashboard.upgrade_prompt').
--}}
@php
    $upgradePrompt = app(\App\Services\Modules\UpgradePromptService::class);
@endphp

@if ($upgradePrompt->shouldShow(auth()->user()))
    <div
        class="upgrade-prompt mt-auto shrink-0 px-4 pb-4 pt-2"
        x-show="!sidebarToggle || isHovered"
        x-transition.opacity
    >
        <a
            href="{{ $upgradePrompt->url() }}"
            target="_blank"
            rel="noopener noreferrer"
            class="group flex items-center gap-3 rounded-lg bg-gradient-to-r from-primary to-purple-600 px-3 py-2.5 text-white shadow-sm transition hover:opacity-95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 dark:focus-visible:ring-offset-gray-900"
        >
            <span class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-md bg-white/20" aria-hidden="true">
                <iconify-icon icon="lucide:crown" width="16" height="16"></iconify-icon>
            </span>
            <span class="min-w-0 flex-1">
                <span class="block text-sm font-semibold leading-tight">{{ __('Upgrade to Pro') }}</span>
                <span class="block truncate text-xs text-white/80">{{ __('Unlock CRM, 2FA, backups & more') }}</span>
            </span>
            <iconify-icon icon="lucide:arrow-up-right" width="16" height="16" class="shrink-0 transition group-hover:translate-x-0.5 group-hover:-translate-y-0.5" aria-hidden="true"></iconify-icon>
        </a>
    </div>
@endif
