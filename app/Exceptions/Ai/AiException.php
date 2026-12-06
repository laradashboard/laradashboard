<?php

declare(strict_types=1);

namespace App\Exceptions\Ai;

use RuntimeException;

/**
 * Base class for AI failures that callers are expected to handle.
 *
 * Extends RuntimeException (and so \Exception) so existing `catch (Exception)`
 * blocks keep working.
 */
abstract class AiException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?string $provider = null,
        public readonly ?string $model = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
