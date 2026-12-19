<?php

declare(strict_types=1);

use App\Ai\Actions\GenerateSeoMetaAction;
use App\Ai\Data\SeoMetaResult;
use App\Exceptions\Ai\AiNotConfiguredException;
use App\Exceptions\Ai\AiProviderException;
use App\Models\Post;
use App\Models\Role;
use App\Models\User;
use App\Services\Ai\AiModelCatalog;
use App\Services\AiContentGeneratorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Support\Security\InteractsWithSecurityUsers;

/*
 * AI calls go through one service, use a model from one catalog, and fail with a clear
 * error instead of quietly saving non-AI output.
 */

uses(RefreshDatabase::class, InteractsWithSecurityUsers::class);

beforeEach(function () {
    config([
        'settings.ai_default_provider' => 'claude',
        'settings.ai_claude_api_key' => 'sk-ant-test',
        'settings.ai_claude_model' => null,
        'settings.ai_openai_api_key' => null,
        'ai.openai.api_key' => null,
        'settings.ai_gemini_api_key' => null,
        'ai.gemini.api_key' => null,
        'settings.ai_ollama_base_url' => null,
        'ai.ollama.base_url' => null,
        'ai.anthropic.api_key' => null,
    ]);
});

function claudeSeoReply(array $seo): array
{
    // Current Claude models return thinking blocks before the answer.
    return [
        'content' => [
            ['type' => 'thinking', 'thinking' => ''],
            ['type' => 'text', 'text' => json_encode($seo)],
        ],
    ];
}

function validSeo(): array
{
    return [
        'seo_title' => 'Laravel CMS guide for busy teams',
        'seo_description' => 'How to pick and run a Laravel CMS: modules, AI tools and the setup steps that save time.',
        'seo_keywords' => 'laravel cms, modules',
        'seo_schema_type' => 'BlogPosting',
    ];
}

test('claude calls use the catalog default, send no temperature and read the text block after thinking', function () {
    Http::fake(['api.anthropic.com/*' => Http::response(claudeSeoReply(validSeo()))]);

    $result = app(AiContentGeneratorService::class)->seoMeta(['title' => 'Laravel CMS', 'content' => 'Body']);

    expect($result->source)->toBe(SeoMetaResult::SOURCE_AI)
        ->and($result->provider)->toBe('claude')
        ->and($result->model)->toBe('claude-opus-5-5')
        ->and($result->fields['seo_title'])->toBe('Laravel CMS guide for busy teams');

    Http::assertSent(fn (HttpRequest $request) => $request['model'] === 'claude-opus-5-5'
        && ! array_key_exists('temperature', $request->data())
        && $request['max_tokens'] >= 2048);
});

test('a saved retired model is replaced by the provider default', function () {
    config(['settings.ai_claude_model' => 'claude-3-haiku-20240307']);
    Http::fake(['api.anthropic.com/*' => Http::response(claudeSeoReply(validSeo()))]);

    app(AiContentGeneratorService::class)->seoMeta(['title' => 'Laravel CMS']);

    Http::assertSent(fn (HttpRequest $request) => $request['model'] === 'claude-opus-5-5');
    expect(app(AiModelCatalog::class)->savedModelIsRetired('claude'))->toBeTrue();
});

test('chat completion drops temperature for claude', function () {
    Http::fake(['api.anthropic.com/*' => Http::response(['content' => [['type' => 'text', 'text' => 'Hi there']]])]);

    $reply = app(AiContentGeneratorService::class)->chatCompletion([['role' => 'user', 'content' => 'Hi']], temperature: 0.9);

    expect($reply)->toBe('Hi there');
    Http::assertSent(fn (HttpRequest $request) => ! array_key_exists('temperature', $request->data()));
});

test('an unknown model fails loudly, names the model and is recorded for site health', function () {
    Http::fake(['api.anthropic.com/*' => Http::response([
        'type' => 'error',
        'error' => ['type' => 'not_found_error', 'message' => 'model: claude-opus-5-5'],
    ], 404)]);

    expect(fn () => app(AiContentGeneratorService::class)->seoMeta(['title' => 'Laravel CMS']))
        ->toThrow(AiProviderException::class, 'claude-opus-5-5');

    expect(Cache::get(AiContentGeneratorService::LAST_ERROR_CACHE_KEY))
        ->toMatchArray(['provider' => 'claude', 'model' => 'claude-opus-5-5', 'status' => 404]);
});

