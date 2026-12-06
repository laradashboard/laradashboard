<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Ai\Actions\GenerateSeoMetaAction;
use App\Mcp\Attributes\McpToolMeta;
use App\Mcp\Tools\Concerns\InteractsWithMcpAuthorization;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Name('generate-seo-meta')]
#[Description('Generate and save SEO meta (title, description, keywords, social title and description, schema type) for an existing post with the default AI provider. Returns an error and saves nothing when AI is unavailable, unless allow_fallback is true. The result says which provider and model were used, and source is "ai" or "fallback".')]
#[McpToolMeta(ability: 'mcp:posts.write', permission: 'post.edit', group: 'Content')]
class GenerateSeoMetaTool extends Tool
{
    use InteractsWithMcpAuthorization;

    public function __construct(
        protected GenerateSeoMetaAction $generateSeoMetaAction
    ) {
    }

    public function handle(Request $request): Response
    {
        if ($response = $this->authorizeMcpAbility('mcp:posts.update', 'post.edit')) {
            return $response;
        }

        $validated = $request->validate([
            'post_id' => ['required', 'integer', 'min:1'],
            'allow_fallback' => ['sometimes', 'boolean'],
        ]);

        $result = $this->generateSeoMetaAction->handle([
            'post_id' => (int) $validated['post_id'],
            'allow_fallback' => (bool) ($validated['allow_fallback'] ?? false),
        ]);

        if (! $result->isSuccess()) {
            return Response::error($result->message);
        }

        return Response::json([
            'message' => $result->message,
            'data' => $result->data,
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'post_id' => $schema->integer()
                ->description('The post ID to generate SEO metadata for.')
                ->required(),
            'allow_fallback' => $schema->boolean()
                ->description('When AI is unavailable, save metadata built from the title and content instead of returning an error. Default false.'),
        ];
    }
}
