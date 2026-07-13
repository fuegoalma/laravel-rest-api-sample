<?php

namespace App\Repositories;

use App\Contracts\Repository\RefreshTokenRepositoryInterface;
use App\Models\RefreshToken;
use Illuminate\Support\Carbon;

/**
 * Persistence for stateful refresh tokens. Unlike the resource repositories
 * this is not a REST collection, so it only exposes the focused lookups and
 * bulk revocations the auth flow needs.
 */
class RefreshTokenRepository implements RefreshTokenRepositoryInterface
{
    public function findByHash(string $hash): ?RefreshToken
    {
        return RefreshToken::query()->where('token_hash', $hash)->first();
    }

    public function add(RefreshToken $token): void
    {
        $token->saveOrFail();
    }

    public function revoke(RefreshToken $token): void
    {
        $token->revoked_at = Carbon::now();
        $token->saveOrFail();
    }

    /** Revokes every still-active token in a family (one login session). */
    public function revokeFamily(string $familyId): void
    {
        $this->revokeWhere(['family_id' => $familyId]);
    }

    /** Revokes every still-active token of a user (log out on all devices). */
    public function revokeAllForUser(int $userId): void
    {
        $this->revokeWhere(['user_id' => $userId]);
    }

    /**
     * Hard-deletes tokens whose lifetime has fully elapsed. Once expired a
     * token can neither be exchanged nor is it needed for reuse detection,
     * so it is safe to remove (still-valid revoked rows are kept).
     *
     * @return int number of rows deleted
     */
    public function deleteExpired(): int
    {
        return RefreshToken::query()->where('expires_at', '<', Carbon::now())->delete();
    }

    private function revokeWhere(array $condition): void
    {
        RefreshToken::query()
            ->where($condition)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => Carbon::now()]);
    }
}
