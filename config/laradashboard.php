<?php

return [

    /*
    |--------------------------------------------------------------------------
    | LaraDashboard Marketplace Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration for connecting to the LaraDashboard marketplace for
    | module updates, licenses, and other marketplace-related features.
    |
    */

    'marketplace' => [
        /*
         * The base URL of the Lara Dashboard marketplace.
         */
        'url' => env('MARKETPLACE_URL', 'https://laradashboard.com'),

        /*
         * The API endpoint for checking module updates.
         */
        'update_check_endpoint' => '/api/modules/check-updates',

        /*
         * The API endpoint for downloading module updates.
         */
        'download_endpoint' => '/api/modules/download',

        /*
         * The API endpoint for browsing marketplace modules.
         */
        'modules_endpoint' => '/api/marketplace/modules',

        /*
         * Cache duration in minutes for marketplace module listings.
         */
        'modules_cache_duration' => 5,
    ],

    /*
    |--------------------------------------------------------------------------
    | Upgrade Prompt
    |--------------------------------------------------------------------------
    |
    | The sidebar "Upgrade now" card. It is shown only when none of the
    | premium modules below is enabled, and links to the marketplace.
    |
    */

    'upgrade_prompt' => [
        'enabled' => env('UPGRADE_PROMPT_ENABLED', true),

        /*
         * Module names (case-insensitive). If any is enabled,
         * the prompt is hidden.
         */
        'modules' => ['crm', 'laradashboardpro'],

        'url' => env('UPGRADE_PROMPT_URL', rtrim(env('MARKETPLACE_URL', 'https://laradashboard.com'), '/') . '/marketplace?type=pro'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Module Update Configuration
    |--------------------------------------------------------------------------
    |
    | Settings for automatic module update checking.
    |
    */

    'updates' => [
        /*
         * Enable or disable automatic update checking.
         */
        'enabled' => env('MODULE_UPDATE_CHECK_ENABLED', true),

        /*
         * Cache duration in hours for update check results.
         * Updates will be cached to avoid hitting the API on every request.
         */
        'cache_duration' => 12,

        /*
         * The cache key for storing update check results.
         */
        'cache_key' => 'laradashboard:module_updates',

        /*
         * The cache key for storing the last update check timestamp.
         */
        'last_check_key' => 'laradashboard:last_update_check',

        /*
         * Minimum interval between fallback update checks (in minutes).
         * This prevents too many API calls when cron is not configured.
         */
        'fallback_throttle_minutes' => 60,
    ],

    /*
    |--------------------------------------------------------------------------
    | PHP CLI Binary
    |--------------------------------------------------------------------------
    |
    | Absolute path to the PHP CLI binary used for background subprocesses
    | (core upgrade migrations, composer dump-autoload). Leave empty to
    | auto-detect a binary matching the web PHP version. Set this on hosts
    | where the default CLI PHP differs from the site's PHP version, e.g.
    | PHP_CLI_BINARY=/opt/alt/php84/usr/bin/php
    |
    */

    'php_cli_binary' => env('PHP_CLI_BINARY'),
];
