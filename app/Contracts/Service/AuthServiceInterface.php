<?php

namespace App\Contracts\Service;

use App\DTOs\TokenResponse;

interface AuthServiceInterface
{
    public function login(string $email, string $password): TokenResponse;

    /**
     * Validation (unique email, required fields) already happened in the
     * RegisterForm request, so this always succeeds.
     */
    public function register(array $data): TokenResponse;

    public function refresh(string $refreshToken): TokenResponse;

    public function logout(string $refreshToken): void;

    public function logoutAll(string $refreshToken): void;
}
