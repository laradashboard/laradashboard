<?php

declare(strict_types=1);

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Http\Requests\Setting\TestAiConnectionRequest;
use App\Services\AiContentGeneratorService;
use Illuminate\Http\JsonResponse;

class AiSettingsController extends Controller
{
    /**
     * Send a tiny request to one provider with its saved key and model.
     */
    public function testConnection(TestAiConnectionRequest $request, AiContentGeneratorService $aiService): JsonResponse
    {
        $result = $aiService->setProvider($request->validated('provider'))->testConnection();

        return response()->json($result, $result['ok'] ? 200 : 422);
    }
}
