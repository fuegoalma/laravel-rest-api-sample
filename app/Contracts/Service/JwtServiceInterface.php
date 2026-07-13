<?php

namespace App\Contracts\Service;

interface JwtServiceInterface
{
    public function issue(int $userId): string;

    /**
     * @return null|array decoded claims, or null when the token is invalid or expired
     */
    public function decode(string $token): ?array;

    /**
     * @return null|int user id from the `sub` claim, or null for an invalid token
     */
    public function getUserId(string $token): ?int;

    /** Access token lifetime in seconds. */
    public function getTtl(): int;
}
