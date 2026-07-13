<?php

namespace App\Http\Controllers\Api;

use App\Contracts\Service\AuthServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RefreshTokenRequest;
use App\Http\Requests\User\UserCreateRequest;
use Illuminate\Http\JsonResponse;

class AuthController extends Controller
{
    public function __construct(
        private readonly AuthServiceInterface $service,
    ) {
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $tokens = $this->service->login($request->validated('email'), $request->validated('password'));

        return response()->json($tokens->toArray());
    }

    public function register(UserCreateRequest $request): JsonResponse
    {
        $tokens = $this->service->register($request->validated());

        return response()->json($tokens->toArray(), 201);
    }

    public function refresh(RefreshTokenRequest $request): JsonResponse
    {
        $tokens = $this->service->refresh($request->validated('refresh_token'));

        return response()->json($tokens->toArray());
    }

    /** Revoking the current device's session is idempotent → 204. */
    public function logout(RefreshTokenRequest $request): JsonResponse
    {
        $this->service->logout($request->validated('refresh_token'));

        return response()->json(null, 204);
    }

    public function logoutAll(RefreshTokenRequest $request): JsonResponse
    {
        $this->service->logoutAll($request->validated('refresh_token'));

        return response()->json(null, 204);
    }
}
