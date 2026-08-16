<?php

namespace App\Services;

use App\Contracts\Service\JwtServiceInterface;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use InvalidArgumentException;
use Throwable;

/**
 * Issues and validates stateless HS256 JWT access tokens.
 * The user id is carried in the `sub` claim. Refresh tokens are deliberately
 * NOT JWTs — they are opaque, stateful credentials (see RefreshTokenService)
 * so that they can be revoked; only these short-lived access tokens are
 * stateless, since they are checked on every request.
 */
class JwtService implements JwtServiceInterface
{
    private const string ALGORITHM = 'HS256';

    /** firebase/php-jwt rejects shorter HS256 keys as insecure */
    private const int MIN_SECRET_LENGTH = 32;

    /**
     * Both parameters come from config/jwt.php and deliberately carry no
     * defaults: a binding that stops supplying one must fail loudly instead of
     * quietly restoring a magic number (the rule ImagickWebpEncoder's bounding
     * box follows for the same reason).
     */
    public function __construct(
        public readonly string $secret,
        public readonly int $ttl,
    ) {
        if (strlen($this->secret) < self::MIN_SECRET_LENGTH) {
            throw new InvalidArgumentException(sprintf(
                'JwtService::$secret (JWT_SECRET env variable) must be at least %d characters long.',
                self::MIN_SECRET_LENGTH
            ));
        }
    }

    public function issue(int $userId): string
    {
        $now = time();

        return JWT::encode(
            [
                'sub' => $userId,
                'iat' => $now,
                'exp' => $now + $this->ttl,
            ],
            $this->secret,
            self::ALGORITHM
        );
    }

    /**
     * @return null|array decoded claims, or null when the token is invalid or expired
     */
    public function decode(string $token): ?array
    {
        try {
            return (array) JWT::decode($token, new Key($this->secret, self::ALGORITHM));
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return null|int user id from the `sub` claim, or null for an invalid token
     */
    public function getUserId(string $token): ?int
    {
        $claims = $this->decode($token);

        return isset($claims['sub']) ? (int) $claims['sub'] : null;
    }

    public function getTtl(): int
    {
        return $this->ttl;
    }
}