test('a reply that is not json or has no description fails instead of saving', function (string $reply) {
    Http::fake(['api.anthropic.com/*' => Http::response(['content' => [['type' => 'text', 'text' => $reply]]])]);

    expect(fn () => app(AiContentGeneratorService::class)->seoMeta(['title' => 'Laravel CMS']))
        ->toThrow(AiProviderException::class);
})->with([
    'plain text' => 'Here is some SEO advice.',
    'missing description' => json_encode(['seo_title' => 'Only a title']),
]);

test('no configured provider throws not configured', function () {
    config(['settings.ai_claude_api_key' => null]);
    Http::fake();

    expect(fn () => app(AiContentGeneratorService::class)->seoMeta(['title' => 'Laravel CMS']))
        ->toThrow(AiNotConfiguredException::class);

    Http::assertNothingSent();
});

test('an unconfigured default provider falls through to a configured one', function () {
    config(['settings.ai_default_provider' => 'openai']);
    Http::fake(['api.anthropic.com/*' => Http::response(claudeSeoReply(validSeo()))]);

    $result = app(AiContentGeneratorService::class)->seoMeta(['title' => 'Laravel CMS']);

    expect($result->provider)->toBe('claude');
});

test('fallback seo meta is labelled and cuts at word boundaries', function () {
    $result = app(AiContentGeneratorService::class)->fallbackSeoMeta([
        'title' => 'A very long post title about Laravel dashboards that keeps going on and on and on',
        'content' => '<p>'.str_repeat('Laravel dashboards make admin work simpler. ', 10).'</p>',
    ], 'AI is not configured.');

    expect($result->isFallback())->toBeTrue()
        ->and($result->warning)->toBe('AI is not configured.')
        ->and(mb_strlen($result->fields['seo_title']))->toBeLessThanOrEqual(60)
        ->and($result->fields['seo_title'])->toEndWith('keeps')
        ->and(mb_strlen($result->fields['seo_description']))->toBeLessThanOrEqual(160)
        ->and($result->fields['seo_description'])->not->toEndWith('simp');
});

test('fallback seo meta prefers the excerpt over the body', function () {
    $result = app(AiContentGeneratorService::class)->fallbackSeoMeta([
        'title' => 'Laravel CMS',
        'excerpt' => 'A short, hand-written summary.',
        'content' => '<p>Quick answer.</p><p>The body starts here.</p>',
    ]);

    expect($result->fields['seo_description'])->toBe('A short, hand-written summary.')
        ->and($result->fields['seo_og_description'])->toBe('A short, hand-written summary.');
});

test('the deprecated generateSeoMeta still returns fallback fields', function () {
    config(['settings.ai_claude_api_key' => null]);

    $fields = app(AiContentGeneratorService::class)->generateSeoMeta(['title' => 'Laravel CMS', 'content' => 'Body']);

    expect($fields['seo_title'])->toBe('Laravel CMS');
});

test('the seo action keeps canonical and robots settings when it saves ai meta', function () {
    Http::fake(['api.anthropic.com/*' => Http::response(claudeSeoReply(validSeo()))]);
    $post = Post::factory()->create(['title' => 'Laravel CMS', 'content' => '<p>Body</p>', 'post_type' => 'post']);
    $post->setMeta('seo_canonical', 'https://example.com/laravel-cms');
    $post->setMeta('seo_noindex', true);

    $result = app(GenerateSeoMetaAction::class)->handle(['post_id' => $post->id]);

    $post->refresh();
    expect($result->isSuccess())->toBeTrue()
        ->and($result->data['source'])->toBe('ai')
        ->and($post->getMeta('seo_title'))->toBe('Laravel CMS guide for busy teams')
        ->and($post->getMeta('seo_canonical'))->toBe('https://example.com/laravel-cms')
        ->and(filter_var($post->getMeta('seo_noindex'), FILTER_VALIDATE_BOOLEAN))->toBeTrue();
});

test('the seo action fails and saves nothing when the provider errors', function () {
    Http::fake(['api.anthropic.com/*' => Http::response(['error' => ['type' => 'overloaded_error', 'message' => 'Overloaded']], 529)]);
    $post = Post::factory()->create(['title' => 'Laravel CMS', 'content' => '<p>Body</p>', 'post_type' => 'post']);

    $result = app(GenerateSeoMetaAction::class)->handle(['post_id' => $post->id]);

    expect($result->isFailed())->toBeTrue()
        ->and($result->message)->toContain('nothing was saved')
        ->and($post->fresh()->getMeta('seo_title'))->toBeNull();
});

