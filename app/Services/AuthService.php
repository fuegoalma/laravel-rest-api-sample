<?php

namespace App\Services;

use App\Contracts\Repository\UserRepositoryInterface;
use App\Contracts\Service\AuthServiceInterface;
use App\Contracts\Service\JwtServiceInterface;
use App\Contracts\Service\RefreshTokenServiceInterface;
use App\Contracts\Service\UserServiceInterface;
use App\DTOs\TokenResponse;
use App\Models\User;
use Illuminate\Auth\AuthenticationException;

readonly class AuthService implements AuthServiceInterface
{
    public function __construct(
        private UserRepositoryInterface $repository,
        private UserServiceInterface $userService,
        private RefreshTokenServiceInterface $refreshTokens,
        private JwtServiceInterface $jwt,
    ) {
    }

    /**
     * @throws AuthenticationException when the credentials are invalid
     */
    public function login(string $email, string $password): TokenResponse
    {
        /** @var ?User $user */
        $user = $this->repository->findByEmail($email);

        if ($user === null || !$user->validatePassword($password)) {
            throw new AuthenticationException('Invalid email or password.');
        }

        return $this->issueTokens($user->id);
    }

    /**
     * Creates the account (reusing UserService so password hashing and
     * server-managed fields stay in one place) and logs it straight in.
     * Validation (unique email, required fields) already happened in the
     * RegisterForm request.
     */
    public function register(array $data): TokenResponse
    {
        /** @var User $user */
        $user = $this->userService->create($data);

        return $this->issueTokens($user->id);
    }

    /**
     * Exchanges a valid refresh token for a fresh pair, rotating within the
     * same session family. Reuse detection and expiry live in the token service.
     *
     * @throws AuthenticationException
     */
    public function refresh(string $refreshToken): TokenResponse
    {
        $token = $this->refreshTokens->consume($refreshToken);

        return $this->issueTokens($token->user_id, $token->family_id);
    }

    /** Logs out the device the refresh token belongs to. */
    public function logout(string $refreshToken): void
    {
        $this->refreshTokens->revokeSession($refreshToken);
    }

    /** Logs out every device of the refresh token's owner. */
    public function logoutAll(string $refreshToken): void
    {
        $this->refreshTokens->revokeAllSessions($refreshToken);
    }

    private function issueTokens(int $userId, ?string $familyId = null): TokenResponse
    {
        return new TokenResponse(
            access_token: $this->jwt->issue($userId),
            refresh_token: $this->refreshTokens->issue($userId, $familyId),
            token_type: 'Bearer',
            expires_in: $this->jwt->getTtl(),
        );
    }
}
