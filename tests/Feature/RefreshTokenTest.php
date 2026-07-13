<?php

namespace Tests\Feature;

use App\Services\RefreshTokenService;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class RefreshTokenTest extends TestCase
{
    public function testPruneRemovesExpiredButKeepsStillValidTokens(): void
    {
        // expired tokens (whether revoked or not) are dead weight → removed
        $this->insertToken('expired-active', expiresInSeconds: -3600);
        $this->insertToken('expired-revoked', expiresInSeconds: -3600, revoked: true);
        // still-valid tokens are kept — including revoked ones, which reuse
        // detection still needs until they expire
        $this->insertToken('valid-active', expiresInSeconds: 3600);
        $this->insertToken('valid-revoked', expiresInSeconds: 3600, revoked: true);

        $deleted = app(RefreshTokenService::class)->pruneExpired();

        $this->assertSame(2, $deleted);
        $this->dontSeeInTable('refresh_tokens', ['token_hash' => 'expired-active']);
        $this->dontSeeInTable('refresh_tokens', ['token_hash' => 'expired-revoked']);
        $this->seeInTable('refresh_tokens', ['token_hash' => 'valid-active']);
        $this->seeInTable('refresh_tokens', ['token_hash' => 'valid-revoked']);
    }

    private function insertToken(string $hash, int $expiresInSeconds, bool $revoked = false): void
    {
        $this->insertRecord('refresh_tokens', [
            'user_id' => $this->authUserId,
            'token_hash' => $hash,
            'family_id' => 'family-'.$hash,
            'expires_at' => Carbon::now()->addSeconds($expiresInSeconds),
            'revoked_at' => $revoked ? Carbon::now() : null,
        ]);
    }
}
