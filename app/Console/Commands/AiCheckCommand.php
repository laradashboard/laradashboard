<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Ai\AiModelCatalog;
use App\Services\AiContentGeneratorService;
use Illuminate\Console\Command;

class AiCheckCommand extends Command
{
    protected $signature = 'ai:check
        {provider? : openai, claude, gemini or ollama (default: the default provider)}
        {--all : Check every configured provider}
        {--offline : Show the configuration only, without calling any provider}';

    protected $description = 'Show the AI configuration and send a short test request to the AI provider';

    public function handle(AiContentGeneratorService $aiService, AiModelCatalog $catalog): int
    {
        $snapshot = $aiService->healthSnapshot();

        $this->table(
            ['Provider', 'Configured', 'Model used', 'Saved model', 'Default'],
            collect($snapshot['providers'])->map(fn (array $row, string $provider): array => [
                $catalog->label($provider),
                $row['configured'] ? 'yes' : 'no',
                $row['model'],
                $row['saved_model'] === null ? '-' : $row['saved_model'].($row['saved_model_retired'] ? ' (retired)' : ''),
                $provider === $snapshot['default_provider'] ? 'yes' : '',
            ])->values()->all(),
        );

        if ($snapshot['last_error'] !== null) {
            $this->warn(sprintf(
                'Last AI error (%s): %s',
                $snapshot['last_error']['at'] ?? 'unknown time',
                $snapshot['last_error']['message'] ?? '',
            ));
        }

        if ($this->option('offline')) {
            return self::SUCCESS;
        }

        $providers = $this->providersToCheck($snapshot, $catalog);

        if ($providers === []) {
            $this->error('No AI provider is configured. Add an API key in Settings → Integrations.');

            return self::FAILURE;
        }

        $failed = false;

        foreach ($providers as $provider) {
            $result = app(AiContentGeneratorService::class)->setProvider($provider)->testConnection();
            $line = sprintf('%s · %s · %d ms · %s', $catalog->label($provider), $result['model'] ?? '-', $result['latency_ms'], $result['message']);

            if ($result['ok']) {
                $this->info('OK    '.$line);
            } else {
                $failed = true;
                $this->error('FAIL  '.$line);
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @param  array{default_provider: string, providers: array<string, array{configured: bool}>}  $snapshot
     * @return list<string>
     */
    private function providersToCheck(array $snapshot, AiModelCatalog $catalog): array
    {
        if ($this->option('all')) {
            return array_keys(array_filter($snapshot['providers'], fn (array $row): bool => $row['configured']));
        }

        $provider = (string) ($this->argument('provider') ?: $snapshot['default_provider']);

        if (! $catalog->supports($provider)) {
            $this->error("Unknown provider \"{$provider}\". Use openai, claude, gemini or ollama.");

            return [];
        }

        return [$provider];
    }
}
