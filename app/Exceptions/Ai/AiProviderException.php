<?php

declare(strict_types=1);

namespace App\Exceptions\Ai;

/**
 * The provider was reached (or should have been) but did not return a usable reply:
 * HTTP error, unknown model, timeout, empty reply or unparseable output.
 */
class AiProviderException extends AiException
{
    public function __construct(
        string $message,
        ?string $provider = null,
        ?string $model = null,
        public readonly ?int $status = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $provider, $model, $previous);
    }
}
