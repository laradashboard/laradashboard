<?php

declare(strict_types=1);

namespace App\Ai\Data;

/**
 * SEO metadata plus where it came from, so callers can tell AI output from a fallback.
 */
readonly class SeoMetaResult
{
    public const SOURCE_AI = 'ai';

    public const SOURCE_FALLBACK = 'fallback';

    /**
     * @param  array<string, string>  $fields  seo_title, seo_description, seo_keywords, seo_og_title, seo_og_description, seo_schema_type
     */
    public function __construct(
        public array $fields,
        public string $source,
        public ?string $provider = null,
        public ?string $model = null,
        public ?string $warning = null,
    ) {
    }

    public function isFallback(): bool
    {
        return $this->source === self::SOURCE_FALLBACK;
    }

    /**
     * @return array{source: string, provider: ?string, model: ?string, warning: ?string}
     */
    public function meta(): array
    {
        return [
            'source' => $this->source,
            'provider' => $this->provider,
            'model' => $this->model,
            'warning' => $this->warning,
        ];
    }
}
