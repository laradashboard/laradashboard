<?php

declare(strict_types=1);

namespace App\Ai\Actions;

use App\Ai\Contracts\AiActionInterface;
use App\Ai\Data\AiResult;
use App\Ai\Data\SeoMetaResult;
use App\Exceptions\Ai\AiException;
use App\Models\Post;
use App\Services\AiContentGeneratorService;
use App\Services\Builder\PostBuilderService;

/**
 * AI Action to generate SEO meta data for a post.
 *
 * Uses the default AI provider through AiContentGeneratorService. When AI is unavailable
 * it fails and saves nothing, unless the caller passes allow_fallback=true.
 */
class GenerateSeoMetaAction implements AiActionInterface
{
    public function __construct(
        private readonly PostBuilderService $postBuilderService,
        private readonly AiContentGeneratorService $aiService,
    ) {
    }

    public static function name(): string
    {
        return 'posts.generate_seo';
    }

    public static function description(): string
    {
        return 'Generate SEO meta title and description for an existing post';
    }

    public static function payloadSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['post_id'],
            'properties' => [
                'post_id' => [
                    'type' => 'integer',
                    'description' => 'The ID of the post to generate SEO for',
                ],
                'allow_fallback' => [
                    'type' => 'boolean',
                    'description' => 'Save metadata built from the title and content when AI is unavailable. Default false.',
                ],
            ],
        ];
    }

    public static function permission(): ?string
    {
        return 'post.edit';
    }

    public function handle(array $payload): AiResult
    {
        $postId = $payload['post_id'] ?? null;

        if (! $postId) {
            return AiResult::failed(__('Post ID is required.'));
        }

        $post = Post::find($postId);

        if (! $post) {
            return AiResult::failed(__('Post not found.'));
        }

        $context = [
            'title' => (string) $post->title,
            'content' => (string) ($post->content ?? ''),
            'excerpt' => (string) ($post->excerpt ?? ''),
            'slug' => (string) ($post->slug ?? ''),
            'post_type' => (string) ($post->post_type ?? 'post'),
        ];

        try {
            $result = $this->aiService->seoMeta($context);
        } catch (AiException $e) {
            if (! filter_var($payload['allow_fallback'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                return AiResult::failed(
                    __('SEO meta was not generated, nothing was saved: :error', ['error' => $e->getMessage()]),
                    ['post_id' => $post->id, 'provider' => $e->provider, 'model' => $e->model],
                );
            }

            $result = $this->aiService->fallbackSeoMeta($context, $e->getMessage());
        }

        // saveSeoMeta() clears keys it isn't given, so keep canonical, robots and anything else already set.
        $this->postBuilderService->saveSeoMeta(
            $post,
            array_merge($this->postBuilderService->getSeoMetaForBuilder($post), $result->fields),
        );

        return AiResult::success(
            message: $result->isFallback()
                ? __('AI was unavailable, so SEO meta was built from the post title and content: :reason', ['reason' => (string) $result->warning])
                : __('SEO meta generated successfully.'),
            data: ['post_id' => $post->id] + $result->fields + $result->meta(),
            actions: [
                __('Edit Post') => route('admin.posts.edit', ['postType' => $post->post_type, 'post' => $post->id]),
            ],
            completedSteps: $this->completedSteps($result),
        );
    }

    /**
     * @return list<string>
     */
    private function completedSteps(SeoMetaResult $result): array
    {
        if ($result->isFallback()) {
            return [__('AI unavailable'), __('Built SEO meta from title and content')];
        }

        return [
            __('Analyzed post content'),
            __('Generated SEO meta title'),
            __('Generated SEO meta description'),
        ];
    }
}
