<?php

namespace Tests\Unit;

use App\Contracts\Repository\RefreshTokenRepositoryInterface;
use App\Services\ImagickWebpEncoder;
use App\Services\JwtService;
use App\Services\RefreshTokenService;
use ArgumentCountError;
use Tests\UnitTestCase;

/**
 * One standing rule, checked in one place: a constructor parameter whose value
 * comes from `config/` declares **no default**.
 *
 * The point is failure mode. A default turns a binding that has silently gone
 * dead — a renamed config key, a dropped `when()->needs()` — into a service
 * that keeps running on a hard-coded number nobody chose, and the only symptom
 * is behaviour drifting away from the published contract. Without a default the
 * container fails at construction, immediately and unmistakably.
 *
 * These are contract tests for the parameter lists, not for the services'
 * behaviour: each service's own test class covers what it does. They live
 * together because the rule is one rule, and a new config-driven service should
 * be added here rather than growing a fourth copy of the same assertion.
 */
class ConfigDrivenDefaultsTest extends UnitTestCase
{
    /** secret + ttl come from config/jwt.php */
    public function testJwtServiceRequiresTtlToBeSuppliedExplicitly(): void
    {
        $this->expectException(ArgumentCountError::class);
        new JwtService(secret: 'a-secret-that-is-long-enough-for-hs256');
    }

    public function testJwtServiceRequiresSecretToBeSuppliedExplicitly(): void
    {
        $this->expectException(ArgumentCountError::class);
        new JwtService();
    }

    /** ttl comes from config/jwt.php (JWT_REFRESH_TTL) via a contextual binding */
    public function testRefreshTokenServiceRequiresTtlToBeSuppliedExplicitly(): void
    {
        $this->expectException(ArgumentCountError::class);
        new RefreshTokenService($this->createStub(RefreshTokenRepositoryInterface::class));
    }

    /**
     * The bounding box and quality are a published OpenAPI contract
     * (config/params.php), which is why this service set the precedent the
     * other two now follow.
     */
    public function testImageEncoderRequiresItsBoundingBoxAndQualityExplicitly(): void
    {
        $this->expectException(ArgumentCountError::class);
        new ImagickWebpEncoder(maxWidth: 500, maxHeight: 500);
    }
}
