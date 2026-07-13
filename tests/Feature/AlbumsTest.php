<?php

namespace Tests\Feature;

use App\Services\PhotoUrlBuilder;
use Tests\TestCase;

class AlbumsTest extends TestCase
{
    // ==================== INDEX ====================

    public function testIndexReturnsSuccessResponse(): void
    {
        $this->getJson('/albums')
            ->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function testIndexDoesNotReturnPhotos(): void
    {
        $userId = $this->insertUser();

        $albumId = $this->insertRecord('albums', [
            'user_id' => $userId,
            'title' => 'Test Album',
        ]);

        $this->insertRecord('photos', [
            'album_id' => $albumId,
            'title' => 'Test Photo',
            'file_name' => 'image.jpg',
        ]);

        $response = $this->getJson('/albums');
        $response->assertStatus(200);

        $response->assertJson([
            'data' => [
                'items' => [
                    ['id' => $albumId, 'title' => 'Test Album'],
                ],
                'pagination' => [
                    'total' => 1,
                    'per_page' => 20,
                    'current_page' => 1,
                    'last_page' => 1,
                    'from' => 1,
                    'to' => 1,
                ],
            ],
        ]);
        $this->assertArrayNotHasKey('photos', $response->json('data.items.0'));
    }

    public function testIndexFiltersByTitle(): void
    {
        $userId = $this->insertUser();
        $this->insertRecord('albums', ['user_id' => $userId, 'title' => 'Holiday']);
        $this->insertRecord('albums', ['user_id' => $userId, 'title' => 'Work']);

        $response = $this->getJson('/albums?title=Holi');
        $response->assertStatus(200);
        $response->assertJson([
            'data' => [
                'items' => [['title' => 'Holiday']],
                'pagination' => ['total' => 1],
            ],
        ]);
        $response->assertJsonMissing(['title' => 'Work']);
    }

    public function testIndexFiltersByUserId(): void
    {
        $userOne = $this->insertUser(['email' => 'one@example.com']);
        $userTwo = $this->insertUser(['email' => 'two@example.com']);
        $this->insertRecord('albums', ['user_id' => $userOne, 'title' => 'Mine']);
        $this->insertRecord('albums', ['user_id' => $userTwo, 'title' => 'Theirs']);

        $response = $this->getJson('/albums?user_id='.$userOne);
        $response->assertStatus(200);
        $response->assertJson([
            'data' => [
                'items' => [['title' => 'Mine']],
                'pagination' => ['total' => 1],
            ],
        ]);
        $response->assertJsonMissing(['title' => 'Theirs']);
    }

    public function testIndexSortsByTitleDescending(): void
    {
        $userId = $this->insertUser();
        $this->insertRecord('albums', ['user_id' => $userId, 'title' => 'Apple']);
        $this->insertRecord('albums', ['user_id' => $userId, 'title' => 'Zebra']);

        $response = $this->getJson('/albums?sort=-title');
        $response->assertStatus(200);
        $this->assertSame('Zebra', $response->json('data.items.0.title'));
    }

    public function testIndexRejectsUnknownSortField(): void
    {
        $this->getJson('/albums?sort=secret')
            ->assertStatus(422)
            ->assertJson(['success' => false]);
    }

    // ==================== VIEW ====================

    public function testViewReturnsAlbumWithPhotosAndUserFields(): void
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
            'title' => 'First Photo',
            'file_name' => 'image1.jpg',
            'source' => 'seed',
        ]);

        $this->getJson('/albums/'.$albumId)
            ->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'id' => $albumId,
                    'title' => 'My Album',
                    'first_name' => 'Jane',
                    'last_name' => 'Smith',
                    'photos' => [
                        [
                            'title' => 'First Photo',
                            'url' => PhotoUrlBuilder::build('image1.jpg', 'seed'),
                        ],
                    ],
                ],
            ]);
    }

    public function testViewReturnsNotFoundForInvalidId(): void
    {
        $this->getJson('/albums/99999')
            ->assertStatus(404)
            ->assertJson(['success' => false]);
    }

    // ==================== CREATE ====================

    /**
     * The album is owned by the authenticated user, no user_id in the body.
     */
    public function testCreateAssignsAlbumToAuthenticatedUser(): void
    {
        $this->postJson('/albums', ['title' => 'New Album'])
            ->assertStatus(201)
            ->assertJson([
                'success' => true,
                'data' => ['title' => 'New Album'],
            ]);

        $row = $this->grabFromTable('albums', ['title' => 'New Album']);
        $this->assertSame($this->authUserId, (int) $row['user_id']);
    }

    /**
     * A client-supplied user_id must be ignored — ownership always comes
     * from the authenticated user, never from the request body.
     */
    public function testCreateIgnoresClientSuppliedUserId(): void
    {
        $otherUserId = $this->insertUser(['email' => 'other@example.com']);

        $this->postJson('/albums', [
            'title' => 'Sneaky Album',
            'user_id' => $otherUserId,
        ])->assertStatus(201);

        $row = $this->grabFromTable('albums', ['title' => 'Sneaky Album']);
        $this->assertSame($this->authUserId, (int) $row['user_id']);
    }

    public function testCreateFailsWithMissingTitle(): void
    {
        $this->postJson('/albums', [])
            ->assertStatus(422)
            ->assertJson(['success' => false]);
    }

    // ==================== UPDATE ====================

    public function testUpdateWithPartialDataUpdatesOnlySentFields(): void
    {
        $userId = $this->insertUser();

        $albumId = $this->insertRecord('albums', [
            'user_id' => $userId,
            'title' => 'Old Title',
        ]);

        $this->putJson('/albums/'.$albumId, ['title' => 'New Title'])
            ->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => ['title' => 'New Title'],
            ]);

        $row = $this->grabFromTable('albums', ['id' => $albumId]);
        $this->assertSame($userId, (int) $row['user_id']);
    }

    /**
     * The owner is immutable: a user_id in the update body is ignored.
     */
    public function testUpdateCannotChangeOwner(): void
    {
        $ownerId = $this->insertUser(['email' => 'owner@example.com']);
        $otherId = $this->insertUser(['email' => 'other@example.com']);

        $albumId = $this->insertRecord('albums', [
            'user_id' => $ownerId,
            'title' => 'Original',
        ]);

        $this->putJson('/albums/'.$albumId, [
            'title' => 'Renamed',
            'user_id' => $otherId,
        ])->assertStatus(200);

        $row = $this->grabFromTable('albums', ['id' => $albumId]);
        $this->assertSame($ownerId, (int) $row['user_id']); // owner unchanged
        $this->assertSame('Renamed', $row['title']);
    }

    public function testUpdateFailsWithTooLongTitle(): void
    {
        $userId = $this->insertUser();

        $albumId = $this->insertRecord('albums', [
            'user_id' => $userId,
            'title' => 'Old Title',
        ]);

        $this->putJson('/albums/'.$albumId, ['title' => str_repeat('a', 256)])
            ->assertStatus(422)
            ->assertJson(['success' => false]);
    }

    // ==================== DELETE ====================

    public function testDeleteReturnsNoContent(): void
    {
        $userId = $this->insertUser();

        $albumId = $this->insertRecord('albums', [
            'user_id' => $userId,
            'title' => 'To Delete',
        ]);

        $this->deleteJson('/albums/'.$albumId)->assertStatus(204);
        $this->dontSeeInTable('albums', ['id' => $albumId]);
    }

    // ==================== MY ALBUMS ====================

    public function testMyReturnsOnlyOwnAlbums(): void
    {
        $strangerId = $this->insertUser(['email' => 'stranger@example.com']);
        $this->insertRecord('albums', ['user_id' => $strangerId, 'title' => 'Foreign']);

        $userId = $this->actingAsUserWithRole(null);
        $this->insertRecord('albums', ['user_id' => $userId, 'title' => 'Mine']);

        $response = $this->getJson('/albums/my');
        $response->assertStatus(200);
        $response->assertJson([
            'data' => [
                'items' => [['title' => 'Mine']],
                'pagination' => ['total' => 1],
            ],
        ]);
        $response->assertJsonMissing(['title' => 'Foreign']);
    }

    public function testMyExcludesSoftDeletedAlbums(): void
    {
        $userId = $this->actingAsUserWithRole(null);
        $this->insertRecord('albums', ['user_id' => $userId, 'title' => 'Alive']);
        $this->insertRecord('albums', ['user_id' => $userId, 'title' => 'Flagged', 'is_deleted' => 1]);

        $response = $this->getJson('/albums/my');
        $response->assertStatus(200);
        $response->assertJson(['data' => ['pagination' => ['total' => 1]]]);
        $response->assertJsonMissing(['title' => 'Flagged']);
    }

    // ==================== ACCESS (RBAC) ====================

    /**
     * The full listing is the admin/moderator page; a base user has /albums/my.
     */
    public function testIndexForbiddenForBaseUser(): void
    {
        $this->actingAsUserWithRole(null);

        $this->getJson('/albums')
            ->assertStatus(403)
            ->assertJson(['success' => false]);
    }

    public function testCreateAllowedForBaseUser(): void
    {
        $userId = $this->actingAsUserWithRole(null);

        $this->postJson('/albums', ['title' => 'Base Album'])->assertStatus(201);

        $row = $this->grabFromTable('albums', ['title' => 'Base Album']);
        $this->assertSame($userId, (int) $row['user_id']);
    }

    public function testViewOwnAlbumAllowedForBaseUser(): void
    {
        $userId = $this->actingAsUserWithRole(null);
        $albumId = $this->insertRecord('albums', ['user_id' => $userId, 'title' => 'Mine']);

        $this->getJson('/albums/'.$albumId)
            ->assertStatus(200)
            ->assertJson(['data' => ['id' => $albumId, 'title' => 'Mine']]);
    }

    public function testViewForeignAlbumForbiddenForBaseUser(): void
    {
        $albumId = $this->insertRecord('albums', [
            'user_id' => $this->insertUser(['email' => 'owner@example.com']),
            'title' => 'Foreign',
        ]);
        $this->actingAsUserWithRole(null);

        $this->getJson('/albums/'.$albumId)->assertStatus(403);
    }

    public function testUpdateForeignAlbumForbiddenForBaseUser(): void
    {
        $albumId = $this->insertRecord('albums', [
            'user_id' => $this->insertUser(['email' => 'owner@example.com']),
            'title' => 'Foreign',
        ]);
        $this->actingAsUserWithRole(null);

        $this->putJson('/albums/'.$albumId, ['title' => 'Hacked'])->assertStatus(403);
    }

    public function testUpdateForeignAlbumAllowedForModerator(): void
    {
        $albumId = $this->insertRecord('albums', [
            'user_id' => $this->insertUser(['email' => 'owner@example.com']),
            'title' => 'Foreign',
        ]);
        $this->actingAsUserWithRole('moderator');

        $this->putJson('/albums/'.$albumId, ['title' => 'Moderated'])->assertStatus(200);
    }

    // ==================== SOFT DELETE / RESTORE ====================

    /**
     * The owner deletes their own album outright — no review needed.
     */
    public function testDeleteByOwnerIsPermanent(): void
    {
        $userId = $this->actingAsUserWithRole(null);
        $albumId = $this->insertRecord('albums', ['user_id' => $userId, 'title' => 'Mine']);

        $this->deleteJson('/albums/'.$albumId)->assertStatus(204);
        $this->dontSeeInTable('albums', ['id' => $albumId]);
    }

    /**
     * A moderator's DELETE only flags the album for review.
     */
    public function testDeleteByModeratorIsSoft(): void
    {
        $albumId = $this->insertRecord('albums', [
            'user_id' => $this->insertUser(['email' => 'owner@example.com']),
            'title' => 'Suspicious',
        ]);
        $this->actingAsUserWithRole('moderator');

        $this->deleteJson('/albums/'.$albumId, ['reason' => 'spam'])->assertStatus(204);

        $row = $this->grabFromTable('albums', ['id' => $albumId]);
        $this->assertSame(1, (int) $row['is_deleted']);
        $this->assertSame('spam', $row['delete_reason']);
    }

    /**
     * Pseudo-deletion must never cascade: the photos and their on-disk files
     * have to survive so a later restore brings the album back intact.
     */
    public function testSoftDeleteKeepsPhotosAndFiles(): void
    {
        $albumId = $this->insertRecord('albums', [
            'user_id' => $this->insertUser(['email' => 'owner@example.com']),
            'title' => 'Keep My Photos',
        ]);
        $photoId = $this->insertRecord('photos', [
            'album_id' => $albumId,
            'title' => 'Kept',
            'file_name' => 'file.webp',
            'source' => 'photo',
        ]);

        $dir = storage_path('app/testing/uploads/albums/'.$albumId);
        @mkdir($dir, 0777, true);
        file_put_contents($dir.'/file.webp', 'x');

        $this->actingAsUserWithRole('moderator');

        $this->deleteJson('/albums/'.$albumId, ['reason' => 'spam'])->assertStatus(204);

        // album flagged, but nothing underneath it was touched
        $this->seeInTable('albums', ['id' => $albumId, 'is_deleted' => 1]);
        $this->seeInTable('photos', ['id' => $photoId]);
        $this->assertFileExists($dir.'/file.webp');
    }

    public function testModeratorSoftDeleteIsIdempotent(): void
    {
        $albumId = $this->insertRecord('albums', [
            'user_id' => $this->insertUser(['email' => 'owner@example.com']),
            'title' => 'Twice',
            'is_deleted' => 1,
            'delete_reason' => 'original reason',
        ]);
        $this->actingAsUserWithRole('moderator');

        $this->deleteJson('/albums/'.$albumId, ['reason' => 'second attempt'])->assertStatus(204);

        $row = $this->grabFromTable('albums', ['id' => $albumId]);
        $this->assertSame('original reason', $row['delete_reason']);
    }

    public function testModeratorSoftDeleteRejectsTooLongReason(): void
    {
        $albumId = $this->insertRecord('albums', [
            'user_id' => $this->insertUser(['email' => 'owner@example.com']),
            'title' => 'Reasoned',
        ]);
        $this->actingAsUserWithRole('moderator');

        $this->deleteJson('/albums/'.$albumId, ['reason' => str_repeat('a', 256)])->assertStatus(422);
        $this->seeInTable('albums', ['id' => $albumId, 'is_deleted' => 0]);
    }

    /**
     * The admin's DELETE is permanent, including for albums already flagged
     * by a moderator (the review verdict).
     */
    public function testDeleteByAdminIsPermanentEvenWhenSoftDeleted(): void
    {
        $albumId = $this->insertRecord('albums', [
            'user_id' => $this->insertUser(['email' => 'owner@example.com']),
            'title' => 'Condemned',
            'is_deleted' => 1,
        ]);
        $this->actingAsUserWithRole('admin');

        $this->deleteJson('/albums/'.$albumId)->assertStatus(204);
        $this->dontSeeInTable('albums', ['id' => $albumId]);
    }

    /**
     * For its owner a flagged album does not exist until it is restored.
     */
    public function testOwnerGetsNotFoundForSoftDeletedAlbum(): void
    {
        $userId = $this->actingAsUserWithRole(null);
        $albumId = $this->insertRecord('albums', [
            'user_id' => $userId,
            'title' => 'On moderation',
            'is_deleted' => 1,
        ]);

        $this->getJson('/albums/'.$albumId)->assertStatus(404);
        $this->putJson('/albums/'.$albumId, ['title' => 'Renamed'])->assertStatus(404);
        $this->deleteJson('/albums/'.$albumId)->assertStatus(404);
        $this->seeInTable('albums', ['id' => $albumId]);
    }

    public function testModeratorSeesSoftDeletedAlbum(): void
    {
        $albumId = $this->insertRecord('albums', [
            'user_id' => $this->insertUser(['email' => 'owner@example.com']),
            'title' => 'Under review',
            'is_deleted' => 1,
            'delete_reason' => 'reported',
        ]);
        $this->actingAsUserWithRole('moderator');

        $this->getJson('/albums/'.$albumId)
            ->assertStatus(200)
            ->assertJson(['data' => ['is_deleted' => true, 'delete_reason' => 'reported']]);
    }

    public function testIndexExcludesSoftDeletedByDefault(): void
    {
        $userId = $this->insertUser();
        $this->insertRecord('albums', ['user_id' => $userId, 'title' => 'Alive']);
        $this->insertRecord('albums', ['user_id' => $userId, 'title' => 'Flagged', 'is_deleted' => 1]);

        $response = $this->getJson('/albums');
        $response->assertStatus(200);
        $response->assertJson(['data' => ['pagination' => ['total' => 1]]]);
        $response->assertJsonMissing(['title' => 'Flagged']);
    }

    /**
     * The review queue: `?is_deleted=1` lists only flagged albums.
     */
    public function testIndexWithDeletedFilterShowsOnlyDeleted(): void
    {
        $userId = $this->insertUser();
        $this->insertRecord('albums', ['user_id' => $userId, 'title' => 'Alive']);
        $this->insertRecord('albums', ['user_id' => $userId, 'title' => 'Flagged', 'is_deleted' => 1]);

        $response = $this->getJson('/albums?is_deleted=1');
        $response->assertStatus(200);
        $response->assertJson([
            'data' => [
                'items' => [['title' => 'Flagged']],
                'pagination' => ['total' => 1],
            ],
        ]);
        $response->assertJsonMissing(['title' => 'Alive']);
    }

    public function testRestoreByAdminClearsFlagAndReason(): void
    {
        $albumId = $this->insertRecord('albums', [
            'user_id' => $this->insertUser(['email' => 'owner@example.com']),
            'title' => 'Pardoned',
            'is_deleted' => 1,
            'delete_reason' => 'mistake',
        ]);
        $this->actingAsUserWithRole('admin');

        $this->postJson('/albums/'.$albumId.'/restore')
            ->assertStatus(200)
            ->assertJson(['data' => ['id' => $albumId, 'is_deleted' => false, 'delete_reason' => null]]);

        $row = $this->grabFromTable('albums', ['id' => $albumId]);
        $this->assertSame(0, (int) $row['is_deleted']);
        $this->assertNull($row['delete_reason']);
    }

    public function testRestoreForbiddenForModerator(): void
    {
        $albumId = $this->insertRecord('albums', [
            'user_id' => $this->insertUser(['email' => 'owner@example.com']),
            'title' => 'Still flagged',
            'is_deleted' => 1,
        ]);
        $this->actingAsUserWithRole('moderator');

        $this->postJson('/albums/'.$albumId.'/restore')->assertStatus(403);
        $this->seeInTable('albums', ['id' => $albumId, 'is_deleted' => 1]);
    }
}
