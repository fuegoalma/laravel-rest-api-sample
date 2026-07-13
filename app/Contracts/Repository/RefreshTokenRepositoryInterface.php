<?php

namespace App\Contracts\Repository;

use App\Models\RefreshToken;

interface RefreshTokenRepositoryInterface
{
    public function findByHash(string $hash): ?RefreshToken;

    public function add(RefreshToken $token): void;

    public function revoke(RefreshToken $token): void;

    /** Revokes every still-active token in a family (one login session). */
    public function revokeFamily(string $familyId): void;

    /** Revokes every still-active token of a user (log out on all devices). */
    public function revokeAllForUser(int $userId): void;

    /**
     * Hard-deletes tokens whose lifetime has fully elapsed.
     *
     * @return int number of rows deleted
     */
    public function deleteExpired(): int;
}
