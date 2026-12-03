<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Voice\ProviderManager;
use Illuminate\Http\JsonResponse;

class HealthController extends Controller
{
    public function __invoke(ProviderManager $providers): JsonResponse
    {
        return response()->json([
            'status' => 'ok',
            'providers' => $providers->availableProviders(),
        ]);
    }
}
