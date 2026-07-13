<?php

namespace Tests\Feature;

use App\Services\PhotoUrlBuilder;
use Illuminate\Http\UploadedFile;
use Imagick;
use ImagickPixel;
use Tests\TestCase;

class PhotosTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // start each test with an empty upload area
        if (is_dir($this->uploadRoot())) {
            $this->removeDirectory($this->uploadRoot());
        }
    }

    // ==================== INDEX ====================

    public function testIndexReturnsPhotosOfAlbum(): void
    {
        $albumId = $this->insertAlbum();
        $this->insertPhoto($albumId, ['title' => 'Photo A']);
        $this->insertPhoto($albumId, ['title' => 'Photo B']);

        $this->getJson('/albums/'.$albumId.'/photos')
            ->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'items' => [
                        ['title' => 'Photo A'],
                        ['title' => 'Photo B'],
                    ],
                    'pagination' => [
                        'total' => 2,
                        'per_page' => 20,
                        'current_page' => 1,
                    ],
                ],
            ]);
    }

    public function testIndexReturnsOnlyPhotosOfTheGivenAlbum(): void
    {
        $albumId = $this->insertAlbum();
        $otherAlbumId = $this->insertAlbum();
        $this->insertPhoto($albumId, ['title' => 'Mine']);
        $this->insertPhoto($otherAlbumId, ['title' => 'Someone else']);

        $response = $this->getJson('/albums/'.$albumId.'/photos');
        $response->assertStatus(200);
        $response->assertJson(['data' => ['pagination' => ['total' => 1]]]);
        $response->assertJsonMissing(['title' => 'Someone else']);
    }

    public function testIndexReturnsNotFoundForMissingAlbum(): void
    {
        $this->getJson('/albums/99999/photos')
            ->assertStatus(404)
            ->assertJson(['success' => false]);
    }

    public function testIndexRequiresAuthentication(): void
    {
        $albumId = $this->insertAlbum();

        $this->withoutToken()->getJson('/albums/'.$albumId.'/photos')->assertStatus(401);
    }

    public function testIndexFiltersPhotosByTitle(): void
    {
        $albumId = $this->insertAlbum();
        $this->insertPhoto($albumId, ['title' => 'Sunset']);
        $this->insertPhoto($albumId, ['title' => 'Sunrise']);

        $response = $this->getJson('/albums/'.$albumId.'/photos?title=Sunset');
        $response->assertStatus(200);
        $response->assertJson([
            'data' => [
                'items' => [['title' => 'Sunset']],
                'pagination' => ['total' => 1],
            ],
        ]);
        $response->assertJsonMissing(['title' => 'Sunrise']);
    }

    public function testIndexSortsPhotosByTitleDescending(): void
    {
        $albumId = $this->insertAlbum();
        $this->insertPhoto($albumId, ['title' => 'Alpha']);
        $this->insertPhoto($albumId, ['title' => 'Omega']);

        $response = $this->getJson('/albums/'.$albumId.'/photos?sort=-title');
        $response->assertStatus(200);
        $this->assertSame('Omega', $response->json('data.items.0.title'));
    }

    /**
     * album_id is deliberately not client-sortable (it is the forced scope).
     */
    public function testIndexRejectsUnknownSortField(): void
    {
        $albumId = $this->insertAlbum();

        $this->getJson('/albums/'.$albumId.'/photos?sort=album_id')
            ->assertStatus(422)
            ->assertJson(['success' => false]);
    }

    public function testFlatPhotoListingIsNotAllowed(): void
    {
        // there is no way to list photos without an album: the photos
        // resource route only registers show/update/destroy, so no route
        // matches this path+method combination at all. Laravel 404s here
        // (no route claims the URI for any verb) rather than Yii2's 405
        // (its URL rule still recognizes the path, just not this method).
        $this->getJson('/photos')
            ->assertStatus(404);
    }

    // ==================== VIEW ====================

    public function testViewReturnsPhoto(): void
    {
        $albumId = $this->insertAlbum();
        $photoId = $this->insertPhoto($albumId, [
            'title' => 'Single',
            'file_name' => 'pic.webp',
            'source' => 'photo',
        ]);

        $this->getJson('/photos/'.$photoId)
            ->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'id' => $photoId,
                    'title' => 'Single',
                    'url' => PhotoUrlBuilder::build('pic.webp', 'photo', $albumId),
                ],
            ]);
    }

    public function testViewReturnsNotFoundForInvalidId(): void
    {
        $this->getJson('/photos/99999')
            ->assertStatus(404)
            ->assertJson(['success' => false]);
    }

    // ==================== CREATE ====================

    public function testCreateStoresResizedWebpAndReturnsPhoto(): void
    {
        $albumId = $this->insertAlbum();
        $file = $this->createImageFixture(800, 600);

        $response = $this->post('/albums/'.$albumId.'/photos', ['title' => 'Holiday', 'file' => $file]);

        $response->assertStatus(201);
        $response->assertJson([
            'success' => true,
            'data' => ['title' => 'Holiday'],
        ]);

        $row = $this->grabFromTable('photos', ['album_id' => $albumId]);
        $this->assertNotNull($row);
        $this->assertSame('photo', $row['source']);
        $this->assertStringEndsWith('.webp', $row['file_name']);

        // the file was written to the album's own directory
        $stored = $this->uploadRoot().'/'.$albumId.'/'.$row['file_name'];
        $this->assertFileExists($stored);

        // converted to webp and scaled to fit within 500x500 (aspect preserved)
        $info = getimagesize($stored);
        $this->assertSame('image/webp', $info['mime']);
        $this->assertSame(500, $info[0]);
        $this->assertSame(375, $info[1]);

        $response->assertJson([
            'data' => ['url' => PhotoUrlBuilder::build($row['file_name'], 'photo', (int) $albumId)],
        ]);
    }

    public function testCreateDoesNotUpscaleSmallImages(): void
    {
        $albumId = $this->insertAlbum();
        $file = $this->createImageFixture(200, 100);

        $this->post('/albums/'.$albumId.'/photos', ['title' => 'Small', 'file' => $file])
            ->assertStatus(201);

        $row = $this->grabFromTable('photos', ['album_id' => $albumId]);
        $info = getimagesize($this->uploadRoot().'/'.$albumId.'/'.$row['file_name']);
        $this->assertSame(200, $info[0]);
        $this->assertSame(100, $info[1]);
    }

    public function testCreateFailsWithoutFile(): void
    {
        $albumId = $this->insertAlbum();

        $this->postJson('/albums/'.$albumId.'/photos', ['title' => 'No file'])
            ->assertStatus(422)
            ->assertJson(['success' => false]);
    }

    public function testCreateFailsWithoutTitle(): void
    {
        $albumId = $this->insertAlbum();
        $file = $this->createImageFixture(300, 300);

        $this->post('/albums/'.$albumId.'/photos', ['file' => $file])
            ->assertStatus(422)
            ->assertJson(['success' => false]);
    }

    public function testCreateFailsWithDisallowedExtension(): void
    {
        $albumId = $this->insertAlbum();
        $path = storage_path('app/testing/not-an-image.txt');
        @mkdir(dirname($path), 0777, true);
        file_put_contents($path, 'this is not an image');
        $file = new UploadedFile($path, 'not-an-image.txt', 'text/plain', null, true);

        $this->post('/albums/'.$albumId.'/photos', ['title' => 'Bad', 'file' => $file])
            ->assertStatus(422)
            ->assertJson(['success' => false]);
    }

    public function testCreateReturnsNotFoundForMissingAlbum(): void
    {
        $file = $this->createImageFixture(300, 300);

        $this->post('/albums/99999/photos', ['title' => 'Orphan', 'file' => $file])
            ->assertStatus(404);
    }

    // ==================== UPDATE ====================

    public function testUpdateChangesOnlyTitle(): void
    {
        $albumId = $this->insertAlbum();
        $photoId = $this->insertPhoto($albumId, [
            'title' => 'Old title',
            'file_name' => 'keep.webp',
            'source' => 'photo',
        ]);

        // attempts to move the photo or change its file must be ignored
        $response = $this->putJson('/photos/'.$photoId, [
            'title' => 'New title',
            'album_id' => 424242,
            'file_name' => 'hacked.webp',
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true, 'data' => ['title' => 'New title']]);

        $row = $this->grabFromTable('photos', ['id' => $photoId]);
        $this->assertSame('New title', $row['title']);
        $this->assertSame($albumId, (int) $row['album_id']);
        $this->assertSame('keep.webp', $row['file_name']);
    }

    public function testUpdateFailsWithTooLongTitle(): void
    {
        $albumId = $this->insertAlbum();
        $photoId = $this->insertPhoto($albumId, ['title' => 'Old']);

        $this->putJson('/photos/'.$photoId, ['title' => str_repeat('a', 256)])
            ->assertStatus(422)
            ->assertJson(['success' => false]);
    }

    // ==================== DELETE ====================

    public function testDeleteRemovesRecordAndFile(): void
    {
        $albumId = $this->insertAlbum();
        $photoId = $this->insertPhoto($albumId, [
            'file_name' => 'gone.webp',
            'source' => 'photo',
        ]);

        $dir = $this->uploadRoot().'/'.$albumId;
        @mkdir($dir, 0777, true);
        file_put_contents($dir.'/gone.webp', 'binary');

        $this->deleteJson('/photos/'.$photoId)->assertStatus(204);

        $this->dontSeeInTable('photos', ['id' => $photoId]);
        $this->assertFileDoesNotExist($dir.'/gone.webp');
    }

    // ==================== ACCESS (RBAC) ====================

    public function testViewForeignPhotoForbiddenForBaseUser(): void
    {
        $photoId = $this->insertPhoto($this->insertAlbum());
        $this->actingAsUserWithRole(null);

        $this->getJson('/photos/'.$photoId)->assertStatus(403);
    }

    /**
     * A base user fully manages photos in their own albums.
     */
    public function testOwnerManagesOwnPhoto(): void
    {
        $userId = $this->actingAsUserWithRole(null);
        $albumId = $this->insertAlbum($userId);
        $photoId = $this->insertPhoto($albumId, ['title' => 'Mine']);

        $this->getJson('/albums/'.$albumId.'/photos')->assertStatus(200);
        $this->getJson('/photos/'.$photoId)->assertStatus(200);
        $this->putJson('/photos/'.$photoId, ['title' => 'Renamed'])->assertStatus(200);

        $this->deleteJson('/photos/'.$photoId)->assertStatus(204);
        $this->dontSeeInTable('photos', ['id' => $photoId]);
    }

    public function testNestedIndexForbiddenForStrangerBaseUser(): void
    {
        $albumId = $this->insertAlbum();
        $this->actingAsUserWithRole(null);

        $this->getJson('/albums/'.$albumId.'/photos')->assertStatus(403);
    }

    public function testUploadIntoForeignAlbumForbiddenForBaseUser(): void
    {
        $albumId = $this->insertAlbum();
        $this->actingAsUserWithRole(null);
        $file = $this->createImageFixture(300, 300);

        $this->post('/albums/'.$albumId.'/photos', ['title' => 'Sneaky', 'file' => $file])
            ->assertStatus(403);
    }

    public function testUploadIntoOwnAlbumAllowedForBaseUser(): void
    {
        $userId = $this->actingAsUserWithRole(null);
        $albumId = $this->insertAlbum($userId);
        $file = $this->createImageFixture(300, 300);

        $this->post('/albums/'.$albumId.'/photos', ['title' => 'Own upload', 'file' => $file])
            ->assertStatus(201);
    }

    public function testUpdateForeignPhotoForbiddenForBaseUser(): void
    {
        $photoId = $this->insertPhoto($this->insertAlbum(), ['title' => 'Untouchable']);
        $this->actingAsUserWithRole(null);

        $this->putJson('/photos/'.$photoId, ['title' => 'Hacked'])->assertStatus(403);
        $this->seeInTable('photos', ['id' => $photoId, 'title' => 'Untouchable']);
    }

    public function testModeratorDeletesForeignPhotoPermanently(): void
    {
        $photoId = $this->insertPhoto($this->insertAlbum());
        $this->actingAsUserWithRole('moderator');

        $this->deleteJson('/photos/'.$photoId)->assertStatus(204);
        $this->dontSeeInTable('photos', ['id' => $photoId]);
    }

    /**
     * A custom role composed of a single permission: it can delete anyone's
     * photo but cannot even see it — deletion must not require viewing.
     */
    public function testCustomRoleDeletesPhotosWithoutSeeingThem(): void
    {
        $photoId = $this->insertPhoto($this->insertAlbum());
        $this->insertRole('photo_reaper', ['photo.delete.any']);
        $this->actingAsUserWithRole('photo_reaper');

        $this->getJson('/photos/'.$photoId)->assertStatus(403);

        $this->deleteJson('/photos/'.$photoId)->assertStatus(204);
        $this->dontSeeInTable('photos', ['id' => $photoId]);
    }

    /**
     * Photos of a soft-deleted album do not exist for its owner...
     */
    public function testPhotosOfSoftDeletedAlbumHiddenFromOwner(): void
    {
        $userId = $this->actingAsUserWithRole(null);
        $albumId = $this->insertAlbum($userId, ['is_deleted' => 1]);
        $photoId = $this->insertPhoto($albumId);

        $this->getJson('/albums/'.$albumId.'/photos')->assertStatus(404);
        $this->getJson('/photos/'.$photoId)->assertStatus(404);
    }

    /**
     * ...but stay visible to the review audience.
     */
    public function testPhotosOfSoftDeletedAlbumVisibleToModerator(): void
    {
        $albumId = $this->insertAlbum(null, ['is_deleted' => 1]);
        $photoId = $this->insertPhoto($albumId, ['title' => 'Evidence']);
        $this->actingAsUserWithRole('moderator');

        $this->getJson('/albums/'.$albumId.'/photos')->assertStatus(200);

        $this->getJson('/photos/'.$photoId)
            ->assertStatus(200)
            ->assertJson(['data' => ['title' => 'Evidence']]);
    }

    // ==================== helpers ====================

    private function uploadRoot(): string
    {
        return storage_path('app/testing/uploads/albums');
    }

    private function insertAlbum(?int $ownerId = null, array $overrides = []): int
    {
        $ownerId ??= $this->insertUser(['email' => 'owner+'.uniqid('', true).'@example.com']);

        return $this->insertRecord('albums', array_merge([
            'user_id' => $ownerId,
            'title' => 'Album '.uniqid('', true),
        ], $overrides));
    }

    private function insertPhoto(int $albumId, array $overrides = []): int
    {
        return $this->insertRecord('photos', array_merge([
            'album_id' => $albumId,
            'title' => 'Photo '.uniqid('', true),
            'file_name' => uniqid('', true).'.webp',
            'source' => 'photo',
        ], $overrides));
    }

    private function createImageFixture(int $width, int $height): UploadedFile
    {
        $path = storage_path('app/testing/fixture-'.$width.'x'.$height.'.png');
        @mkdir(dirname($path), 0777, true);

        $image = new Imagick();
        $image->newImage($width, $height, new ImagickPixel('skyblue'));
        $image->setImageFormat('png');
        $image->writeImage($path);
        $image->clear();

        return new UploadedFile($path, basename($path), 'image/png', null, true);
    }

    private function removeDirectory(string $dir): void
    {
        $items = scandir($dir);
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir.'/'.$item;
            is_dir($path) ? $this->removeDirectory($path) : unlink($path);
        }
        rmdir($dir);
    }
}
