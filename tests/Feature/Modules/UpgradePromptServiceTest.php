<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\User;
use App\Services\Modules\ModuleService;
use App\Services\Modules\UpgradePromptService;
use Illuminate\Foundation\Testing\RefreshDatabase;

pest()->use(RefreshDatabase::class);

beforeEach(function () {
    Permission::firstOrCreate(['name' => 'module.view', 'guard_name' => 'web']);
    config()->set('laradashboard.upgrade_prompt', [
        'enabled' => true,
        'modules' => ['crm', 'laradashboardpro'],
        'url' => 'https://laradashboard.com/marketplace?type=pro',
    ]);
});

/**
 * @param  array<string, bool>  $statuses  Lowercase module name => enabled, as ModuleService::getModuleStatuses() returns.
 */
function upgradePromptWithStatuses(array $statuses): UpgradePromptService
{
    $moduleService = Mockery::mock(ModuleService::class)->makePartial();
    $moduleService->shouldReceive('getModuleStatuses')->andReturn($statuses);

    return new UpgradePromptService($moduleService);
}

function moduleManager(): User
{
    $user = User::factory()->create();
    $user->givePermissionTo('module.view');

    return $user;
}

test('shows the prompt when no premium module is installed', function () {
    expect(upgradePromptWithStatuses([])->shouldShow(moduleManager()))->toBeTrue();
});

test('shows the prompt when premium modules are installed but disabled', function () {
    $service = upgradePromptWithStatuses(['crm' => false, 'laradashboardpro' => false, 'docforge' => true]);

    expect($service->shouldShow(moduleManager()))->toBeTrue();
});

test('hides the prompt when CRM is enabled', function () {
    expect(upgradePromptWithStatuses(['crm' => true])->shouldShow(moduleManager()))->toBeFalse();
});

test('hides the prompt when Dashboard Pro is enabled', function () {
    expect(upgradePromptWithStatuses(['laradashboardpro' => true])->shouldShow(moduleManager()))->toBeFalse();
});

test('hides the prompt for users who cannot manage modules', function () {
    expect(upgradePromptWithStatuses([])->shouldShow(User::factory()->create()))->toBeFalse();
});

test('hides the prompt for guests', function () {
    expect(upgradePromptWithStatuses([])->shouldShow(null))->toBeFalse();
});

test('hides the prompt when disabled in config', function () {
    config()->set('laradashboard.upgrade_prompt.enabled', false);

    expect(upgradePromptWithStatuses([])->shouldShow(moduleManager()))->toBeFalse();
});

test('links to the configured marketplace url', function () {
    expect(upgradePromptWithStatuses([])->url())->toBe('https://laradashboard.com/marketplace?type=pro');
});
