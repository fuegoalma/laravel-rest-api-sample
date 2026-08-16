<?php

namespace Tests\Unit;

use App\Jobs\DeleteAlbumDirectoryJob;
use App\Models\Album;
use App\Contracts\Repository\AlbumRepositoryInterface;
use App\Contracts\Repository\PhotoRepositoryInterface;
use App\Services\AlbumService;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Queue;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\AppTestCase;

/**
 * On AppTestCase, not UnitTestCase: the delete path dispatches
 * DeleteAlbumDirectoryJob, so the test needs Queue::fake() and a container to
 * dispatch through.
 *
 * Collaborators default to stubs and the service is built per test by
 * service(), so a test that verifies an interaction passes its own mock in.
 * Doubling everything as a mock up front would claim every test verifies
 * every collaborator, which is what PHPUnit's "no expectations configured"
 * notice is complaining about.
 */
class AlbumServiceTest extends AppTestCase
{
    private AlbumRepositoryInterface $albums;

    private PhotoRepositoryInterface $photos;

    protected function setUp(): void
    {
        parent::setUp();

        $this->albums = $this->createStub(AlbumRepositoryInterface::class);
        $this->photos = $this->createStub(PhotoRepositoryInterface::class);

        Queue::fake();
    }

    private function service(?AlbumRepositoryInterface $albums = null, ?PhotoRepositoryInterface $photos = null): AlbumService
    {
        return new AlbumService($albums ?? $this->albums, $photos ?? $this->photos);
    }

    private function album(int $id, bool $isDeleted = false, ?string $reason = null): Album
    {
        $album = new Album();
        $album->id = $id;
        $album->is_deleted = $isDeleted;
        $album->delete_reason = $reason;

        return $album;
    }

    // ==================== findOrFail ====================

    public function testFindOrFailReturnsAlbumWhenExists(): void
    {
        $album = $this->album(1);
        $album->title = 'My Album';
        $this->albums->method('findById')->willReturn($album);

        $this->assertEquals('My Album', $this->service()->findOrFail(1)->title);
    }

    public function testFindOrFailThrowsNotFoundHttpExceptionWhenAlbumDoesNotExist(): void
    {
        $this->albums->method('findById')->willReturn(null);

        $this->expectException(NotFoundHttpException::class);
        $this->service()->findOrFail(99999);
    }

    // ==================== create ====================

    public function testCreateReturnsSavedAlbum(): void
    {
        $result = $this->service()->create([
            'user_id' => 1,
            'title' => 'New Album',
        ]);

        $this->assertEquals('New Album', $result->title);
    }

    // ==================== delete ====================

    public function testDeleteRemovesPhotosAlbumAndUploads(): void
    {
        $albums = $this->createMock(AlbumRepositoryInterface::class);
        $albums->method('findById')->with(1)->willReturn($this->album(1));
        $albums->expects($this->once())->method('deleteByIds')->with([1]);

        // photos are batch-deleted before the album, not left to the FK cascade
        $photos = $this->createMock(PhotoRepositoryInterface::class);
        $photos->expects($this->once())->method('deleteByAlbumIds')->with([1]);

        $this->service($albums, $photos)->delete(1);

        // the file cleanup is deferred to the queue, one job per album
        Queue::assertPushed(DeleteAlbumDirectoryJob::class, fn ($job) => $job->subDir === '1');
    }

    public function testDeleteByUserWipesEveryOwnedAlbumPhotosAndFiles(): void
    {
        // soft-deleted albums are included — findIdsByUser returns them all
        $albums = $this->createMock(AlbumRepositoryInterface::class);
        $albums->method('findIdsByUser')->with(7)->willReturn([10, 20]);
        $albums->expects($this->once())->method('deleteByIds')->with([10, 20]);

        $photos = $this->createMock(PhotoRepositoryInterface::class);
        $photos->expects($this->once())->method('deleteByAlbumIds')->with([10, 20]);

        $this->service($albums, $photos)->deleteByUser(7);

        Queue::assertPushed(DeleteAlbumDirectoryJob::class, 2);
    }

    /**
     * A user with no albums must not trigger any teardown work.
     */
    public function testDeleteByUserWithNoAlbumsIsNoOp(): void
    {
        $albums = $this->createMock(AlbumRepositoryInterface::class);
        $albums->method('findIdsByUser')->with(7)->willReturn([]);
        $albums->expects($this->never())->method('deleteByIds');

        $photos = $this->createMock(PhotoRepositoryInterface::class);
        $photos->expects($this->never())->method('deleteByAlbumIds');

        $this->service($albums, $photos)->deleteByUser(7);

        Queue::assertNothingPushed();
    }

    public function testDeleteThrowsNotFoundHttpExceptionWhenAlbumDoesNotExist(): void
    {
        $albums = $this->createMock(AlbumRepositoryInterface::class);
        $albums->method('findById')->with(99999)->willReturn(null);
        $albums->expects($this->never())->method('deleteByIds');

        $this->expectException(NotFoundHttpException::class);
        $this->service($albums)->delete(99999);
    }

    // ==================== softDelete / restore ====================

    public function testSoftDeleteFlagsAlbumWithReason(): void
    {
        $album = $this->album(1);

        $albums = $this->createMock(AlbumRepositoryInterface::class);
        $albums->method('findById')->with(1)->willReturn($album);
        $albums->expects($this->once())->method('save')->with($album)->willReturn(true);

        $this->service($albums)->softDelete(1, 'spam');

        $this->assertTrue($album->is_deleted);
        $this->assertSame('spam', $album->delete_reason);
    }

    public function testSoftDeleteIsIdempotent(): void
    {
        $album = $this->album(1, true, 'original');

        $albums = $this->createMock(AlbumRepositoryInterface::class);
        $albums->method('findById')->with(1)->willReturn($album);
        $albums->expects($this->never())->method('save');

        $this->service($albums)->softDelete(1, 'second attempt');

        $this->assertSame('original', $album->delete_reason);
    }

    public function testRestoreClearsFlagAndReason(): void
    {
        $album = $this->album(1, true, 'mistake');

        $albums = $this->createMock(AlbumRepositoryInterface::class);
        $albums->method('findById')->with(1)->willReturn($album);
        $albums->expects($this->once())->method('save')->with($album)->willReturn(true);

        $result = $this->service($albums)->restore(1);

        $this->assertFalse($album->is_deleted);
        $this->assertNull($album->delete_reason);
        $this->assertSame($album, $result);
    }

    // ==================== getByUser ====================

    public function testGetByUserScopesToOwnerAndAliveAlbums(): void
    {
        $albums = $this->createMock(AlbumRepositoryInterface::class);
        $albums->expects($this->once())
            ->method('getAllDP')
            ->with($this->callback(
                fn ($criteria) => $criteria->scope === ['user_id' => 7, 'is_deleted' => 0]
            ))
            ->willReturn(new LengthAwarePaginator([], 0, 20));

        $this->service($albums)->getByUser(7);
    }
}
