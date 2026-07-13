<?php

namespace Tests\Feature;

use Tests\TestCase;

class UsersTest extends TestCase
{
    // ==================== INDEX ====================

    public function testIndexReturnsSuccessResponse(): void
    {
        $this->getJson('/users')
            ->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function testIndexReturnsOnlyExpectedFields(): void
    {
        $this->insertUser();

        $response = $this->getJson('/users');
        $response->assertStatus(200);

        // total counts the inserted user plus the authenticated user from setUp()
        $response->assertJsonFragment(['first_name' => 'John', 'last_name' => 'Doe', 'email' => 'john.doe@example.com']);
        $response->assertJson([
            'data' => [
                'pagination' => [
                    'total' => 2,
                    'per_page' => 20,
                    'current_page' => 1,
                    'last_page' => 1,
                    'from' => 1,
                    'to' => 2,
                ],
            ],
        ]);
        $response->assertJsonMissing(['password_hash' => '$2y$13$hashedpassword']);
    }

    public function testIndexOutOfRangePageReturnsEmptyItems(): void
    {
        $this->insertUser();

        // Only one page of data exists; requesting page 99 must not clamp to page 1.
        $this->getJson('/users?page=99')
            ->assertStatus(200)
            ->assertJson([
                'data' => [
                    'items' => [],
                    'pagination' => [
                        'total' => 2,
                        'per_page' => 20,
                        'current_page' => 99,
                        'last_page' => 1,
                        'from' => 0,
                        'to' => 0,
                    ],
                ],
            ]);
    }

    public function testIndexFiltersByPartialName(): void
    {
        $this->insertUser(); // John Doe; the 'Auth' user from setUp() must not match

        $this->getJson('/users?first_name=ohn')
            ->assertStatus(200)
            ->assertJson([
                'data' => [
                    'items' => [['first_name' => 'John']],
                    'pagination' => ['total' => 1],
                ],
            ]);
    }

    public function testIndexSortsByFieldDescending(): void
    {
        $this->insertUser(['first_name' => 'Aaron', 'email' => 'aaron@example.com']);
        $this->insertUser(['first_name' => 'Zoe', 'email' => 'zoe@example.com']);

        $response = $this->getJson('/users?sort=-first_name');
        $response->assertStatus(200);
        $this->assertSame('Zoe', $response->json('data.items.0.first_name'));
    }

    public function testIndexRespectsPerPage(): void
    {
        // two extra users + the 'Auth' user from setUp() = 3 total
        $this->insertUser(['email' => 'a@example.com']);
        $this->insertUser(['email' => 'b@example.com']);

        $this->getJson('/users?per_page=2')
            ->assertStatus(200)
            ->assertJson([
                'data' => [
                    'pagination' => [
                        'total' => 3,
                        'per_page' => 2,
                        'last_page' => 2,
                        'to' => 2,
                    ],
                ],
            ]);
    }

    public function testIndexRejectsUnknownSortField(): void
    {
        $this->getJson('/users?sort=password_hash')
            ->assertStatus(422)
            ->assertJson(['success' => false]);
    }

    public function testIndexRejectsTooLargePerPage(): void
    {
        $this->getJson('/users?per_page=9999')
            ->assertStatus(422)
            ->assertJson(['success' => false]);
    }

    // ==================== VIEW ====================

    public function testViewReturnsUserWithAlbums(): void
    {
        $userId = $this->insertUser([
            'first_name' => 'Jane',
            'last_name' => 'Smith',
            'email' => 'jane.smith@example.com',
        ]);

        $albumId = $this->insertRecord('albums', [
            'user_id' => $userId,
            'title' => 'My Album',
        ]);

        $this->insertRecord('photos', [
            'album_id' => $albumId,
            'title' => 'My Photo',
            'file_name' => 'image.jpg',
        ]);

        $this->getJson('/users/'.$userId)
            ->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'id' => $userId,
                    'first_name' => 'Jane',
                    'last_name' => 'Smith',
                    'email' => 'jane.smith@example.com',
                    'albums' => [
                        ['title' => 'My Album'],
                    ],
                ],
            ]);
    }

    public function testViewReturnsNotFoundForInvalidId(): void
    {
        $this->getJson('/users/99999')
            ->assertStatus(404)
            ->assertJson(['success' => false]);
    }

    // ==================== CREATE ====================

    public function testCreateReturnsCreatedUser(): void
    {
        $this->postJson('/users', [
            'first_name' => 'New',
            'last_name' => 'User',
            'email' => 'new.user@example.com',
            'password' => 'secret123',
        ])
            ->assertStatus(201)
            ->assertJson([
                'success' => true,
                'data' => [
                    'first_name' => 'New',
                    'last_name' => 'User',
                    'email' => 'new.user@example.com',
                ],
            ]);
    }

    public function testCreateStoresPasswordAsHash(): void
    {
        $this->postJson('/users', [
            'first_name' => 'Hash',
            'last_name' => 'Check',
            'email' => 'hash.check@example.com',
            'password' => 'secret123',
        ])->assertStatus(201);

        $row = $this->grabFromTable('users', ['first_name' => 'Hash']);
        $this->assertNotSame('secret123', $row['password_hash']);
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('secret123', $row['password_hash']));
    }

    public function testCreateFailsWithMissingFields(): void
    {
        $this->postJson('/users', [
            'first_name' => 'Only First Name',
        ])->assertStatus(422)->assertJson(['success' => false]);
    }

    public function testCreateFailsWithoutPassword(): void
    {
        $this->postJson('/users', [
            'first_name' => 'New',
            'last_name' => 'User',
            'email' => 'new.user@example.com',
            'password_hash' => '$2y$13$hashedpassword',
        ])->assertStatus(422)->assertJson(['success' => false]);
    }

    public function testCreateFailsWithTooShortPassword(): void
    {
        $this->postJson('/users', [
            'first_name' => 'New',
            'last_name' => 'User',
            'email' => 'new.user@example.com',
            'password' => '123',
        ])->assertStatus(422)->assertJson(['success' => false]);
    }

    public function testCreateFailsWithInvalidEmail(): void
    {
        $this->postJson('/users', [
            'first_name' => 'New',
            'last_name' => 'User',
            'email' => 'not-an-email',
            'password' => 'secret123',
        ])->assertStatus(422)->assertJson(['success' => false]);
    }

    public function testCreateFailsWithDuplicateEmail(): void
    {
        // the authenticated user from setUp() already owns this email
        $this->postJson('/users', [
            'first_name' => 'New',
            'last_name' => 'User',
            'email' => self::AUTH_USER_EMAIL,
            'password' => 'secret123',
        ])
            ->assertStatus(422)
            ->assertJson(['success' => false])
            ->assertJsonPath('data.error.email.0', 'The email has already been taken.');
    }

    public function testCreateIgnoresServerManagedFields(): void
    {
        $this->postJson('/users', [
            'first_name' => 'Sneaky',
            'last_name' => 'User',
            'email' => 'sneaky.user@example.com',
            'password' => 'secret123',
            'auth_key' => 'client-supplied-key',
            'access_token' => 'client-supplied-token',
            'password_hash' => '$2y$13$client-supplied-hash',
        ])->assertStatus(201);

        $row = $this->grabFromTable('users', ['first_name' => 'Sneaky']);
        $this->assertNull($row['auth_key']);
        $this->assertNull($row['access_token']);
        // the stored hash comes from 'password', never from the client-supplied hash
        $this->assertNotSame('$2y$13$client-supplied-hash', $row['password_hash']);
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('secret123', $row['password_hash']));
    }

    // ==================== UPDATE ====================

    public function testUpdateReturnsUpdatedUser(): void
    {
        $userId = $this->insertUser([
            'first_name' => 'Old',
            'last_name' => 'Name',
            'email' => 'old.name@example.com',
        ]);

        $this->putJson('/users/'.$userId, [
            'first_name' => 'New',
            'last_name' => 'Name',
        ])
            ->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => ['first_name' => 'New'],
            ]);
    }

    public function testUpdateReturnsNotFoundForInvalidId(): void
    {
        $this->putJson('/users/99999', ['first_name' => 'Test'])
            ->assertStatus(404)
            ->assertJson(['success' => false]);
    }

    public function testUpdateChangesEmail(): void
    {
        $userId = $this->insertUser([
            'first_name' => 'Old',
            'last_name' => 'Name',
            'email' => 'old.name@example.com',
        ]);

        $this->putJson('/users/'.$userId, ['email' => 'brand.new@example.com'])
            ->assertStatus(200)
            ->assertJson(['success' => true, 'data' => ['email' => 'brand.new@example.com']]);
    }

    public function testUpdateKeepsOwnEmail(): void
    {
        // sending the user's current email must not trigger the unique check
        $userId = $this->insertUser([
            'first_name' => 'Old',
            'last_name' => 'Name',
            'email' => 'old.name@example.com',
        ]);

        $this->putJson('/users/'.$userId, [
            'first_name' => 'New',
            'email' => 'old.name@example.com',
        ])
            ->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => ['first_name' => 'New', 'email' => 'old.name@example.com'],
            ]);
    }

    public function testUpdateFailsWithEmailTakenByAnotherUser(): void
    {
        $userId = $this->insertUser([
            'first_name' => 'Old',
            'last_name' => 'Name',
            'email' => 'old.name@example.com',
        ]);

        // the authenticated user from setUp() already owns this email
        $this->putJson('/users/'.$userId, ['email' => self::AUTH_USER_EMAIL])
            ->assertStatus(422)
            ->assertJson(['success' => false]);

        $row = $this->grabFromTable('users', ['id' => $userId]);
        $this->assertSame('old.name@example.com', $row['email']);
    }

    public function testUpdateWithoutPasswordKeepsPasswordHash(): void
    {
        $userId = $this->insertUser([
            'first_name' => 'Old',
            'last_name' => 'Name',
            'email' => 'old.name@example.com',
            'password_hash' => '$2y$13$originalhash',
        ]);

        $this->putJson('/users/'.$userId, ['first_name' => 'New'])->assertStatus(200);

        $row = $this->grabFromTable('users', ['id' => $userId]);
        $this->assertSame('$2y$13$originalhash', $row['password_hash']);
    }

    public function testUpdateWithPasswordChangesPasswordHash(): void
    {
        $userId = $this->insertUser([
            'first_name' => 'Old',
            'last_name' => 'Name',
            'email' => 'old.name@example.com',
            'password_hash' => '$2y$13$originalhash',
        ]);

        $this->putJson('/users/'.$userId, ['password' => 'newsecret'])->assertStatus(200);

        $row = $this->grabFromTable('users', ['id' => $userId]);
        $this->assertNotSame('$2y$13$originalhash', $row['password_hash']);
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('newsecret', $row['password_hash']));
    }

    public function testUpdateIgnoresClientSuppliedPasswordHash(): void
    {
        $userId = $this->insertUser([
            'first_name' => 'Old',
            'last_name' => 'Name',
            'email' => 'old.name@example.com',
            'password_hash' => '$2y$13$originalhash',
        ]);

        $this->putJson('/users/'.$userId, ['password_hash' => '$2y$13$client-supplied-hash'])
            ->assertStatus(200);

        $row = $this->grabFromTable('users', ['id' => $userId]);
        $this->assertSame('$2y$13$originalhash', $row['password_hash']);
    }

    public function testUpdateFailsWithTooLongFirstName(): void
    {
        $userId = $this->insertUser([
            'first_name' => 'Old',
            'last_name' => 'Name',
            'email' => 'old.name@example.com',
        ]);

        $this->putJson('/users/'.$userId, ['first_name' => str_repeat('a', 256)])
            ->assertStatus(422)
            ->assertJson(['success' => false]);
    }

    // ==================== ME ====================

    public function testMeReturnsCurrentUserWithRoles(): void
    {
        $this->getJson('/users/me')
            ->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'id' => $this->authUserId,
                    'email' => self::AUTH_USER_EMAIL,
                    'roles' => ['super_admin'],
                ],
            ]);
    }

    public function testMeForBaseUserHasNoRoles(): void
    {
        $userId = $this->actingAsUserWithRole(null);

        $this->getJson('/users/me')
            ->assertStatus(200)
            ->assertJson(['data' => ['id' => $userId, 'roles' => []]]);
    }

    public function testMeRequiresAuthentication(): void
    {
        $this->withoutToken()->getJson('/users/me')->assertStatus(401);
    }

    public function testMePermissionsReturnsRoleGrantedPermissions(): void
    {
        $this->actingAsUserWithRole('moderator');

        $response = $this->getJson('/users/me/permissions');
        $response->assertStatus(200);
        $response->assertJson(['data' => ['roles' => ['moderator']]]);

        $this->assertContains('album.soft-delete.any', $response->json('data.permissions'));
        $this->assertNotContains('role.manage', $response->json('data.permissions'));
    }

    /**
     * A base user (no roles) has no role-granted permissions — everything
     * they can do with their own records is implicit.
     */
    public function testMePermissionsForBaseUserIsEmpty(): void
    {
        $this->actingAsUserWithRole(null);

        $this->getJson('/users/me/permissions')
            ->assertStatus(200)
            ->assertJson(['data' => ['roles' => [], 'permissions' => []]]);
    }

    /**
     * The union over several roles is returned.
     */
    public function testMePermissionsMergesMultipleRoles(): void
    {
        $this->insertRole('reporter', ['permission.index']);
        $userId = $this->actingAsUserWithRole('moderator');
        $this->assignRole($userId, 'reporter');

        $response = $this->getJson('/users/me/permissions');
        $response->assertStatus(200);

        $this->assertSame(['moderator', 'reporter'], $response->json('data.roles'));
        $this->assertContains('permission.index', $response->json('data.permissions'));
        $this->assertContains('album.soft-delete.any', $response->json('data.permissions'));
    }

    // ==================== ACCESS (RBAC) ====================

    public function testIndexForbiddenForBaseUser(): void
    {
        $this->actingAsUserWithRole(null);

        $this->getJson('/users')->assertStatus(403)->assertJson(['success' => false]);
    }

    public function testIndexAllowedForModerator(): void
    {
        $this->actingAsUserWithRole('moderator');

        $this->getJson('/users')->assertStatus(200);
    }

    public function testViewForbiddenForBaseUser(): void
    {
        $this->actingAsUserWithRole(null);

        $this->getJson('/users/'.$this->authUserId)->assertStatus(403);
    }

    public function testCreateForbiddenForModerator(): void
    {
        $this->actingAsUserWithRole('moderator');

        $this->postJson('/users', [
            'first_name' => 'New',
            'last_name' => 'User',
            'email' => 'new.user@example.com',
            'password' => 'secret123',
        ])->assertStatus(403);
    }

    public function testUpdateSelfAllowedForBaseUser(): void
    {
        $userId = $this->actingAsUserWithRole(null);

        $this->putJson('/users/'.$userId, ['first_name' => 'Renamed'])
            ->assertStatus(200)
            ->assertJson(['data' => ['first_name' => 'Renamed']]);
    }

    public function testUpdateOtherUserForbiddenForBaseUser(): void
    {
        $otherId = $this->insertUser(['email' => 'victim@example.com']);
        $this->actingAsUserWithRole(null);

        $this->putJson('/users/'.$otherId, ['first_name' => 'Hacked'])->assertStatus(403);
    }

    public function testDeleteForbiddenForModerator(): void
    {
        $targetId = $this->insertUser(['email' => 'target@example.com']);
        $this->actingAsUserWithRole('moderator');

        $this->deleteJson('/users/'.$targetId)->assertStatus(403);
        $this->seeInTable('users', ['id' => $targetId]);
    }

    /**
     * An admin must never be able to take over or remove a role manager's
     * account.
     */
    public function testAdminCannotUpdateSuperAdmin(): void
    {
        $this->actingAsUserWithRole('admin');

        $this->putJson('/users/'.$this->authUserId, ['password' => 'takeover1'])->assertStatus(403);
    }

    public function testAdminCannotDeleteSuperAdmin(): void
    {
        $this->actingAsUserWithRole('admin');

        $this->deleteJson('/users/'.$this->authUserId)->assertStatus(403);
        $this->seeInTable('users', ['id' => $this->authUserId]);
    }

    /**
     * Deleting the only account that can manage roles is blocked, even for
     * that account itself.
     */
    public function testDeleteLastSuperAdminReturnsConflict(): void
    {
        $this->deleteJson('/users/'.$this->authUserId)->assertStatus(409);
        $this->seeInTable('users', ['id' => $this->authUserId]);
    }

    // ==================== DELETE ====================

    public function testDeleteReturnsNoContent(): void
    {
        $userId = $this->insertUser([
            'first_name' => 'To',
            'last_name' => 'Delete',
            'email' => 'to.delete@example.com',
        ]);

        $this->deleteJson('/users/'.$userId)->assertStatus(204);
        $this->dontSeeInTable('users', ['id' => $userId]);
    }

    /**
     * Deleting a user must take everything they own with them: their albums
     * (soft-deleted ones included), the photos in those albums, and the upload
     * directories on disk.
     */
    public function testDeleteCascadesAlbumsPhotosAndFiles(): void
    {
        $userId = $this->insertUser([
            'first_name' => 'Owner',
            'last_name' => 'ToWipe',
            'email' => 'owner.wipe@example.com',
        ]);

        $liveAlbumId = $this->insertRecord('albums', ['user_id' => $userId, 'title' => 'Live']);
        $softAlbumId = $this->insertRecord('albums', [
            'user_id' => $userId,
            'title' => 'Soft',
            'is_deleted' => 1,
        ]);

        foreach ([$liveAlbumId, $softAlbumId] as $albumId) {
            $this->insertRecord('photos', [
                'album_id' => $albumId,
                'title' => 'Photo '.$albumId,
                'file_name' => 'file.webp',
                'source' => 'photo',
            ]);
            $this->createAlbumFile($albumId, 'file.webp');
        }

        $this->deleteJson('/users/'.$userId)->assertStatus(204);

        $this->dontSeeInTable('users', ['id' => $userId]);
        $this->dontSeeInTable('albums', ['user_id' => $userId]);
        $this->dontSeeInTable('photos', ['album_id' => $liveAlbumId]);
        $this->dontSeeInTable('photos', ['album_id' => $softAlbumId]);

        $this->assertDirectoryDoesNotExist($this->albumDir($liveAlbumId));
        $this->assertDirectoryDoesNotExist($this->albumDir($softAlbumId));
    }

    private function albumDir(int $albumId): string
    {
        return storage_path('app/testing/uploads/albums/'.$albumId);
    }

    private function createAlbumFile(int $albumId, string $fileName): void
    {
        $dir = $this->albumDir($albumId);
        @mkdir($dir, 0777, true);
        file_put_contents($dir.'/'.$fileName, 'x');
    }

    public function testDeleteReturnsNotFoundForInvalidId(): void
    {
        $this->deleteJson('/users/99999')
            ->assertStatus(404)
            ->assertJson(['success' => false]);
    }
}
