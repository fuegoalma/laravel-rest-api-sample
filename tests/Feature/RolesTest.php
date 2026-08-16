<?php

namespace Tests\Feature;

use Tests\TestCase;

class RolesTest extends TestCase
{
    // ==================== INDEX ====================

    /**
     * `role.index` (admin+): names and descriptions only — enough for an
     * assignment UI, no permission sets.
     */
    public function testIndexReturnsRolesForAdmin(): void
    {
        $this->actingAsUserWithRole('admin');

        $response = $this->getJson('/roles');
        $response->assertStatus(200);
        $response->assertJson([
            'data' => [
                'items' => [
                    ['name' => 'moderator'],
                    ['name' => 'admin'],
                    ['name' => 'super_admin'],
                ],
            ],
        ]);

        $this->assertNotSame('', $response->json('data.items.0.description'));
        $this->assertArrayNotHasKey('permissions', $response->json('data.items.0'));
    }

    public function testIndexCanBeSortedByAWhitelistedAttribute(): void
    {
        $this->actingAsUserWithRole('admin');

        $names = $this->getJson('/roles?sort=-name')->assertStatus(200)->json('data.items.*.name');

        $this->assertSame(['super_admin', 'moderator', 'admin'], $names);
    }

    public function testIndexRejectsSortingByAnAttributeOutsideTheWhitelist(): void
    {
        $this->actingAsUserWithRole('admin');

        $this->getJson('/roles?sort=is_system')->assertStatus(422);
    }

    public function testIndexForbiddenForBaseUser(): void
    {
        $this->actingAsUserWithRole(null);

        $this->getJson('/roles')->assertStatus(403);
    }

    public function testIndexForbiddenForModerator(): void
    {
        $this->actingAsUserWithRole('moderator');

        $this->getJson('/roles')->assertStatus(403);
    }

    // ==================== VIEW ====================

    /**
     * `role.view` (super admin): a role's composition, for the role builder.
     */
    public function testViewReturnsPermissionsForSuperAdmin(): void
    {
        $response = $this->getJson('/roles/'.$this->roleId('moderator'));
        $response->assertStatus(200);
        $response->assertJson(['data' => ['name' => 'moderator']]);
        // the permission set is not order-guaranteed, so check containment
        $response->assertJsonFragment(['name' => 'album.soft-delete.any']);
    }

    public function testViewForbiddenForAdmin(): void
    {
        $roleId = $this->roleId('moderator');
        $this->actingAsUserWithRole('admin');

        $this->getJson('/roles/'.$roleId)->assertStatus(403);
    }

    // ==================== CREATE ====================

    public function testCreateComposesRoleFromCatalog(): void
    {
        $this->postJson('/roles', [
            'name' => 'auditor',
            'description' => 'Read-only overseer',
            'permissions' => ['user.index.any', 'user.view.any', 'album.index.any'],
        ])
            ->assertStatus(201)
            ->assertJson(['data' => ['name' => 'auditor', 'is_system' => false]]);

        $roleId = (int) $this->grabFromTable('roles', ['name' => 'auditor'])['id'];
        $this->seeInTable('role_permission', ['role_id' => $roleId, 'permission_name' => 'user.index.any']);
        $this->seeInTable('role_permission', ['role_id' => $roleId, 'permission_name' => 'album.index.any']);
    }

    public function testCreateForbiddenForAdmin(): void
    {
        $this->actingAsUserWithRole('admin');

        $this->postJson('/roles', ['name' => 'wannabe', 'permissions' => []])->assertStatus(403);
    }

    /**
     * Roles can only be composed from catalog permissions — a made-up name
     * would never be checked by the code.
     */
    public function testCreateFailsWithUnknownPermission(): void
    {
        $this->postJson('/roles', [
            'name' => 'ghost',
            'permissions' => ['universe.explode'],
        ])->assertStatus(422);

        $this->dontSeeInTable('roles', ['name' => 'ghost']);
    }

