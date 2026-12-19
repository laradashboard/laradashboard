<?php

declare(strict_types=1);

namespace App\Services;

use App\Ai\Data\SeoMetaResult;
use App\Exceptions\Ai\AiException;
use App\Exceptions\Ai\AiNotConfiguredException;
use App\Exceptions\Ai\AiProviderException;
use App\Services\Ai\AiModelCatalog;
use App\Support\Security\OllamaUrlValidator;
use Exception;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class AiContentGeneratorService
{
    /**
     * Cache key holding the last provider failure, shown in site health.
     */
    public const LAST_ERROR_CACHE_KEY = 'ai:last_error';

    /**
     * Claude models think before answering, and thinking counts toward max_tokens.
     * Below this the visible answer can be cut off or empty.
     */
    private const CLAUDE_MIN_MAX_TOKENS = 2048;

    private ?string $provider;

    private ?string $apiKey;

    private ?string $baseUrl;

    /**
     * True once a caller picked the provider with setProvider(); an explicit choice
     * is never swapped for another configured provider.
     */
    private bool $providerExplicit = false;

    private AiModelCatalog $catalog;

    public function __construct(?AiModelCatalog $catalog = null)
    {
        $this->catalog = $catalog ?? app(AiModelCatalog::class);
        $this->provider = config('settings.ai_default_provider', 'openai');
        $this->setProviderConfig();
    }

    public function setProvider(?string $provider): self
    {
        $this->provider = $provider;
        $this->providerExplicit = true;
        $this->setProviderConfig();

        return $this;
    }

    public function getProvider(): ?string
    {
        return $this->provider;
    }

    /**
     * The model the current provider will be called with (retired saved models resolve to the default).
     */
    public function currentModel(): string
    {
        return $this->catalog->resolve((string) $this->provider);
    }

    private function setProviderConfig(): void
    {
        $this->apiKey = match ($this->provider) {
            'openai' => config('settings.ai_openai_api_key') ?: config('ai.openai.api_key'),
            'claude' => config('settings.ai_claude_api_key') ?: config('ai.anthropic.api_key'),
            'gemini' => config('settings.ai_gemini_api_key') ?: config('ai.gemini.api_key'),
            'ollama' => null, // Ollama doesn't require an API key
            default => throw new AiNotConfiguredException(__('Unsupported AI provider: :provider', ['provider' => (string) $this->provider]), $this->provider)
        };

        // Set base URL for Ollama
        $this->baseUrl = match ($this->provider) {
            'ollama' => config('settings.ai_ollama_base_url') ?: config('ai.ollama.base_url', 'http://localhost:11434'),
            default => null,
        };

        // Validate configuration
        if ($this->provider !== 'ollama' && empty($this->apiKey)) {
            Log::error('AI Content Generator: API key not configured', [
                'provider' => $this->provider,
            ]);
        }

        if ($this->provider === 'ollama' && empty($this->baseUrl)) {
            Log::error('AI Content Generator: Ollama base URL not configured');
        }
    }

    public function generateContent(string $prompt, string $type = 'general'): array
    {
        $this->ensureProviderReady();

        try {
            $systemPrompt = $this->getSystemPrompt($type);
            $response = $this->sendRequest($systemPrompt, $prompt, json: true);

            return $this->parseResponse($response);
        } catch (Exception $e) {
            Log::error('AI Content Generation Error', [
                'provider' => $this->provider,
                'error' => $e->getMessage(),
                'prompt' => substr($prompt, 0, 100) . '...',
            ]);

            throw $e;
        }
    }

    /**
     * Generate SEO metadata with the AI provider. Throws when AI can't produce it;
     * nothing is ever filled in silently.
     *
     * @param  array<string, mixed>  $context  title, content, excerpt, slug, post_type
     *
     * @throws AiNotConfiguredException when no provider is usable
     * @throws AiProviderException when the provider fails or replies with unusable output
     */
    public function seoMeta(array $context): SeoMetaResult
    {
        $text = $this->completeText($this->getSystemPrompt('seo_meta'), $this->buildSeoUserPrompt($context), json: true);
        $parsed = json_decode($this->extractJsonFromResponse($text), true);

        if (! is_array($parsed)) {
            throw $this->recordFailure(new AiProviderException(
                __('The AI reply was not valid JSON, so no SEO metadata was saved.'),
                $this->provider,
                $this->currentModel(),
            ));
        }

        $fields = $this->normalizeSeoPayload([
            'seo_title' => $parsed['seo_title'] ?? $parsed['title'] ?? '',
            'seo_description' => $parsed['seo_description'] ?? $parsed['description'] ?? '',
            'seo_keywords' => $parsed['seo_keywords'] ?? $parsed['keywords'] ?? '',
            'seo_og_title' => $parsed['seo_og_title'] ?? $parsed['og_title'] ?? '',
            'seo_og_description' => $parsed['seo_og_description'] ?? $parsed['og_description'] ?? '',
            'seo_schema_type' => $parsed['seo_schema_type'] ?? $parsed['schema_type'] ?? '',
        ]);

        if ($fields['seo_title'] === '' || $fields['seo_description'] === '') {
            throw $this->recordFailure(new AiProviderException(
                __('The AI reply had no SEO title or description, so no SEO metadata was saved.'),
                $this->provider,
                $this->currentModel(),
            ));
        }

        return new SeoMetaResult($fields, SeoMetaResult::SOURCE_AI, $this->provider, $this->currentModel());
    }

    /**
     * SEO metadata built from the title and content without AI. Callers opt in to this
     * explicitly and should show $reason to the user.
     *
     * @param  array<string, mixed>  $context
     */
    public function fallbackSeoMeta(array $context, ?string $reason = null): SeoMetaResult
    {
        $title = trim((string) ($context['title'] ?? '')) ?: __('Untitled');
        // A hand-written excerpt is a summary; the body's first sentences usually aren't.
        $sourceText = $this->plainText((string) ($context['excerpt'] ?? ''));
        if ($sourceText === '') {
            $sourceText = $this->plainText((string) ($context['content'] ?? ''));
        }

        $postType = (string) ($context['post_type'] ?? 'post');

        $fields = $this->normalizeSeoPayload([
            'seo_title' => $title,
            'seo_description' => $sourceText,
            'seo_keywords' => $this->guessKeywordsFromTitle($title),
            'seo_og_title' => $title,
            'seo_og_description' => $sourceText,
            'seo_schema_type' => $postType === 'post' ? 'BlogPosting' : 'WebPage',
        ]);

        return new SeoMetaResult($fields, SeoMetaResult::SOURCE_FALLBACK, warning: $reason);
    }

    /**
     * @deprecated since 1.5.5. Use seoMeta(), and fallbackSeoMeta() only where a non-AI
     *             result is acceptable. Kept so modules calling it don't break; it still
     *             falls back, but logs why.
     *
     * @param  array<string, mixed>  $context
     * @return array<string, string>
     */
    public function generateSeoMeta(array $context): array
    {
        try {
            return $this->seoMeta($context)->fields;
        } catch (AiException $e) {
            Log::warning('AI SEO generation failed, using fallback (deprecated generateSeoMeta)', [
                'provider' => $e->provider,
                'model' => $e->model,
                'error' => $e->getMessage(),
            ]);

            return $this->fallbackSeoMeta($context, $e->getMessage())->fields;
        }
    }

    /**
     * Send one prompt to the current provider and return its plain-text reply.
     * The single entry point for one-shot AI calls (SEO, command parsing, health checks).
     *
     * @throws AiNotConfiguredException
     * @throws AiProviderException
     */
    public function completeText(
        string $systemPrompt,
        string $userPrompt,
        ?int $maxTokens = null,
        ?float $temperature = null,
        bool $json = false,
    ): string {
        $this->useUsableProvider();

        try {
            $response = $this->sendRequest($systemPrompt, $userPrompt, $maxTokens, $temperature, $json);
        } catch (AiException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw $this->recordFailure(new AiProviderException(
                __('Could not reach :provider: :error', ['provider' => $this->catalog->label((string) $this->provider), 'error' => $this->truncateMessage($e->getMessage())]),
                $this->provider,
                $this->currentModel(),
                previous: $e,
            ));
        }

        return $this->extractText($response);
    }

    /**
     * Make a tiny request to check the provider, key and model work.
     *
     * @return array{ok: bool, provider: ?string, model: ?string, latency_ms: int, message: string}
     */
    public function testConnection(): array
    {
        $startedAt = microtime(true);

        try {
            $this->ensureProviderReady();
            $this->completeText('You are a health check. Reply with the single word OK.', 'Health check', 2048);

            return [
                'ok' => true,
                'provider' => $this->provider,
                'model' => $this->currentModel(),
                'latency_ms' => (int) ((microtime(true) - $startedAt) * 1000),
                'message' => __(':provider replied using :model.', ['provider' => $this->catalog->label((string) $this->provider), 'model' => $this->currentModel()]),
            ];
        } catch (AiException $e) {
            return [
                'ok' => false,
                'provider' => $this->provider,
                'model' => $this->catalog->supports($this->provider) ? $this->currentModel() : null,
                'latency_ms' => (int) ((microtime(true) - $startedAt) * 1000),
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * Read-only AI configuration snapshot for site health and `php artisan ai:check`.
     * Never includes keys.
     *
     * @return array{default_provider: string, configured: bool, providers: array<string, array{configured: bool, model: string, saved_model: ?string, saved_model_retired: bool}>, last_error: ?array<string, mixed>}
     */
    public function healthSnapshot(): array
    {
        $available = $this->getAvailableProviders();
        $providers = [];

        foreach ($this->catalog->providers() as $provider) {
            $providers[$provider] = [
                'configured' => isset($available[$provider]),
                'model' => $this->catalog->resolve($provider),
                'saved_model' => $this->catalog->savedModel($provider),
                'saved_model_retired' => $this->catalog->savedModelIsRetired($provider),
            ];
        }

        $lastError = Cache::get(self::LAST_ERROR_CACHE_KEY);

        return [
            'default_provider' => $this->getDefaultProvider(),
            'configured' => isset($available[$this->getDefaultProvider()]),
            'providers' => $providers,
            'last_error' => is_array($lastError) ? $lastError : null,
        ];
    }

    /**
     * Whether the given provider (default: the current one) has its key or URL set.
     */
    public function isProviderConfigured(?string $provider = null): bool
    {
        return isset($this->getAvailableProviders()[$provider ?? $this->provider]);
    }

    /**
     * @throws AiNotConfiguredException
     */
    private function ensureProviderReady(): void
    {
        if ($this->provider === 'ollama') {
            if (empty($this->baseUrl)) {
                throw new AiNotConfiguredException(__('Ollama is not configured. Please set the base URL in Settings → Integrations.'), 'ollama');
            }

            return;
        }

        if (empty($this->apiKey)) {
            throw new AiNotConfiguredException(__('AI is not configured. Please add your API key in Settings → Integrations.'), $this->provider);
        }
    }

    /**
     * When the default provider isn't configured but another one is, use that one
     * (results report the provider actually used). An explicit setProvider() choice
     * is kept and fails instead.
     *
     * @throws AiNotConfiguredException
     */
    private function useUsableProvider(): void
    {
        if (! $this->providerExplicit && ! $this->isProviderConfigured()) {
            $available = $this->getAvailableProviders();

            if ($available !== []) {
                $this->provider = (string) array_key_first($available);
                $this->setProviderConfig();
            }
        }

        $this->ensureProviderReady();
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function buildSeoUserPrompt(array $context): string
    {
        $title = trim((string) ($context['title'] ?? ''));
        $excerpt = trim((string) ($context['excerpt'] ?? ''));
        $slug = trim((string) ($context['slug'] ?? ''));
        $postType = trim((string) ($context['post_type'] ?? 'post'));
        $content = trim(strip_tags((string) ($context['content'] ?? '')));
        $content = Str::limit($content, 4000);

        return implode("\n", array_filter([
            "Post type: {$postType}",
            $title !== '' ? "Title: {$title}" : null,
            $slug !== '' ? "Slug: {$slug}" : null,
            $excerpt !== '' ? "Excerpt: {$excerpt}" : null,
            $content !== '' ? "Content:\n{$content}" : null,
        ]));
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, string>
     */
    private function normalizeSeoPayload(array $payload): array
    {
        $allowedSchemaTypes = ['Article', 'BlogPosting', 'WebPage', 'NewsArticle'];
        $schemaType = trim((string) ($payload['seo_schema_type'] ?? ''));
        if (! in_array($schemaType, $allowedSchemaTypes, true)) {
            $schemaType = 'WebPage';
        }

        return [
            'seo_title' => $this->limitAtWord((string) ($payload['seo_title'] ?? ''), 60),
            'seo_description' => $this->limitAtWord((string) ($payload['seo_description'] ?? ''), 160),
            'seo_keywords' => Str::limit(trim((string) ($payload['seo_keywords'] ?? '')), 500, ''),
            'seo_og_title' => $this->limitAtWord((string) ($payload['seo_og_title'] ?? ''), 70),
            'seo_og_description' => $this->limitAtWord((string) ($payload['seo_og_description'] ?? ''), 200),
            'seo_schema_type' => $schemaType,
        ];
    }

    /**
     * Strip tags (keeping a space between blocks) and collapse whitespace.
     */
    private function plainText(string $html): string
    {
        return trim(preg_replace('/\s+/u', ' ', strip_tags(str_replace('<', ' <', $html))) ?? '');
    }

    /**
     * Shorten to at most $limit characters, ending on a whole word (multibyte safe).
     */
    private function limitAtWord(string $text, int $limit): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');

        if (mb_strlen($text) <= $limit) {
            return $text;
        }

        $cut = mb_substr($text, 0, $limit + 1);
        $lastSpace = mb_strrpos($cut, ' ');

        // Only back up to a space when it doesn't throw away most of the text.
        $cut = $lastSpace !== false && $lastSpace >= (int) ($limit * 0.6)
            ? mb_substr($cut, 0, $lastSpace)
            : mb_substr($text, 0, $limit);

        return rtrim($cut, " \t,;:-–—");
    }

    private function guessKeywordsFromTitle(string $title): string
    {
        $words = preg_split('/\s+/', Str::lower($title)) ?: [];
        $stopWords = ['the', 'a', 'an', 'and', 'or', 'for', 'to', 'in', 'on', 'of', 'with', 'is', 'are', 'your', 'how', 'what'];
        $keywords = [];

        foreach ($words as $word) {
            $word = preg_replace('/[^a-z0-9-]/', '', $word) ?? '';
            if (strlen($word) < 3 || in_array($word, $stopWords, true)) {
                continue;
            }
            $keywords[] = $word;
            if (count($keywords) >= 5) {
                break;
            }
        }

        return implode(', ', $keywords);
    }

    private function getSystemPrompt(string $type): string
    {
        return match ($type) {
            'post_content' => 'You are a content creation assistant. Generate well-structured blog post content including title, excerpt, and main content based on the user\'s requirements. 

IMPORTANT: Return the response in JSON format with keys: "title", "excerpt", and "content". 

For the content field:
- Generate comprehensive, detailed content that matches the requested length (if specified)
- Use double line breaks (\\n\\n) to separate paragraphs
- Make each paragraph 3-5 sentences long for longer content
- Create engaging, SEO-friendly content with proper structure
- Use simple HTML formatting when appropriate (like <strong>, <em>)
- Include relevant subheadings and detailed explanations
- Ensure the content is informative, well-researched, and valuable to readers

Example format:
{
  "title": "Your Title Here",
  "excerpt": "A brief summary of the content",
  "content": "First paragraph with 3-5 sentences introducing the topic.\\n\\nSecond paragraph with detailed information and examples.\\n\\nThird paragraph expanding on key points.\\n\\nContinue with more paragraphs to reach the desired length."
}',
            'page_content' => 'You are a web page content creation assistant. Generate professional page content including title, excerpt, and main content based on the user\'s requirements. Return the response in JSON format with keys: "title", "excerpt", and "content". Use double line breaks (\\n\\n) to separate paragraphs and make the content informative, professional, and well-structured.',
            'seo_meta' => 'You are an expert SEO specialist. Analyze the page and generate optimized metadata.

Return ONLY valid JSON with these keys:
- "seo_title": string, 30-60 characters, compelling for search results
- "seo_description": string, 120-160 characters, includes primary keyword naturally
- "seo_keywords": string, comma-separated, 3-6 relevant keywords (first is primary)
- "seo_og_title": string, social title, slightly more engaging (max 70 chars)
- "seo_og_description": string, social description (max 200 chars)
- "seo_schema_type": one of "Article", "BlogPosting", "WebPage", "NewsArticle"

Rules:
- Include the primary keyword in seo_title and seo_description
- Write for humans, avoid keyword stuffing
- Match the content topic accurately',
            default => 'You are a helpful content creation assistant. Generate content based on the user\'s requirements and return it in JSON format with appropriate keys. Use proper paragraph breaks with \\n\\n.'
        };
    }

    private function sendRequest(
        string $systemPrompt,
        string $userPrompt,
        ?int $maxTokens = null,
        ?float $temperature = null,
        bool $json = false,
    ): Response {
        $maxTokens ??= $this->getMaxTokens();
        $temperature ??= 0.7;

        return match ($this->provider) {
            'openai' => $this->sendOpenAiRequest($systemPrompt, $userPrompt, $maxTokens, $temperature, $json),
            'claude' => $this->sendClaudeRequest($systemPrompt, $userPrompt, $maxTokens),
            'gemini' => $this->sendGeminiRequest($systemPrompt, $userPrompt, $maxTokens, $temperature, $json),
            'ollama' => $this->sendOllamaRequest($systemPrompt, $userPrompt, $maxTokens, $temperature, $json),
            default => throw new AiNotConfiguredException(__('Unsupported AI provider: :provider', ['provider' => (string) $this->provider]), $this->provider)
        };
    }

    private function sendOpenAiRequest(string $systemPrompt, string $userPrompt, int $maxTokens, float $temperature, bool $json): Response
    {
        $payload = [
            'model' => $this->currentModel(),
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $userPrompt],
            ],
            'temperature' => $temperature,
            'max_tokens' => $maxTokens,
        ];

        if ($json) {
            $payload['response_format'] = ['type' => 'json_object'];
        }

        return Http::withHeaders([
            'Authorization' => 'Bearer ' . $this->apiKey,
            'Content-Type' => 'application/json',
        ])->timeout(60)->post('https://api.openai.com/v1/chat/completions', $payload);
    }

    private function sendClaudeRequest(string $systemPrompt, string $userPrompt, int $maxTokens): Response
    {
        return $this->postToClaude($this->claudePayload([
            'max_tokens' => $maxTokens,
            'system' => $systemPrompt,
            'messages' => [
                ['role' => 'user', 'content' => $userPrompt],
            ],
        ]));
    }

    /**
     * Claude request body for the current model. Current Claude models reject sampling
     * parameters such as temperature, and their thinking counts toward max_tokens, so the
     * body never carries temperature and max_tokens has a floor.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function claudePayload(array $payload): array
    {
        unset($payload['temperature'], $payload['top_p'], $payload['top_k']);

        $payload['model'] = $this->currentModel();
        $payload['max_tokens'] = max((int) ($payload['max_tokens'] ?? 0), self::CLAUDE_MIN_MAX_TOKENS);

        $modelMax = $this->catalog->maxOutputTokens('claude', $payload['model']);
        if ($modelMax !== null) {
            $payload['max_tokens'] = min($payload['max_tokens'], $modelMax);
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function postToClaude(array $payload): Response
    {
        return Http::withHeaders([
            'x-api-key' => $this->apiKey,
            'Content-Type' => 'application/json',
            'anthropic-version' => '2023-06-01',
        ])->timeout(120)->post('https://api.anthropic.com/v1/messages', $payload);
    }

    private function sendGeminiRequest(string $systemPrompt, string $userPrompt, int $maxTokens, float $temperature, bool $json): Response
    {
        $model = $this->currentModel();
        $generationConfig = [
            'temperature' => $temperature,
            'maxOutputTokens' => $maxTokens,
        ];

        if ($json) {
            $generationConfig['responseMimeType'] = 'application/json';
        }

        return Http::withHeaders([
            'Content-Type' => 'application/json',
        ])->timeout(60)
            ->post(
                "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$this->apiKey}",
                [
                    'contents' => [
                        [
                            'role' => 'user',
                            'parts' => [
                                ['text' => $systemPrompt . "\n\n" . $userPrompt],
                            ],
                        ],
                    ],
                    'generationConfig' => $generationConfig,
                ]
            );
    }

    private function sendOllamaRequest(string $systemPrompt, string $userPrompt, int $maxTokens, float $temperature, bool $json): Response
    {
        $baseUrl = $this->safeOllamaBaseUrl();
        $payload = [
            'model' => $this->currentModel(),
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $userPrompt],
            ],
            'stream' => false,
            'options' => [
                'num_predict' => $maxTokens,
                'temperature' => $temperature,
            ],
        ];

        if ($json) {
            $payload['format'] = 'json';
        }

        return Http::timeout(120)
            ->withoutRedirecting()
            ->post("{$baseUrl}/api/chat", $payload);
    }

    private function parseResponse(Response $response): array
    {
        $content = $this->extractText($response);

        // Clean the content - remove markdown code blocks if present
        $cleanedContent = $this->extractJsonFromResponse($content);

        // Try to parse as JSON first
        $parsedContent = json_decode($cleanedContent, true);

        if (json_last_error() === JSON_ERROR_NONE && is_array($parsedContent)) {
            // Handle nested structure if present
            if (isset($parsedContent[0]) && is_array($parsedContent[0])) {
                $parsedContent = $parsedContent[0];
            }

            // Ensure we have the required keys
            return [
                'title' => $parsedContent['title'] ?? 'Generated Title',
                'excerpt' => $parsedContent['excerpt'] ?? 'Generated excerpt from AI',
                'content' => $parsedContent['content'] ?? $content,
            ];
        }

        // Log parsing failure for debugging
        Log::warning('AI response JSON parsing failed', [
            'provider' => $this->provider,
            'json_error' => json_last_error_msg(),
            'content_preview' => substr($cleanedContent, 0, 200),
        ]);

        // If not valid JSON, try to structure the content better
        $lines = explode("\n", trim($content));
        $lines = array_filter($lines, fn ($line) => ! empty(trim($line)));

        if (count($lines) >= 2) {
            // Use first line as title, create excerpt and content from remaining
            $title = trim($lines[0]);
            $contentLines = array_slice($lines, 1);
            $fullContent = implode("\n\n", $contentLines);

            // Create excerpt from first sentence or first 150 characters
            $sentences = preg_split('/[.!?]+/', $fullContent);
            $excerpt = trim($sentences[0] ?? '');
            if (strlen($excerpt) > 150) {
                $excerpt = substr($excerpt, 0, 150) . '...';
            }

            return [
                'title' => $title,
                'excerpt' => $excerpt ?: 'Generated excerpt from AI',
                'content' => $fullContent,
            ];
        }

        // Fallback for single paragraph content
        return [
            'title' => 'Generated Title',
            'excerpt' => 'Generated excerpt from AI',
            'content' => $content,
        ];
    }

    /**
     * The reply text from a provider response.
     *
     * @throws AiProviderException on an HTTP error or an empty reply
     */
    private function extractText(Response $response): string
    {
        if (! $response->successful()) {
            $providerError = data_get($response->json(), 'error.message', data_get($response->json(), 'error'));

            throw $this->recordFailure(new AiProviderException(
                $this->parseApiError($response),
                $this->provider,
                $this->currentModel(),
                $response->status(),
            ), is_string($providerError) ? Str::limit($providerError, 300) : null);
        }

        $data = $response->json() ?? [];

        $content = match ($this->provider) {
            'openai' => (string) data_get($data, 'choices.0.message.content', ''),
            'claude' => $this->extractClaudeText($data),
            'gemini' => $this->extractGeminiContent($data),
            'ollama' => (string) data_get($data, 'message.content', ''),
            default => '',
        };

        if (trim($content) === '') {
            throw $this->recordFailure(new AiProviderException(
                __('The AI provider returned an empty reply.'),
                $this->provider,
                $this->currentModel(),
                $response->status(),
            ));
        }

        return $content;
    }

    /**
     * Claude replies can start with thinking blocks; the answer is in the text blocks.
     *
     * @param  array<string, mixed>  $data
     */
    private function extractClaudeText(array $data): string
    {
        $text = '';

        foreach ((array) ($data['content'] ?? []) as $block) {
            if (is_array($block) && ($block['type'] ?? null) === 'text') {
                $text .= (string) ($block['text'] ?? '');
            }
        }

        return $text;
    }

    /**
     * Remember the failure for site health, then hand the exception back to throw.
     */
    private function recordFailure(AiProviderException $exception, ?string $providerError = null): AiProviderException
    {
        Cache::put(self::LAST_ERROR_CACHE_KEY, [
            'provider' => $exception->provider,
            'model' => $exception->model,
            'status' => $exception->status,
            'message' => $exception->getMessage(),
            'at' => now()->toIso8601String(),
        ], now()->addDays(7));

        Log::warning('AI provider call failed', [
            'provider' => $exception->provider,
            'model' => $exception->model,
            'status' => $exception->status,
            'error' => $exception->getMessage(),
            // The provider's own wording tells an invalid key apart from a key without access.
            'provider_error' => $providerError,
        ]);

        return $exception;
    }

    /**
     * Extract content from Gemini API response, handling various response formats
     */
    private function extractGeminiContent(array $data): string
    {
        // Standard response path
        $text = $data['candidates'][0]['content']['parts'][0]['text'] ?? null;

        if ($text !== null) {
            return $text;
        }

        // Try alternative paths Gemini might use
        if (isset($data['candidates'][0]['content']['parts'])) {
            $parts = $data['candidates'][0]['content']['parts'];
            foreach ($parts as $part) {
                if (isset($part['text'])) {
                    return $part['text'];
                }
            }
        }

        // If response is directly in candidates
        if (isset($data['candidates'][0]['text'])) {
            return $data['candidates'][0]['text'];
        }

        // Log unexpected format.
        Log::error('Unexpected Gemini response format', [
            'data_keys' => array_keys($data),
            'candidates' => $data['candidates'] ?? 'not set',
        ]);

        return '';
    }

    /**
     * Extract JSON from AI response, handling markdown code blocks, arrays, and extra text
     */
    private function extractJsonFromResponse(string $content): string
    {
        $content = trim($content);

        // Remove markdown code blocks (```json ... ``` or ``` ... ```)
        if (preg_match('/```(?:json)?\s*([\s\S]*?)\s*```/s', $content, $matches)) {
            $content = trim($matches[1]);
        }

        // Check if content starts with [ (array) - Gemini sometimes wraps response in array
        if (str_starts_with($content, '[')) {
            $decoded = json_decode($content, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded) && ! empty($decoded)) {
                // If it's an array, get the first element
                $firstElement = $decoded[0] ?? $decoded;
                if (is_array($firstElement)) {
                    return json_encode($firstElement);
                }
            }
        }

        // Find JSON object boundaries (first { to last })
        $firstBrace = strpos($content, '{');
        $lastBrace = strrpos($content, '}');

        if ($firstBrace !== false && $lastBrace !== false && $lastBrace > $firstBrace) {
            $content = substr($content, $firstBrace, $lastBrace - $firstBrace + 1);
        }

        return $content;
    }

    /**
     * Parse API error response into user-friendly message
     */
    private function parseApiError(Response $response): string
    {
        $statusCode = $response->status();
        $body = $response->json() ?? [];

        // Handle OpenAI errors
        if (isset($body['error']['message'])) {
            $errorMessage = $body['error']['message'];
            $errorType = $body['error']['type'] ?? '';

            // Map common error types to user-friendly messages
            if (preg_match('/api[ _-]?key/i', $errorMessage) === 1) {
                return __('The :provider API key was rejected. Check it in Settings → Integrations.', ['provider' => $this->catalog->label((string) $this->provider)]);
            }

            // A valid key can still be refused, e.g. by an IP allowlist or missing project permissions.
            if ($statusCode === 401 || $statusCode === 403) {
                return __(':provider refused the request: :message', [
                    'provider' => $this->catalog->label((string) $this->provider),
                    'message' => $this->truncateMessage($errorMessage),
                ]);
            }

            if ($statusCode === 404 || $errorType === 'not_found_error') {
                return $this->modelNotFoundMessage();
            }

            if ($errorType === 'insufficient_quota') {
                return __('AI service quota exceeded. Please try again later or contact the administrator.');
            }

            if ($errorType === 'rate_limit_error') {
                return __('Too many requests. Please wait a moment and try again.');
            }

            return __('AI service error: :message', ['message' => $this->truncateMessage($errorMessage)]);
        }

        // Handle Gemini errors
        if (isset($body['error']['message']) && $this->provider === 'gemini') {
            $errorMessage = $body['error']['message'];
            if (preg_match('/api[ _-]?key/i', $errorMessage) === 1) {
                return __('Gemini API key is invalid. Please check your API key in settings.');
            }

            return __('Gemini error: :message', ['message' => $this->truncateMessage($errorMessage)]);
        }

        // Handle Ollama errors
        if ($this->provider === 'ollama') {
            if (isset($body['error'])) {
                $errorMessage = is_string($body['error']) ? $body['error'] : ($body['error']['message'] ?? 'Unknown error');

                if (str_contains($errorMessage, 'model') && str_contains($errorMessage, 'not found')) {
                    return __('Ollama model not found. Please ensure the model is installed (run: ollama pull :model)', [
                        'model' => $this->currentModel(),
                    ]);
                }

                return __('Ollama error: :message', ['message' => $this->truncateMessage($errorMessage)]);
            }

            // Connection refused or timeout
            if ($statusCode === 0) {
                return __('Cannot connect to Ollama. Please ensure Ollama is running at :url', ['url' => $this->baseUrl]);
            }
        }

        // Handle HTTP status codes
        return match ($statusCode) {
            401 => __('AI service authentication failed. Please contact the administrator.'),
            404 => $this->modelNotFoundMessage(),
            403 => __('AI service access denied. Please contact the administrator.'),
            429 => __('Too many requests. Please wait a moment and try again.'),
            500, 502, 503 => __('AI service is temporarily unavailable. Please try again later.'),
            default => __('AI service request failed. Please try again.'),
        };
    }

    private function modelNotFoundMessage(): string
    {
        return __('The model ":model" is not available from :provider. Choose another model in Settings → Integrations.', [
            'model' => $this->currentModel(),
            'provider' => $this->catalog->label((string) $this->provider),
        ]);
    }

    /**
     * Truncate error message to a reasonable length
     */
    private function truncateMessage(string $message, int $maxLength = 100): string
    {
        if (strlen($message) <= $maxLength) {
            return $message;
        }

        return substr($message, 0, $maxLength) . '...';
    }

    /**
     * Modify text based on user instruction
     */
    public function modifyText(string $text, string $instruction): string
    {
        $this->ensureProviderReady();

        try {
            $systemPrompt = 'You are a helpful writing assistant. Your task is to modify the given text according to the user\'s instruction.

IMPORTANT RULES:
- Only return the modified text, nothing else
- Do not add any explanations, introductions, or conclusions
- Do not wrap the response in quotes or any other formatting
- Preserve any HTML tags that are present in the original text
- Keep the same general format (if it\'s a paragraph, return a paragraph)';

            $userPrompt = "Instruction: {$instruction}\n\nText to modify:\n{$text}";

            $response = $this->sendRequest($systemPrompt, $userPrompt);

            return $this->parseTextResponse($response);
        } catch (\Exception $e) {
            Log::error('AI Text Modification Error', [
                'provider' => $this->provider,
                'error' => $e->getMessage(),
                'text' => substr($text, 0, 100) . '...',
            ]);

            throw $e;
        }
    }

    /**
     * Parse response for simple text modification (not JSON)
     */
    private function parseTextResponse(Response $response): string
    {
        $content = $this->extractText($response);

        // Clean up the response - remove any quotes wrapping the text
        $content = trim($content);
        $content = preg_replace('/^["\']|["\']$/', '', $content);

        return $content;
    }

    public function getAvailableProviders(): array
    {
        $providers = [];

        if (config('settings.ai_openai_api_key') ?: config('ai.openai.api_key')) {
            $providers['openai'] = 'OpenAI';
        }

        if (config('settings.ai_claude_api_key') ?: config('ai.anthropic.api_key')) {
            $providers['claude'] = 'Claude (Anthropic)';
        }

        if (config('settings.ai_gemini_api_key') ?: config('ai.gemini.api_key')) {
            $providers['gemini'] = 'Gemini (Google)';
        }

        if (config('settings.ai_ollama_base_url') ?: config('ai.ollama.base_url')) {
            $providers['ollama'] = 'Ollama (Local)';
        }

        return $providers;
    }

    public function isConfigured(): bool
    {
        return ! empty($this->getAvailableProviders());
    }

    public function getDefaultProvider(): string
    {
        return config('settings.ai_default_provider', 'openai');
    }

    public function getMaxTokens(): int
    {
        return (int) config('settings.ai_max_tokens', 4096);
    }

    /**
     * Image sizes accepted by OpenAI's GPT Image models.
     */
    public const IMAGE_SIZES = ['1024x1024', '1536x1024', '1024x1536', 'auto'];

    /**
     * Older DALL-E sizes mapped to the closest GPT Image size.
     */
    private const LEGACY_IMAGE_SIZES = [
        '1792x1024' => '1536x1024',
        '1024x1792' => '1024x1536',
        '512x512' => '1024x1024',
        '256x256' => '1024x1024',
    ];

    /**
     * Generate an image with OpenAI's image model (gpt-image-2.5-flare by default).
     *
     * GPT Image models return the image as base64 (`b64_json`); pass the result to
     * storeGeneratedImage() to save it, whichever form the provider returns.
     *
     * @param  string  $prompt  Description of the image to generate
     * @param  string  $size  1024x1024, 1536x1024 (landscape), 1024x1536 (portrait) or auto; DALL-E sizes are mapped
     * @return array{b64_json: string|null, url: string|null, format: string, revised_prompt: string}|null
     */
    public function generateImage(string $prompt, string $size = '1024x1024'): ?array
    {
        // Image generation only works with OpenAI
        $apiKey = config('settings.ai_openai_api_key') ?: config('ai.openai.api_key');

        if (empty($apiKey)) {
            Log::warning('Image generation skipped: OpenAI API key not configured');

            return null;
        }

        $format = 'webp';

        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $apiKey,
                'Content-Type' => 'application/json',
            ])->timeout(120)
                ->post('https://api.openai.com/v1/images/generations', [
                    'model' => $this->getImageModel(),
                    'prompt' => $prompt,
                    'n' => 1,
                    'size' => $this->normalizeImageSize($size),
                    'quality' => 'medium',
                    'output_format' => $format,
                ]);

            if (! $response->successful()) {
                Log::error('Image generation failed', [
                    'model' => $this->getImageModel(),
                    'status' => $response->status(),
                    'error' => $response->json(),
                ]);

                return null;
            }

            $image = $response->json('data.0') ?? [];
            $b64 = $image['b64_json'] ?? null;
            $url = $image['url'] ?? null;

            if (empty($b64) && empty($url)) {
                Log::error('Image generation returned no image', ['model' => $this->getImageModel()]);

                return null;
            }

            return [
                'b64_json' => $b64 ?: null,
                'url' => $url ?: null,
                'format' => $format,
                'revised_prompt' => $image['revised_prompt'] ?? $prompt,
            ];
        } catch (Exception $e) {
            Log::error('Image generation error', [
                'error' => $e->getMessage(),
                'prompt' => substr($prompt, 0, 100),
            ]);

            return null;
        }
    }

    /**
     * The OpenAI image model: admin setting first, then config/ai.php.
     */
    public function getImageModel(): string
    {
        return config('settings.ai_openai_image_model') ?: config('ai.openai.image_model', 'gpt-image-2.5-flare');
    }

    /**
     * Map a requested size to one the image model accepts.
     */
    public function normalizeImageSize(string $size): string
    {
        if (in_array($size, self::IMAGE_SIZES, true)) {
            return $size;
        }

        return self::LEGACY_IMAGE_SIZES[$size] ?? '1024x1024';
    }

    /**
     * Save a generateImage() result to public storage, from base64 or a URL.
     *
     * @param  array{b64_json?: string|null, url?: string|null, format?: string}  $result
     * @param  string  $storagePath  Path relative to storage/app/public
     * @return string|null The public URL of the stored image
     */
    public function storeGeneratedImage(array $result, string $storagePath = 'posts/images'): ?string
    {
        if (! empty($result['b64_json'])) {
            $bytes = base64_decode($result['b64_json'], true);

            // Only store real image bytes.
            if ($bytes === false || @getimagesizefromstring($bytes) === false) {
                Log::error('Generated image could not be decoded');

                return null;
            }

            $extension = in_array($result['format'] ?? '', ['png', 'jpeg', 'webp'], true) ? $result['format'] : 'png';
            $fullPath = $storagePath . '/ai_' . uniqid() . '.' . ($extension === 'jpeg' ? 'jpg' : $extension);

            \Illuminate\Support\Facades\Storage::disk('public')->put($fullPath, $bytes);

            return asset('storage/' . $fullPath);
        }

        if (! empty($result['url'])) {
            return $this->downloadAndStoreImage($result['url'], $storagePath);
        }

        return null;
    }

    /**
     * Download an image from URL and store it locally
     *
     * @param  string  $imageUrl  A temporary image URL returned by an image provider
     * @param  string  $storagePath  Path relative to storage/app/public
     * @return string|null  The public URL of the stored image
     */
    public function downloadAndStoreImage(string $imageUrl, string $storagePath = 'posts/images'): ?string
    {
        try {
            $response = Http::timeout(60)->get($imageUrl);

            if (! $response->successful()) {
                Log::error('Failed to download generated image', ['url' => $imageUrl]);

                return null;
            }

            $imageContent = $response->body();
            $fileName = 'ai_' . uniqid() . '.png';
            $fullPath = $storagePath . '/' . $fileName;

            // Ensure directory exists
            $directory = storage_path('app/public/' . $storagePath);
            if (! file_exists($directory)) {
                mkdir($directory, 0755, true);
            }

            // Store the image
            \Illuminate\Support\Facades\Storage::disk('public')->put($fullPath, $imageContent);

            // Use asset() helper to get URL with correct host/port from current request
            return asset('storage/' . $fullPath);
        } catch (Exception $e) {
            Log::error('Failed to store generated image', [
                'error' => $e->getMessage(),
                'url' => $imageUrl,
            ]);

            return null;
        }
    }

    /**
     * Check if image generation is available
     */
    public function canGenerateImages(): bool
    {
        return ! empty(config('settings.ai_openai_api_key') ?: config('ai.openai.api_key'));
    }

    /**
     * Multi-turn chat completion using the configured default provider.
     *
     * @param  array<int, array{role: string, content: string}>  $messages
     */
    public function chatCompletion(array $messages, ?float $temperature = null, ?int $maxTokens = null): string
    {
        $this->useUsableProvider();

        $temperature ??= 0.7;
        $maxTokens ??= min($this->getMaxTokens(), 8000);

        $response = match ($this->provider) {
            'openai' => $this->sendOpenAiChatRequest($messages, $temperature, $maxTokens),
            'claude' => $this->sendClaudeChatRequest($messages, $temperature, $maxTokens),
            'gemini' => $this->sendGeminiChatRequest($messages, $temperature, $maxTokens),
            'ollama' => $this->sendOllamaChatRequest($messages, $temperature, $maxTokens),
            default => throw new AiNotConfiguredException(__('Unsupported AI provider: :provider', ['provider' => (string) $this->provider]), $this->provider),
        };

        return trim($this->extractText($response));
    }

    /**
     * @param  array<int, array{role: string, content: string}>  $messages
     */
    private function sendOpenAiChatRequest(array $messages, float $temperature, int $maxTokens): Response
    {
        $model = $this->currentModel();

        return Http::withHeaders([
            'Authorization' => 'Bearer '.$this->apiKey,
            'Content-Type' => 'application/json',
        ])->timeout(60)->post('https://api.openai.com/v1/chat/completions', [
            'model' => $model,
            'messages' => $messages,
            'temperature' => $temperature,
            'max_tokens' => $maxTokens,
        ]);
    }

    /**
     * @param  array<int, array{role: string, content: string}>  $messages
     */
    private function sendClaudeChatRequest(array $messages, float $temperature, int $maxTokens): Response
    {
        $system = '';
        $conversation = [];

        foreach ($messages as $message) {
            if ($message['role'] === 'system') {
                $system = $message['content'];

                continue;
            }

            $conversation[] = [
                'role' => $message['role'] === 'assistant' ? 'assistant' : 'user',
                'content' => $message['content'],
            ];
        }

        // $temperature is accepted for a uniform signature; claudePayload() drops it.
        $payload = [
            'max_tokens' => $maxTokens,
            'messages' => $conversation,
        ];

        if ($system !== '') {
            $payload['system'] = $system;
        }

        return $this->postToClaude($this->claudePayload($payload));
    }

    /**
     * @param  array<int, array{role: string, content: string}>  $messages
     */
    private function sendGeminiChatRequest(array $messages, float $temperature, int $maxTokens): Response
    {
        $model = $this->currentModel();
        $contents = [];

        foreach ($messages as $message) {
            if ($message['role'] === 'system') {
                $contents[] = [
                    'role' => 'user',
                    'parts' => [['text' => $message['content']]],
                ];
                $contents[] = [
                    'role' => 'model',
                    'parts' => [['text' => 'Understood.']],
                ];

                continue;
            }

            $contents[] = [
                'role' => $message['role'] === 'assistant' ? 'model' : 'user',
                'parts' => [['text' => $message['content']]],
            ];
        }

        return Http::withHeaders([
            'Content-Type' => 'application/json',
        ])->timeout(60)->post(
            "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$this->apiKey}",
            [
                'contents' => $contents,
                'generationConfig' => [
                    'temperature' => $temperature,
                    'maxOutputTokens' => $maxTokens,
                ],
            ]
        );
    }

    /**
     * The configured Ollama base URL, refused when it points somewhere the server
     * must not send requests (cloud metadata, a path on another service, ...).
     *
     * @throws Exception
     */
    private function safeOllamaBaseUrl(): string
    {
        $baseUrl = (string) $this->baseUrl;

        if ($error = app(OllamaUrlValidator::class)->validate($baseUrl)) {
            Log::warning('Ollama request blocked: unsafe base URL', ['error' => $error]);

            throw new Exception($error);
        }

        return rtrim($baseUrl, '/');
    }

    /**
     * @param  array<int, array{role: string, content: string}>  $messages
     */
    private function sendOllamaChatRequest(array $messages, float $temperature, int $maxTokens): Response
    {
        $model = $this->currentModel();
        $baseUrl = $this->safeOllamaBaseUrl();

        return Http::timeout(120)->withoutRedirecting()->post("{$baseUrl}/api/chat", [
            'model' => $model,
            'messages' => $messages,
            'stream' => false,
            'options' => [
                'num_predict' => $maxTokens,
                'temperature' => $temperature,
            ],
        ]);
    }
}
