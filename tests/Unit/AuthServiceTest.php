<?php

namespace Tests\Unit;

use App\DTOs\TokenResponse;
use App\Models\RefreshToken;
use App\Models\User;
use App\Contracts\Service\RefreshTokenServiceInterface;
use App\Contracts\Service\UserServiceInterface;
use App\Contracts\Repository\UserRepositoryInterface;
use App\Services\AuthService;
use App\Services\JwtService;
use App\Services\RefreshTokenService;
use App\Services\UserService;
use Illuminate\Auth\AuthenticationException;
use Tests\AppTestCase;

/**
 * On AppTestCase, not UnitTestCase: credential checks go through User::validatePassword()/getEncryptedPassword(), i.e. the Hash facade.
 */
class AuthServiceTest extends AppTestCase
{
    private UserRepositoryInterface $usersStub;

    private UserServiceInterface $userServiceStub;

    private RefreshTokenServiceInterface $refreshTokensMock;

    private JwtService $jwt;

    protected function setUp(): void
    {
        parent::setUp();

        // Only the refresh-token collaborator is verified by every test; the
        // other two are stubs unless a test passes its own mock to service().
        $this->usersStub = $this->createStub(UserRepositoryInterface::class);
        $this->userServiceStub = $this->createStub(UserServiceInterface::class);
        $this->refreshTokensMock = $this->createMock(RefreshTokenServiceInterface::class);
        $this->jwt = new JwtService(
            secret: 'unit-test-secret-that-is-long-enough-for-hs256',
            ttl: 60,
        );
    }

    private function service(?UserRepositoryInterface $users = null, ?UserServiceInterface $userService = null): AuthService
    {
        return new AuthService(
            $users ?? $this->usersStub,
            $userService ?? $this->userServiceStub,
            $this->refreshTokensMock,
            $this->jwt,
        );
    }

    // ==================== login ====================

    public function testLoginReturnsTokenPairForValidCredentials(): void
    {
        $users = $this->createMock(UserRepositoryInterface::class);
        $users->expects($this->once())
            ->method('findByEmail')
            ->with('john.doe@example.com')
            ->willReturn($this->makeUser());

        // a fresh login starts a new session family (null)
        $this->refreshTokensMock
            ->expects($this->once())
            ->method('issue')
            ->with(42, null)
            ->willReturn('raw-refresh-token');

        $response = $this->service($users)->login('john.doe@example.com', 'secret123');

        $this->assertSame('Bearer', $response->token_type);
        $this->assertSame(60, $response->expires_in);
        $this->assertSame(42, $this->jwt->getUserId($response->access_token));
        $this->assertSame('raw-refresh-token', $response->refresh_token);
    }

    public function testLoginThrowsUnauthorizedForUnknownEmail(): void
    {
        $users = $this->createMock(UserRepositoryInterface::class);
        $users->expects($this->once())
            ->method('findByEmail')
            ->with('unknown@example.com')
            ->willReturn(null);

        $this->refreshTokensMock->expects($this->never())->method('issue');

        $this->expectException(AuthenticationException::class);
        $this->service($users)->login('unknown@example.com', 'secret123');
    }

    public function testLoginThrowsUnauthorizedForWrongPassword(): void
    {
        $users = $this->createMock(UserRepositoryInterface::class);
        $users->expects($this->once())
            ->method('findByEmail')
            ->willReturn($this->makeUser());

        $this->refreshTokensMock->expects($this->never())->method('issue');

        $this->expectException(AuthenticationException::class);
        $this->service($users)->login('john.doe@example.com', 'wrong-password');
    }

    // ==================== register ====================

    public function testRegisterCreatesUserAndReturnsTokens(): void
    {
        $data = [
            'first_name' => 'New',
            'last_name' => 'User',
            'email' => 'new.user@example.com',
            'password' => 'secret123',
        ];

        $userService = $this->createMock(UserServiceInterface::class);
        $userService->expects($this->once())
            ->method('create')
            ->with($data)
            ->willReturn($this->makeUser());

        $this->refreshTokensMock
            ->expects($this->once())
            ->method('issue')
            ->with(42, null)
            ->willReturn('raw-refresh-token');

        $response = $this->service(userService: $userService)->register($data);

        $this->assertInstanceOf(TokenResponse::class, $response);
        $this->assertSame(42, $this->jwt->getUserId($response->access_token));
        $this->assertSame('raw-refresh-token', $response->refresh_token);
    }

    // ==================== refresh ====================

    public function testRefreshConsumesTokenAndIssuesNewPairInSameFamily(): void
    {
        $consumed = new RefreshToken();
        $consumed->user_id = 42;
        $consumed->family_id = 'family-abc';

        $this->refreshTokensMock
            ->expects($this->once())
            ->method('consume')
            ->with('old-refresh-token')
            ->willReturn($consumed);

        // rotation keeps the session family, so issue is called with it
        $this->refreshTokensMock
            ->expects($this->once())
            ->method('issue')
            ->with(42, 'family-abc')
            ->willReturn('new-refresh-token');

        $response = $this->service()->refresh('old-refresh-token');

        $this->assertInstanceOf(TokenResponse::class, $response);
        $this->assertSame(42, $this->jwt->getUserId($response->access_token));
        $this->assertSame('new-refresh-token', $response->refresh_token);
    }

    public function testRefreshPropagatesUnauthorizedFromTokenService(): void
    {
        $this->refreshTokensMock
            ->expects($this->once())
            ->method('consume')
            ->willThrowException(new AuthenticationException('Invalid refresh token.'));

        $this->refreshTokensMock->expects($this->never())->method('issue');

        $this->expectException(AuthenticationException::class);
        $this->service()->refresh('bad-token');
    }

    // ==================== logout ====================

    public function testLogoutRevokesTheTokensSession(): void
    {
        $this->refreshTokensMock
            ->expects($this->once())
            ->method('revokeSession')
            ->with('a-refresh-token');

        $this->service()->logout('a-refresh-token');
    }

    public function testLogoutAllRevokesEverySession(): void
    {
        $this->refreshTokensMock
            ->expects($this->once())
            ->method('revokeAllSessions')
            ->with('a-refresh-token');

        $this->service()->logoutAll('a-refresh-token');
    }

    private function makeUser(): User
    {
        $user = new User();
        $user->id = 42;
        $user->first_name = 'John';
        $user->last_name = 'Doe';
        $user->email = 'john.doe@example.com';
        $user->password_hash = User::getEncryptedPassword('secret123');

        return $user;
    }
}