    public function testCreateFailsWithDuplicateName(): void
    {
        $this->postJson('/roles', ['name' => 'admin', 'permissions' => []])->assertStatus(422);
    }

    public function testCreateFailsWithoutName(): void
    {
        $this->postJson('/roles', ['permissions' => []])->assertStatus(422);
    }

    // ==================== UPDATE ====================

    public function testUpdateReplacesPermissionSet(): void
    {
        $roleId = $this->insertRole('mutable', ['photo.delete.any']);

        $this->putJson('/roles/'.$roleId, ['permissions' => ['user.view.any']])->assertStatus(200);

        $this->seeInTable('role_permission', ['role_id' => $roleId, 'permission_name' => 'user.view.any']);
        $this->dontSeeInTable('role_permission', ['role_id' => $roleId, 'permission_name' => 'photo.delete.any']);
    }

    /**
     * A partial update without `permissions` leaves the set untouched.
     */
    public function testUpdateWithoutPermissionsKeepsSet(): void
    {
        $roleId = $this->insertRole('stable', ['photo.delete.any']);

        $this->putJson('/roles/'.$roleId, ['description' => 'New description'])->assertStatus(200);

        $this->seeInTable('role_permission', ['role_id' => $roleId, 'permission_name' => 'photo.delete.any']);
    }

    public function testUpdateCannotRenameSystemRole(): void
    {
        $this->putJson('/roles/'.$this->roleId('admin'), ['name' => 'boss'])->assertStatus(422);
        $this->seeInTable('roles', ['name' => 'admin']);
    }

    // ==================== DELETE ====================

    public function testDeleteRemovesCustomRoleAndAssignments(): void
    {
        $roleId = $this->insertRole('ephemeral', ['photo.delete.any']);
        $userId = $this->insertUser(['email' => 'holder@example.com']);
        $this->assignRole($userId, 'ephemeral');

        $this->deleteJson('/roles/'.$roleId)->assertStatus(204);

        $this->dontSeeInTable('roles', ['id' => $roleId]);
        $this->dontSeeInTable('user_role', ['role_id' => $roleId]);
    }

    public function testDeleteSystemRoleReturnsConflict(): void
    {
        $this->deleteJson('/roles/'.$this->roleId('moderator'))->assertStatus(409);
        $this->seeInTable('roles', ['name' => 'moderator']);
    }

    public function testDeleteForbiddenForAdmin(): void
    {
        $roleId = $this->insertRole('victim', []);
        $this->actingAsUserWithRole('admin');

        $this->deleteJson('/roles/'.$roleId)->assertStatus(403);
    }

    // ==================== LAST-ROLE-MANAGER INVARIANT ====================

    /**
     * Deleting the only role that still gives anyone `role.manage` would
     * brick role administration.
     */
    public function testDeleteLastManageRoleReturnsConflict(): void
    {
        $roleId = $this->insertRole('temp_root', ['role.manage']);
        $this->actingAsUserWithRole('temp_root');

        // the default super_admin from setUp() must not satisfy the invariant
        \Illuminate\Support\Facades\DB::table('user_role')->where('user_id', $this->authUserId)->delete();

        $this->deleteJson('/roles/'.$roleId)->assertStatus(409);
        $this->seeInTable('roles', ['id' => $roleId]);
    }

    public function testUpdateDroppingManageFromLastSourceReturnsConflict(): void
    {
        $roleId = $this->insertRole('temp_root', ['role.manage']);
        $this->actingAsUserWithRole('temp_root');

        \Illuminate\Support\Facades\DB::table('user_role')->where('user_id', $this->authUserId)->delete();

        $this->putJson('/roles/'.$roleId, ['permissions' => ['role.index']])->assertStatus(409);
        $this->seeInTable('role_permission', ['role_id' => $roleId, 'permission_name' => 'role.manage']);
    }

    // ==================== USER ROLE ASSIGNMENTS ====================

