<?php

declare(strict_types=1);

namespace App\Exceptions\Ai;

/**
 * No usable AI provider: missing API key, missing Ollama URL, or unknown provider.
 */
class AiNotConfiguredException extends AiException
{
}
