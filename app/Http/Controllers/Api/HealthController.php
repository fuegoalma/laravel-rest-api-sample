<?php

namespace App\Http\Controllers\Api;

use App\Contracts\Service\HealthServiceInterface;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

class HealthController extends Controller
{
    public function __construct(
        private readonly HealthServiceInterface $service,
    ) {
    }

    public function index(): JsonResponse
    {
        $result = $this->service->check();

        return response()->json($result->toArray(), $result->healthy ? 200 : 503);
    }
}
