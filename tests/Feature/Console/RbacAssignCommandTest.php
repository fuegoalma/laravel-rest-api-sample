<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The RBAC bootstrap: everything role-driven needs an existing role.manage
 * holder, so the first super admin can only be appointed from the console.
 */
class RbacAssignCommandTest extends TestCase
{
    public function testAssignsTheRoleToTheUser(): void
    {
        $userId = $this->insertUser(['email' => 'first.admin@example.com']);

        $this->artisan('rbac:assign', ['role' => 'super_admin', 'email' => 'first.admin@example.com'])
            ->expectsOutputToContain("Assigned role 'super_admin' to first.admin@example.com.")
            ->assertSuccessful();

        $this->seeInTable('user_role', ['user_id' => $userId, 'role_id' => $this->roleId('super_admin')]);
    }

    /**
     * Bootstrapping is something an operator may well run twice; a second run
     * must not fail or duplicate the grant (the repository upserts).
     */
    public function testIsIdempotent(): void
    {
        $userId = $this->insertUser(['email' => 'twice@example.com']);
        $args = ['role' => 'super_admin', 'email' => 'twice@example.com'];

        $this->artisan('rbac:assign', $args)->assertSuccessful();
        $this->artisan('rbac:assign', $args)->assertSuccessful();

        $this->assertSame(1, DB::table('user_role')->where('user_id', $userId)->count());
    }

    public function testFailsForAnUnknownEmail(): void
    {
        $this->artisan('rbac:assign', ['role' => 'super_admin', 'email' => 'nobody@example.com'])
            ->expectsOutputToContain("User with email 'nobody@example.com' not found.")
            ->assertFailed();

        // only the authenticated fixture's own grant, made in setUp()
        $this->assertSame(1, DB::table('user_role')->count());
    }

    public function testFailsForAnUnknownRole(): void
    {
        $userId = $this->insertUser(['email' => 'known@example.com']);

        $this->artisan('rbac:assign', ['role' => 'archduke', 'email' => 'known@example.com'])
            ->expectsOutputToContain("Role 'archduke' not found.")
            ->assertFailed();

        $this->assertSame(0, DB::table('user_role')->where('user_id', $userId)->count());
    }
}
