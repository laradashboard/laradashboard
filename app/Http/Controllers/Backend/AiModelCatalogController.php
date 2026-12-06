<?php

declare(strict_types=1);

namespace App\Http\Controllers\Backend;

use App\Enums\ActionType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Setting\StoreAiModelRequest;
use App\Http\Requests\Setting\UpdateAiModelRequest;
use App\Models\Setting;
use App\Services\Ai\AiModelCatalog;
use App\Services\Ai\AiModelCatalogOverrides;
use Illuminate\Contracts\Support\Renderable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Settings → AI Models: add, hide, retire and pick default models per provider on top of
 * the list shipped in config/ai.php.
 */
class AiModelCatalogController extends Controller
{
    public function __construct(
        private readonly AiModelCatalog $catalog,
        private readonly AiModelCatalogOverrides $overrides,
    ) {
    }

    public function index(): Renderable
    {
        $this->authorize('manage', Setting::class);

        $this->setBreadcrumbTitle(__('AI Models'))
            ->setBreadcrumbIcon('lucide:sparkles');

        return $this->renderViewWithBreadcrumbs('backend.pages.settings.ai-models.index', [
            'catalog' => $this->catalog,
            'providers' => $this->catalog->managedProviders(),
        ]);
    }

    public function store(StoreAiModelRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $label = ($data['label'] ?? '') !== '' ? $data['label'] : $data['model'];

        $this->overrides->addModel($data['provider'], $data['model'], $label, $data['max_output'] ?? null);
        $this->log('added', $data['provider'], $data['model']);

        return $this->backTo($data['provider'], __(':model was added.', ['model' => $data['model']]));
    }

    public function update(UpdateAiModelRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $provider = (string) $data['provider'];
        $model = (string) $data['model'];
        $action = (string) $data['action'];

        match ($action) {
            'hide' => $this->overrides->setHidden($provider, $model, true),
            'show' => $this->overrides->setHidden($provider, $model, false),
            'retire' => $this->overrides->setRetired($provider, $model, true),
            'restore' => $this->overrides->setRetired($provider, $model, false),
            'make_default' => $this->overrides->setDefault($provider, $model),
            'delete' => $this->overrides->removeModel($provider, $model),
            // Unreachable: UpdateAiModelRequest only accepts the actions above.
            default => throw new \InvalidArgumentException("Unknown AI model action: {$action}"),
        };

        $this->log($action, $provider, $model);

        $messages = [
            'hide' => __(':model is hidden from the model pickers.', ['model' => $model]),
            'show' => __(':model is offered again.', ['model' => $model]),
            'retire' => __(':model is marked as retired.', ['model' => $model]),
            'restore' => __(':model is no longer marked as retired.', ['model' => $model]),
            'make_default' => __(':model is now the default.', ['model' => $model]),
            'delete' => __(':model was deleted.', ['model' => $model]),
        ];

        return $this->backTo($provider, $messages[$action]);
    }

    public function reset(Request $request): RedirectResponse
    {
        $this->authorize('manage', Setting::class);
        $provider = (string) $request->validate([
            'provider' => ['required', 'string', Rule::in($this->catalog->managedProviders())],
        ])['provider'];

        $this->overrides->reset($provider);
        $this->log('reset', $provider, null);

        return $this->backTo($provider, __('The :provider list is back to the built-in models.', ['provider' => $this->catalog->label($provider)]));
    }

    public function autoSwap(Request $request): RedirectResponse
    {
        $this->authorize('manage', Setting::class);
        $enabled = $request->boolean('enabled');

        $this->overrides->setAutoSwap($enabled);
        $this->storeActionLog(ActionType::UPDATED, ['ai_models' => ['replace_retired_models' => $enabled]]);

        return redirect()->route('admin.settings.ai-models.index')->with('success', $enabled
            ? __('Retired models will be replaced with the provider default.')
            : __('Retired models will be called as saved, even if the provider rejects them.'));
    }

    private function log(string $action, string $provider, ?string $model): void
    {
        $this->storeActionLog(ActionType::UPDATED, [
            'ai_models' => ['action' => $action, 'provider' => $provider, 'model' => $model],
        ]);
    }

    private function backTo(string $provider, string $message): RedirectResponse
    {
        return redirect()
            ->to(route('admin.settings.ai-models.index').'#ai-models-'.$provider)
            ->with('success', $message);
    }
}