    public function testGetUserRolesForAdmin(): void
    {
        $userId = $this->insertUser(['email' => 'subject@example.com']);
        $this->assignRole($userId, 'moderator');
        $this->actingAsUserWithRole('admin');

        $this->getJson('/users/'.$userId.'/roles')
            ->assertStatus(200)
            ->assertJson(['data' => [['name' => 'moderator']]]);
    }

    public function testGetUserRolesForbiddenForBaseUser(): void
    {
        $userId = $this->insertUser(['email' => 'subject@example.com']);
        $this->actingAsUserWithRole(null);

        $this->getJson('/users/'.$userId.'/roles')->assertStatus(403);
    }

    public function testSetRolesReplacesSet(): void
    {
        $userId = $this->insertUser(['email' => 'subject@example.com']);
        $this->assignRole($userId, 'moderator');

        $this->putJson('/users/'.$userId.'/roles', ['roles' => ['admin']])
            ->assertStatus(200)
            ->assertJson(['data' => [['name' => 'admin']]]);

        $this->seeInTable('user_role', ['user_id' => $userId, 'role_id' => $this->roleId('admin')]);
        $this->dontSeeInTable('user_role', ['user_id' => $userId, 'role_id' => $this->roleId('moderator')]);
    }

    public function testSetRolesEmptyArrayRevokesAll(): void
    {
        $userId = $this->insertUser(['email' => 'subject@example.com']);
        $this->assignRole($userId, 'moderator');

        $this->putJson('/users/'.$userId.'/roles', ['roles' => []])->assertStatus(200);
        $this->dontSeeInTable('user_role', ['user_id' => $userId]);
    }

    public function testSetRolesFailsWithUnknownRole(): void
    {
        $userId = $this->insertUser(['email' => 'subject@example.com']);

        $this->putJson('/users/'.$userId.'/roles', ['roles' => ['nonexistent']])->assertStatus(422);
    }

    public function testSetRolesFailsWithoutRolesField(): void
    {
        $userId = $this->insertUser(['email' => 'subject@example.com']);

        $this->putJson('/users/'.$userId.'/roles', [])->assertStatus(422);
    }

    /**
     * Anti-escalation: an admin (role.assign without role.manage) can hand
     * out unprivileged roles but can never mint another admin...
     */
    public function testAdminCanGrantModerator(): void
    {
        $userId = $this->insertUser(['email' => 'subject@example.com']);
        $this->actingAsUserWithRole('admin');

        $this->putJson('/users/'.$userId.'/roles', ['roles' => ['moderator']])->assertStatus(200);
        $this->seeInTable('user_role', ['user_id' => $userId, 'role_id' => $this->roleId('moderator')]);
    }

    public function testAdminCannotGrantPrivilegedRole(): void
    {
        $userId = $this->insertUser(['email' => 'subject@example.com']);
        $this->actingAsUserWithRole('admin');

        $this->putJson('/users/'.$userId.'/roles', ['roles' => ['admin']])->assertStatus(403);
        $this->dontSeeInTable('user_role', ['user_id' => $userId]);
    }

    /**
     * ...nor demote one.
     */
    public function testAdminCannotRevokePrivilegedRole(): void
    {
        $userId = $this->insertUser(['email' => 'subject@example.com']);
        $this->assignRole($userId, 'admin');
        $this->actingAsUserWithRole('admin');

        $this->putJson('/users/'.$userId.'/roles', ['roles' => []])->assertStatus(403);
        $this->seeInTable('user_role', ['user_id' => $userId, 'role_id' => $this->roleId('admin')]);
    }

    /**
     * The last super admin cannot strip their own role.
     */
    public function testRevokingOwnLastSuperAdminReturnsConflict(): void
    {
        $this->putJson('/users/'.$this->authUserId.'/roles', ['roles' => []])->assertStatus(409);
        $this->seeInTable('user_role', ['user_id' => $this->authUserId]);
    }
}
