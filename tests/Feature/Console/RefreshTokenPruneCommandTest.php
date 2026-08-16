<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The daily scheduled cleanup (see routes/console.php). What it must NOT
 * delete matters as much as what it does: a revoked-but-unexpired token is
 * still load-bearing, because reuse detection recognises a stolen copy by
 * finding its revoked row.
 */
class RefreshTokenPruneCommandTest extends TestCase
{
    private function insertToken(string $hash, Carbon $expiresAt, ?Carbon $revokedAt = null): int
    {
        return $this->insertRecord('refresh_tokens', [
            'user_id' => $this->authUserId,
            'token_hash' => $hash,
            'family_id' => 'family-'.$hash,
            'expires_at' => $expiresAt,
            'revoked_at' => $revokedAt,
        ]);
    }

    public function testDeletesExpiredTokensAndReportsTheCount(): void
    {
        $this->insertToken('expired-one', Carbon::now()->subDay());
        $this->insertToken('expired-two', Carbon::now()->subMinute());

        $this->artisan('refresh-token:prune')
            ->expectsOutputToContain('Pruned 2 expired refresh token(s).')
            ->assertSuccessful();

        $this->assertSame(0, DB::table('refresh_tokens')->count());
    }

    public function testKeepsTokensThatHaveNotExpiredYet(): void
    {
        $this->insertToken('still-valid', Carbon::now()->addDay());

        $this->artisan('refresh-token:prune')
            ->expectsOutputToContain('Pruned 0 expired refresh token(s).')
            ->assertSuccessful();

        $this->seeInTable('refresh_tokens', ['token_hash' => 'still-valid']);
    }

    public function testKeepsRevokedTokensUntilTheyExpireSoReuseDetectionStillWorks(): void
    {
        $this->insertToken('revoked-but-live', Carbon::now()->addDay(), Carbon::now()->subHour());
        $this->insertToken('revoked-and-expired', Carbon::now()->subDay(), Carbon::now()->subDay());

        $this->artisan('refresh-token:prune')
            ->expectsOutputToContain('Pruned 1 expired refresh token(s).')
            ->assertSuccessful();

        $this->seeInTable('refresh_tokens', ['token_hash' => 'revoked-but-live']);
        $this->dontSeeInTable('refresh_tokens', ['token_hash' => 'revoked-and-expired']);
    }
}
