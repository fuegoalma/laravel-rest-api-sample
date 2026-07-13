<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\JwtService;
use Firebase\JWT\JWT;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AuthTest extends TestCase
{
    private const string LOGIN_EMAIL = 'login.user@example.com';
    private const string LOGIN_PASSWORD = 'secret123';

    // ==================== LOGIN ====================

    public function testLoginReturnsToken(): void
    {
        $this->createLoginUser();

        $response = $this->withoutToken()->postJson('/auth/login', [
            'email' => self::LOGIN_EMAIL,
            'password' => self::LOGIN_PASSWORD,
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'data' => [
                'token_type' => 'Bearer',
                'expires_in' => app(JwtService::class)->ttl,
            ],
        ]);

        $this->assertNotEmpty($response->json('data.access_token'));
    }

    public function testIssuedTokenGrantsAccessToProtectedEndpoints(): void
    {
        $this->createLoginUser();

        $response = $this->withoutToken()->postJson('/auth/login', [
            'email' => self::LOGIN_EMAIL,
            'password' => self::LOGIN_PASSWORD,
        ]);
        $response->assertStatus(200);

        // /users/me is the endpoint any authenticated user may hit, regardless
        // of roles — the point here is that the token authenticates
        $this->withToken($response->json('data.access_token'))
            ->getJson('/users/me')
            ->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function testLoginFailsWithWrongPassword(): void
    {
        $this->createLoginUser();

        $this->withoutToken()->postJson('/auth/login', [
            'email' => self::LOGIN_EMAIL,
            'password' => 'wrong-password',
        ])->assertStatus(401)->assertJson(['success' => false]);
    }

    public function testLoginFailsWithUnknownEmail(): void
    {
        $this->withoutToken()->postJson('/auth/login', [
            'email' => 'unknown@example.com',
            'password' => self::LOGIN_PASSWORD,
        ])->assertStatus(401)->assertJson(['success' => false]);
    }

    public function testLoginFailsWithMissingCredentials(): void
    {
        $this->withoutToken()->postJson('/auth/login', [
            'email' => self::LOGIN_EMAIL,
        ])->assertStatus(422)->assertJson(['success' => false]);
    }

    // ==================== REGISTER ====================

    public function testRegisterCreatesUserAndReturnsTokens(): void
    {
        $response = $this->withoutToken()->postJson('/auth/register', [
            'first_name' => 'Jane',
            'last_name' => 'Roe',
            'email' => 'jane.roe@example.com',
            'password' => 'secret123',
        ]);

        $response->assertStatus(201);
        $response->assertJson([
            'success' => true,
            'data' => [
                'token_type' => 'Bearer',
                'expires_in' => app(JwtService::class)->ttl,
            ],
        ]);
        $this->seeInTable('users', ['email' => 'jane.roe@example.com']);

        $this->assertNotEmpty($response->json('data.access_token'));
        $this->assertNotEmpty($response->json('data.refresh_token'));
    }

    public function testRegisteredUserCanAccessProtectedEndpoints(): void
    {
        $response = $this->withoutToken()->postJson('/auth/register', [
            'first_name' => 'Jane',
            'last_name' => 'Roe',
            'email' => 'jane.roe@example.com',
            'password' => 'secret123',
        ]);
        $response->assertStatus(201);

        // the access token returned on registration grants immediate access
        $this->withToken($response->json('data.access_token'))
            ->getJson('/users/me')
            ->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function testRegisterFailsWithDuplicateEmail(): void
    {
        // self::AUTH_USER_EMAIL is already taken by the authenticated fixture user
        $this->withoutToken()->postJson('/auth/register', [
            'first_name' => 'Dup',
            'last_name' => 'User',
            'email' => self::AUTH_USER_EMAIL,
            'password' => 'secret123',
        ])->assertStatus(422)->assertJson(['success' => false]);
    }

    public function testRegisterFailsWithMissingFields(): void
    {
        $this->withoutToken()->postJson('/auth/register', [
            'email' => 'incomplete@example.com',
        ])->assertStatus(422)->assertJson(['success' => false]);

        $this->dontSeeInTable('users', ['email' => 'incomplete@example.com']);
    }

    // ==================== REFRESH ====================

    public function testRefreshReturnsNewWorkingTokenPair(): void
    {
        $refreshToken = $this->loginAndGrabRefreshToken();

        $response = $this->postJson('/auth/refresh', ['refresh_token' => $refreshToken]);
        $response->assertStatus(200);
        $response->assertJson(['success' => true, 'data' => ['token_type' => 'Bearer']]);

        // the freshly minted access token works against protected endpoints
        $this->withToken($response->json('data.access_token'))
            ->getJson('/users/me')
            ->assertStatus(200);
    }

    public function testRefreshRotatesAndInvalidatesTheOldToken(): void
    {
        $oldToken = $this->loginAndGrabRefreshToken();

        $this->postJson('/auth/refresh', ['refresh_token' => $oldToken])->assertStatus(200);

        // the rotated-away token is single-use and no longer works
        $this->postJson('/auth/refresh', ['refresh_token' => $oldToken])->assertStatus(401);
    }

    public function testReuseOfARotatedTokenRevokesTheWholeFamily(): void
    {
        $token1 = $this->loginAndGrabRefreshToken();

        $response = $this->postJson('/auth/refresh', ['refresh_token' => $token1]);
        $response->assertStatus(200);
        $token2 = $response->json('data.refresh_token');

        // replaying the already-used token1 trips reuse detection...
        $this->postJson('/auth/refresh', ['refresh_token' => $token1])->assertStatus(401);

        // ...which revokes the whole family, so the otherwise-valid token2 dies too
        $this->postJson('/auth/refresh', ['refresh_token' => $token2])->assertStatus(401);
    }

    public function testRefreshTokenCannotAuthenticateProtectedEndpoint(): void
    {
        // a refresh token is opaque, not a JWT — presenting it as a bearer credential fails
        $refreshToken = $this->loginAndGrabRefreshToken();

        $this->withToken($refreshToken)->getJson('/users')->assertStatus(401);
    }

    public function testRefreshFailsWithMissingToken(): void
    {
        $this->withoutToken()->postJson('/auth/refresh', [])
            ->assertStatus(422)->assertJson(['success' => false]);
    }

    public function testRefreshFailsWithUnknownToken(): void
    {
        $this->withoutToken()->postJson('/auth/refresh', ['refresh_token' => 'a-token-that-was-never-issued'])
            ->assertStatus(401)->assertJson(['success' => false]);
    }

    // ==================== LOGOUT ====================

    public function testLogoutRevokesTheCurrentSession(): void
    {
        $refreshToken = $this->loginAndGrabRefreshToken();

        $this->postJson('/auth/logout', ['refresh_token' => $refreshToken])->assertStatus(204);

        // after logout the refresh token can no longer be exchanged
        $this->postJson('/auth/refresh', ['refresh_token' => $refreshToken])->assertStatus(401);
    }

    public function testLogoutIsIdempotentForUnknownToken(): void
    {
        // best-effort: an unknown token neither errors nor leaks its existence
        $this->withoutToken()->postJson('/auth/logout', ['refresh_token' => 'never-issued'])
            ->assertStatus(204);
    }

    public function testLogoutFailsWithMissingToken(): void
    {
        $this->withoutToken()->postJson('/auth/logout', [])->assertStatus(422);
    }

    public function testLogoutOnlyAffectsTheGivenDevice(): void
    {
        $this->createLoginUser();
        // two separate logins = two devices = two token families
        $phone = $this->loginExistingUserAndGrabRefreshToken();
        $pc = $this->loginExistingUserAndGrabRefreshToken();

        $this->postJson('/auth/logout', ['refresh_token' => $phone])->assertStatus(204);

        // the phone is logged out...
        $this->postJson('/auth/refresh', ['refresh_token' => $phone])->assertStatus(401);

        // ...but the PC session is untouched
        $this->postJson('/auth/refresh', ['refresh_token' => $pc])->assertStatus(200);
    }

    public function testLogoutAllRevokesEverySession(): void
    {
        $this->createLoginUser();
        $phone = $this->loginExistingUserAndGrabRefreshToken();
        $pc = $this->loginExistingUserAndGrabRefreshToken();

        $this->postJson('/auth/logout-all', ['refresh_token' => $phone])->assertStatus(204);

        // every device of the owner is logged out, not just the one that asked
        $this->postJson('/auth/refresh', ['refresh_token' => $phone])->assertStatus(401);
        $this->postJson('/auth/refresh', ['refresh_token' => $pc])->assertStatus(401);
    }

    // ==================== RATE LIMITING ====================

    public function testLoginIsRateLimitedAfterTooManyAttempts(): void
    {
        $this->createLoginUser();
        $this->withoutToken();

        $this->exhaustLoginAttempts($this->maxLoginAttempts());

        // even correct credentials are rejected once the limit is reached
        $response = $this->postJson('/auth/login', [
            'email' => self::LOGIN_EMAIL,
            'password' => self::LOGIN_PASSWORD,
        ]);

        $response->assertStatus(429);
        $response->assertJson(['success' => false, 'code' => 429]);
        $response->assertHeader('Retry-After');
    }

    public function testSuccessfulLoginResetsRateLimitCounter(): void
    {
        $this->createLoginUser();
        $this->withoutToken();
        $maxAttempts = $this->maxLoginAttempts();

        $this->exhaustLoginAttempts($maxAttempts - 1);

        $this->postJson('/auth/login', [
            'email' => self::LOGIN_EMAIL,
            'password' => self::LOGIN_PASSWORD,
        ])->assertStatus(200);

        // the successful login above reset the counter: a full set of attempts is available again
        $this->exhaustLoginAttempts($maxAttempts);
    }

    private function exhaustLoginAttempts(int $count): void
    {
        for ($i = 0; $i < $count; $i++) {
            $this->postJson('/auth/login', [
                'email' => self::LOGIN_EMAIL,
                'password' => 'wrong-password',
            ])->assertStatus(401);
        }
    }

    /**
     * The limit the application is actually configured with.
     */
    private function maxLoginAttempts(): int
    {
        return (int) config('params.login_rate_limit_attempts');
    }

    // ==================== PROTECTED ENDPOINTS ====================

    public function testRequestWithoutTokenIsRejected(): void
    {
        $this->withoutToken();

        foreach (['/users', '/albums'] as $url) {
            $this->getJson($url)->assertStatus(401)->assertJson(['success' => false]);
        }
    }

    public function testWriteRequestWithoutTokenIsRejected(): void
    {
        $this->withoutToken()->postJson('/users', [
            'first_name' => 'New',
            'last_name' => 'User',
            'email' => 'new.user@example.com',
            'password' => 'secret123',
        ])->assertStatus(401);

        $this->dontSeeInTable('users', ['email' => 'new.user@example.com']);
    }

    public function testRequestWithMalformedTokenIsRejected(): void
    {
        $this->withToken('not-a-jwt-token')
            ->getJson('/users')
            ->assertStatus(401)
            ->assertJson(['success' => false]);
    }

    public function testRequestWithExpiredTokenIsRejected(): void
    {
        $expiredToken = JWT::encode(
            [
                'sub' => $this->authUserId,
                'iat' => time() - 120,
                'exp' => time() - 60,
            ],
            app(JwtService::class)->secret,
            'HS256'
        );

        $this->withToken($expiredToken)->getJson('/users')->assertStatus(401);
    }

    public function testTokenOfDeletedUserIsRejected(): void
    {
        // a valid token must stop working once its user no longer exists
        User::query()->where('id', $this->authUserId)->delete();

        $this->getJson('/users')->assertStatus(401);
    }

    private function createLoginUser(): int
    {
        return $this->insertUser([
            'first_name' => 'Login',
            'last_name' => 'User',
            'email' => self::LOGIN_EMAIL,
            'password_hash' => $this->makePassword(self::LOGIN_PASSWORD),
        ]);
    }

    private function loginAndGrabRefreshToken(): string
    {
        $this->createLoginUser();

        return $this->loginExistingUserAndGrabRefreshToken();
    }

    private function loginExistingUserAndGrabRefreshToken(): string
    {
        /** @var TestResponse $response */
        $response = $this->withoutToken()->postJson('/auth/login', [
            'email' => self::LOGIN_EMAIL,
            'password' => self::LOGIN_PASSWORD,
        ]);
        $response->assertStatus(200);

        return $response->json('data.refresh_token');
    }
}
