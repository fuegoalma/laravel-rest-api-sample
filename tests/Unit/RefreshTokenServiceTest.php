<?php

namespace Tests\Unit;

use App\Contracts\Repository\RefreshTokenRepositoryInterface;
use App\Models\RefreshToken;
use App\Services\RefreshTokenService;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Carbon;
use Tests\AppTestCase;

/**
 * On AppTestCase, not UnitTestCase: the RefreshToken model's boot path resolves the config binding; running this on UnitTestCase fails with 'Target class [config] does not exist'.
 */
class RefreshTokenServiceTest extends AppTestCase
{
    private RefreshTokenService $service;
    private RefreshTokenRepositoryInterface $repositoryMock;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repositoryMock = $this->createMock(RefreshTokenRepositoryInterface::class);
        $this->service = new RefreshTokenService($this->repositoryMock, 600);
    }

    // ==================== issue ====================

    public function testIssueStoresOnlyTheHashAndReturnsRawToken(): void
    {
        $stored = $this->captureAdded();

        $raw = $this->service->issue(42);

        $this->assertNotEmpty($raw);
        // the raw value is never stored — only its SHA-256 hash
        $this->assertNotSame($raw, $stored->token_hash);
        $this->assertSame(hash('sha256', $raw), $stored->token_hash);
        $this->assertSame(42, $stored->user_id);
        $this->assertNotEmpty($stored->family_id);
    }

    public function testIssueStartsANewFamilyEachTime(): void
    {
        $captured = $this->captureAdded(times: 2);

        $this->service->issue(42);
        $firstFamily = $captured->family_id;

        $this->service->issue(42);

        $this->assertNotSame($firstFamily, $captured->family_id);
    }

    public function testIssueKeepsTheGivenFamilyOnRotation(): void
    {
        $stored = $this->captureAdded();

        $this->service->issue(42, 'family-xyz');

        $this->assertSame('family-xyz', $stored->family_id);
    }

    // ==================== consume ====================

    public function testConsumeRevokesAndReturnsAnActiveToken(): void
    {
        $token = $this->makeToken();

        $this->repositoryMock
            ->method('findByHash')
            ->with(hash('sha256', 'raw'))
            ->willReturn($token);

        $this->repositoryMock->expects($this->once())->method('revoke')->with($token);
        $this->repositoryMock->expects($this->never())->method('revokeFamily');

        $this->assertSame($token, $this->service->consume('raw'));
    }

    public function testConsumeThrowsForUnknownToken(): void
    {
        $this->repositoryMock->method('findByHash')->willReturn(null);
        $this->repositoryMock->expects($this->never())->method('revoke');

        $this->expectException(AuthenticationException::class);
        $this->service->consume('raw');
    }

    public function testConsumeDetectsReuseAndRevokesTheWholeFamily(): void
    {
        // an already-revoked token being replayed means the family is compromised
        $token = $this->makeToken(revoked: true);
        $token->family_id = 'compromised-family';

        $this->repositoryMock->method('findByHash')->willReturn($token);

        $this->repositoryMock
            ->expects($this->once())
            ->method('revokeFamily')
            ->with('compromised-family');
        $this->repositoryMock->expects($this->never())->method('revoke');

        $this->expectException(AuthenticationException::class);
        $this->service->consume('raw');
    }

    public function testConsumeThrowsForExpiredToken(): void
    {
        $this->repositoryMock->method('findByHash')->willReturn($this->makeToken(expired: true));
        $this->repositoryMock->expects($this->never())->method('revoke');
        $this->repositoryMock->expects($this->never())->method('revokeFamily');

        $this->expectException(AuthenticationException::class);
        $this->service->consume('raw');
    }

    // ==================== revoke (logout) ====================

    public function testRevokeSessionRevokesTheFamilyOfAKnownToken(): void
    {
        $token = $this->makeToken();
        $token->family_id = 'device-family';

        $this->repositoryMock->method('findByHash')->willReturn($token);
        $this->repositoryMock->expects($this->once())->method('revokeFamily')->with('device-family');

        $this->service->revokeSession('raw');
    }

    public function testRevokeSessionIsNoOpForUnknownToken(): void
    {
        $this->repositoryMock->method('findByHash')->willReturn(null);
        $this->repositoryMock->expects($this->never())->method('revokeFamily');

        $this->service->revokeSession('raw');
    }

    public function testRevokeAllSessionsRevokesEveryTokenOfTheOwner(): void
    {
        $token = $this->makeToken();
        $token->user_id = 99;

        $this->repositoryMock->method('findByHash')->willReturn($token);
        $this->repositoryMock->expects($this->once())->method('revokeAllForUser')->with(99);

        $this->service->revokeAllSessions('raw');
    }

    public function testRevokeAllSessionsIsNoOpForUnknownToken(): void
    {
        $this->repositoryMock->method('findByHash')->willReturn(null);
        $this->repositoryMock->expects($this->never())->method('revokeAllForUser');

        $this->service->revokeAllSessions('raw');
    }

    // ==================== prune ====================

    public function testPruneExpiredDelegatesToRepositoryAndReturnsCount(): void
    {
        $this->repositoryMock
            ->expects($this->once())
            ->method('deleteExpired')
            ->willReturn(7);

        $this->assertSame(7, $this->service->pruneExpired());
    }

    /**
     * Captures the RefreshToken passed to the repository's add() so the test
     * can assert on what would have been persisted.
     */
    /**
     * Returns an object that mirrors whatever was last handed to add(), and
     * pins how many rows the call under test is allowed to persist.
     */
    private function captureAdded(int $times = 1): RefreshToken
    {
        $captured = new RefreshToken();
        $this->repositoryMock
            ->expects($this->exactly($times))
            ->method('add')
            ->willReturnCallback(function (RefreshToken $token) use ($captured): void {
                $captured->setRawAttributes($token->getAttributes());
            });

        return $captured;
    }

    private function makeToken(bool $revoked = false, bool $expired = false): RefreshToken
    {
        $token = new RefreshToken();
        $token->user_id = 42;
        $token->family_id = 'family-1';
        $token->token_hash = hash('sha256', 'raw');
        $token->expires_at = Carbon::now()->addSeconds($expired ? -10 : 600);
        $token->revoked_at = $revoked ? Carbon::now() : null;

        return $token;
    }
}
