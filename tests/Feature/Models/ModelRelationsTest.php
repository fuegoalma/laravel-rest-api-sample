<?php

namespace Tests\Feature\Models;

use App\Models\RefreshToken;
use App\Models\User;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * The parts of the models the HTTP layer never reaches: the Authenticatable
 * surface (unused because auth is stateless JWT) and the inverse relations,
 * which exist for reads the API does not currently expose.
 */
class ModelRelationsTest extends TestCase
{
    public function testGetAuthPasswordReturnsTheStoredHash(): void
    {
        $user = User::query()->findOrFail(
            $this->insertUser(['email' => 'hash@example.com', 'password_hash' => $this->makePassword('secret')])
        );

        $this->assertSame($user->password_hash, $user->getAuthPassword());
        $this->assertTrue($user->validatePassword('secret'));
    }

    public function testUserRolesRelationReturnsTheAssignedRoles(): void
    {
        $userId = $this->insertUser(['email' => 'roled@example.com']);
        $this->assignRole($userId, 'moderator');

        $roles = User::query()->findOrFail($userId)->roles;

        $this->assertSame(['moderator'], $roles->pluck('name')->all());
    }

    public function testRefreshTokenBelongsToItsOwner(): void
    {
        $userId = $this->insertUser(['email' => 'owner@example.com']);
        $tokenId = $this->insertRecord('refresh_tokens', [
            'user_id' => $userId,
            'token_hash' => 'some-hash',
            'family_id' => 'some-family',
            'expires_at' => Carbon::now()->addDay(),
        ]);

        $this->assertSame($userId, RefreshToken::query()->findOrFail($tokenId)->user->id);
    }
}
