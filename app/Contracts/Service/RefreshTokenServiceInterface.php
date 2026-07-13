<?php

namespace App\Contracts\Service;

use App\Models\RefreshToken;
use Illuminate\Auth\AuthenticationException;

interface RefreshTokenServiceInterface
{
    /**
     * Issues a refresh token and returns its raw value (only the hash is
     * stored). A null family starts a new session; rotation passes the current
     * family to keep the chain together.
     */
    public function issue(int $userId, ?string $familyId = null): string;

    /**
     * Validates and consumes a refresh token for rotation: on success it is
     * revoked (single-use) and returned so the caller can mint a fresh pair in
     * the same family. Replaying a revoked token trips reuse detection.
     *
     * @throws AuthenticationException on an unknown, revoked or expired token
     */
    public function consume(string $rawToken): RefreshToken;

    /**
     * Ends the session the token belongs to (log out on this device).
     * Best-effort: an unknown token is a no-op.
     */
    public function revokeSession(string $rawToken): void;

    /** Ends every session of the token's owner (log out on all devices). */
    public function revokeAllSessions(string $rawToken): void;

    /**
     * Deletes fully-expired tokens (housekeeping for the refresh_tokens table).
     *
     * @return int number of rows removed
     */
    public function pruneExpired(): int;
}
