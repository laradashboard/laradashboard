<?php

declare(strict_types=1);

use App\Models\User;
use App\Services\Ai\AiModelCatalog;
use App\Services\AiContentGeneratorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\Support\Security\InteractsWithSecurityUsers;

uses(RefreshDatabase::class, InteractsWithSecurityUsers::class);

beforeEach(function () {
    $this->setUpSecurityUsers();
    $this->admin = $this->createUserWithRole(\App\Models\Role::ADMIN, ['settings.edit']);
    config(['settings.ai_model_catalog' => null, 'settings.ai_replace_retired_models' => null]);
});

function catalog(): AiModelCatalog
{
    return app(AiModelCatalog::class);
}

function changeModel(string $provider, string $model, string $action)
{
    return test()->actingAs(test()->admin)->patch(route('admin.settings.ai-models.update'), compact('provider', 'model', 'action'));
}

test('the screen lists built-in models per provider', function () {
    $this->actingAs($this->admin)
        ->get(route('admin.settings.ai-models.index'))
        ->assertOk()
        ->assertSee('claude-opus-5-5')
        ->assertSee('gemini-3.6-flash')
        ->assertSee('Replace retired models automatically')
        ->assertDontSee('llama3.2');
});

test('an added model is offered in the pickers and used as default when chosen', function () {
    $this->actingAs($this->admin)
        ->post(route('admin.settings.ai-models.store'), ['provider' => 'openai', 'model' => 'gpt-6.1-nova', 'label' => 'GPT-6.1 Nova', 'max_output' => 64000])
        ->assertRedirect();

    expect(catalog()->options('openai'))->toHaveKey('gpt-6.1-nova')
        ->and(catalog()->maxOutputTokens('openai', 'gpt-6.1-nova'))->toBe(64000);

    changeModel('openai', 'gpt-6.1-nova', 'make_default')->assertSessionHasNoErrors();

    expect(catalog()->defaultModel('openai'))->toBe('gpt-6.1-nova')
        ->and(catalog()->resolve('openai'))->toBe('gpt-6.1-nova');
});

test('the added model survives a fresh request because it is stored as a setting', function () {
    $this->actingAs($this->admin)
        ->post(route('admin.settings.ai-models.store'), ['provider' => 'claude', 'model' => 'claude-opus-5-6']);

    $stored = \App\Models\Setting::where('option_name', 'ai_model_catalog')->value('option_value');

    expect(json_decode((string) $stored, true)['claude']['custom'])->toHaveKey('claude-opus-5-6');
});

test('invalid or duplicate model ids are rejected', function () {
    $this->actingAs($this->admin)
        ->post(route('admin.settings.ai-models.store'), ['provider' => 'openai', 'model' => 'gpt 6 <script>'])
        ->assertSessionHasErrors('model');

    $this->actingAs($this->admin)
        ->post(route('admin.settings.ai-models.store'), ['provider' => 'openai', 'model' => 'gpt-6-luna'])
        ->assertSessionHasErrors('model');

    $this->actingAs($this->admin)
        ->post(route('admin.settings.ai-models.store'), ['provider' => 'ollama', 'model' => 'llama3.2'])
        ->assertSessionHasErrors('provider');
});

test('hiding a model removes it from the picker and moves the default', function () {
    changeModel('gemini', 'gemini-3.6-flash', 'hide')->assertSessionHasNoErrors();

    expect(catalog()->options('gemini'))->not->toHaveKey('gemini-3.6-flash')
        ->and(catalog()->defaultModel('gemini'))->toBe('gemini-3.1-pro-preview');

    changeModel('gemini', 'gemini-3.6-flash', 'show');

    expect(catalog()->defaultModel('gemini'))->toBe('gemini-3.6-flash');
});

test('the last offered model cannot be hidden, and built-in models cannot be deleted', function () {
    changeModel('gemini', 'gemini-3.6-flash', 'hide');

    changeModel('gemini', 'gemini-3.1-pro-preview', 'hide')->assertSessionHasErrors('model');
    changeModel('gemini', 'gemini-3.1-pro-preview', 'delete')->assertSessionHasErrors('model');
});

test('a model marked retired is swapped for the default, unless auto-swap is off', function () {
    config(['settings.ai_claude_model' => 'claude-sonnet-5-5']);

    changeModel('claude', 'claude-sonnet-5-5', 'retire')->assertSessionHasNoErrors();
    expect(catalog()->resolve('claude'))->toBe('claude-opus-5-5');

    $this->actingAs($this->admin)
        ->post(route('admin.settings.ai-models.auto-swap'), ['enabled' => '0'])
        ->assertRedirect();

    expect(catalog()->replacesRetiredModels())->toBeFalse()
        ->and(catalog()->resolve('claude'))->toBe('claude-sonnet-5-5');
});

test('the service calls the model the admin picked', function () {
    config(['settings.ai_default_provider' => 'claude', 'settings.ai_claude_api_key' => 'sk-ant-test']);
    $this->actingAs($this->admin)->post(route('admin.settings.ai-models.store'), ['provider' => 'claude', 'model' => 'claude-opus-5-6']);
    changeModel('claude', 'claude-opus-5-6', 'make_default');
    Http::fake(['api.anthropic.com/*' => Http::response(['content' => [['type' => 'text', 'text' => 'OK']]])]);

    app(AiContentGeneratorService::class)->setProvider('claude')->testConnection();

    Http::assertSent(fn (HttpRequest $request) => $request['model'] === 'claude-opus-5-6');
});

test('reset drops the changes for one provider only', function () {
    changeModel('gemini', 'gemini-3.6-flash', 'hide');
    changeModel('claude', 'claude-haiku-5-5', 'hide');

    $this->actingAs($this->admin)->post(route('admin.settings.ai-models.reset'), ['provider' => 'gemini']);

    expect(catalog()->options('gemini'))->toHaveKey('gemini-3.6-flash')
        ->and(catalog()->options('claude'))->not->toHaveKey('claude-haiku-5-5');
});

test('only settings admins can change the catalog', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('admin.settings.ai-models.index'))->assertForbidden();
    $this->actingAs($user)
        ->post(route('admin.settings.ai-models.store'), ['provider' => 'openai', 'model' => 'gpt-6.1-nova'])
        ->assertForbidden();

    expect(catalog()->options('openai'))->not->toHaveKey('gpt-6.1-nova');
});