test('the editor endpoint labels fallback metadata', function () {
    $this->setUpSecurityUsers();
    config(['settings.ai_claude_api_key' => null]);
    $editor = $this->createUserWithRole(Role::ADMIN, ['post.create']);

    $this->actingAs($editor)
        ->postJson('/admin/ai/generate-seo', ['title' => 'Laravel CMS', 'content' => '<p>Body</p>'])
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('meta.source', 'fallback')
        ->assertJsonPath('data.seo_title', 'Laravel CMS');
});

test('the command processor parses intents through the shared service', function () {
    $this->setUpSecurityUsers();
    $this->actingAs($this->superadminUser);
    Http::fake(['api.anthropic.com/*' => Http::response(['content' => [
        ['type' => 'text', 'text' => json_encode(['action' => null, 'payload' => []])],
    ]])]);

    app(\App\Ai\Engine\AiCommandProcessor::class)->process('please do something unusual with zebras');

    Http::assertSent(fn (HttpRequest $request) => $request['model'] === 'claude-opus-5-5'
        && ! array_key_exists('temperature', $request->data()));
});

test('test connection reports success and failure for settings admins only', function () {
    $this->setUpSecurityUsers();
    $settingsAdmin = $this->createUserWithRole(Role::ADMIN, ['settings.edit']);
    Http::fake(['api.anthropic.com/*' => Http::sequence()
        ->push(['content' => [['type' => 'text', 'text' => 'OK']]])
        ->push(['error' => ['type' => 'authentication_error', 'message' => 'invalid x-api-key']], 401)]);

    $this->actingAs($settingsAdmin)
        ->postJson(route('admin.settings.ai.test-connection'), ['provider' => 'claude'])
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('model', 'claude-opus-5-5');

    $this->actingAs($settingsAdmin)
        ->postJson(route('admin.settings.ai.test-connection'), ['provider' => 'claude'])
        ->assertStatus(422)
        ->assertJsonPath('ok', false)
        ->assertJsonPath('message', fn (string $message) => str_contains($message, 'API key was rejected'));

});

test('a retired model left in env falls back to the first offered model', function () {
    config(['ai.gemini.model' => 'gemini-1.5-flash', 'settings.ai_gemini_model' => 'gemini-2.0-flash']);

    expect(app(AiModelCatalog::class)->defaultModel('gemini'))->toBe('gemini-3.6-flash')
        ->and(app(AiModelCatalog::class)->resolve('gemini'))->toBe('gemini-3.6-flash');
});

test('a refused key shows the provider reason instead of calling the key invalid', function () {
    Http::fake(['api.anthropic.com/*' => Http::response(['error' => ['type' => 'permission_error', 'message' => 'Your IP is not authorized to make this request.']], 401)]);

    $result = app(AiContentGeneratorService::class)->setProvider('claude')->testConnection();

    expect($result['ok'])->toBeFalse()
        ->and($result['message'])->toContain('refused the request: Your IP is not authorized');
});

test('test connection is forbidden without the settings permission', function () {
    $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
    $editor = User::factory()->create();
    Http::fake();

    $this->actingAs($editor)
        ->postJson(route('admin.settings.ai.test-connection'), ['provider' => 'claude'])
        ->assertForbidden();

    Http::assertNothingSent();
});

test('ai:check shows the configuration offline', function () {
    config(['settings.ai_claude_model' => 'claude-3-opus-20240229']);

    $this->artisan('ai:check', ['--offline' => true])
        ->expectsOutputToContain('claude-3-opus-20240229 (retired)')
        ->assertSuccessful();
});

test('ai:check fails when the provider call fails', function () {
    Http::fake(['api.anthropic.com/*' => Http::response(['error' => ['type' => 'api_error', 'message' => 'boom']], 500)]);

    $this->artisan('ai:check')->assertFailed();
});

test('the settings screen lists catalog models and flags a retired saved model', function () {
    $this->setUpSecurityUsers();
    config(['settings.ai_claude_model' => 'claude-3-5-sonnet-20241022']);

    $html = view('backend.pages.settings.partials.ai-model-select', ['provider' => 'claude'])->render();

    expect($html)->toContain('claude-sonnet-5-5')
        ->and($html)->toContain('claude-haiku-5-5')
        ->and($html)->not->toContain('value="claude-3-5-sonnet-20241022"')
        ->and($html)->toContain('no longer offered');
});
