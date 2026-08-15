<?php

namespace Tests\Unit;

use App\Jobs\DeleteAlbumDirectoryJob;
use App\Models\Album;
use App\Repositories\AlbumRepository;
use App\Repositories\PhotoRepository;
use App\Services\AlbumService;
use Tests\AppTestCase;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Queue;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * On AppTestCase, not UnitTestCase: the delete path dispatches DeleteAlbumDirectoryJob, so the test needs Queue::fake() and a container to dispatch through.
 */
class AlbumServiceTest extends AppTestCase
{
    private AlbumService $service;
    private AlbumRepository $repositoryMock;
    private PhotoRepository $photoRepositoryMock;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repositoryMock = $this->createMock(AlbumRepository::class);
        $this->photoRepositoryMock = $this->createMock(PhotoRepository::class);
        $this->service = new AlbumService($this->repositoryMock, $this->photoRepositoryMock);

        Queue::fake();
    }

    // ==================== findOrFail ====================

    public function testFindOrFailReturnsAlbumWhenExists(): void
    {
        $album = new Album();
        $album->id = 1;
        $album->title = 'My Album';

        $this->repositoryMock
            ->expects($this->once())
            ->method('findById')
            ->with(1)
            ->willReturn($album);

        $result = $this->service->findOrFail(1);

        $this->assertEquals('My Album', $result->title);
    }

    public function testFindOrFailThrowsNotFoundHttpExceptionWhenAlbumDoesNotExist(): void
    {
        $this->repositoryMock
            ->expects($this->once())
            ->method('findById')
            ->with(99999)
            ->willReturn(null);

        $this->expectException(NotFoundHttpException::class);
        $this->service->findOrFail(99999);
    }

    // ==================== create ====================

    public function testCreateReturnsSavedAlbum(): void
    {
        $result = $this->service->create([
            'user_id' => 1,
            'title' => 'New Album',
        ]);

        $this->assertEquals('New Album', $result->title);
    }

    // ==================== delete ====================

    public function testDeleteRemovesPhotosAlbumAndUploads(): void
    {
        $album = new Album();
        $album->id = 1;

        $this->repositoryMock
            ->expects($this->once())
            ->method('findById')
            ->with(1)
            ->willReturn($album);

        // photos are batch-deleted before the album, not left to the FK cascade
        $this->photoRepositoryMock
            ->expects($this->once())
            ->method('deleteByAlbumIds')
            ->with([1]);

        $this->repositoryMock
            ->expects($this->once())
            ->method('deleteByIds')
            ->with([1]);

        $this->service->delete(1);

        // the file cleanup is deferred to the queue, one job per album
        Queue::assertPushed(DeleteAlbumDirectoryJob::class, fn ($job) => $job->subDir === '1');
    }

    public function testDeleteByUserWipesEveryOwnedAlbumPhotosAndFiles(): void
    {
        // soft-deleted albums are included — findIdsByUser returns them all
        $this->repositoryMock
            ->expects($this->once())
            ->method('findIdsByUser')
            ->with(7)
            ->willReturn([10, 20]);

        $this->photoRepositoryMock
            ->expects($this->once())
            ->method('deleteByAlbumIds')
            ->with([10, 20]);

        $this->repositoryMock
            ->expects($this->once())
            ->method('deleteByIds')
            ->with([10, 20]);

        $this->service->deleteByUser(7);

        Queue::assertPushed(DeleteAlbumDirectoryJob::class, 2);
    }

    /**
     * A user with no albums must not trigger any teardown work.
     */
    public function testDeleteByUserWithNoAlbumsIsNoOp(): void
    {
        $this->repositoryMock
            ->expects($this->once())
            ->method('findIdsByUser')
            ->with(7)
            ->willReturn([]);

        $this->photoRepositoryMock->expects($this->never())->method('deleteByAlbumIds');
        $this->repositoryMock->expects($this->never())->method('deleteByIds');

        $this->service->deleteByUser(7);

        Queue::assertNothingPushed();
    }

    public function testDeleteThrowsNotFoundHttpExceptionWhenAlbumDoesNotExist(): void
    {
        $this->repositoryMock
            ->expects($this->once())
            ->method('findById')
            ->with(99999)
            ->willReturn(null);

        $this->repositoryMock
            ->expects($this->never())
            ->method('deleteByIds');

        $this->expectException(NotFoundHttpException::class);
        $this->service->delete(99999);
    }

    // ==================== softDelete / restore ====================

    public function testSoftDeleteFlagsAlbumWithReason(): void
    {
        $album = new Album();
        $album->id = 1;
        $album->is_deleted = false;

        $this->repositoryMock->method('findById')->with(1)->willReturn($album);
        $this->repositoryMock
            ->expects($this->once())
            ->method('save')
            ->with($album)
            ->willReturn(true);

        $this->service->softDelete(1, 'spam');

        $this->assertTrue($album->is_deleted);
        $this->assertSame('spam', $album->delete_reason);
    }

    public function testSoftDeleteIsIdempotent(): void
    {
        $album = new Album();
        $album->id = 1;
        $album->is_deleted = true;
        $album->delete_reason = 'original';

        $this->repositoryMock->method('findById')->with(1)->willReturn($album);
        $this->repositoryMock
            ->expects($this->never())
            ->method('save');

        $this->service->softDelete(1, 'second attempt');

        $this->assertSame('original', $album->delete_reason);
    }

    public function testRestoreClearsFlagAndReason(): void
    {
        $album = new Album();
        $album->id = 1;
        $album->is_deleted = true;
        $album->delete_reason = 'mistake';

        $this->repositoryMock->method('findById')->with(1)->willReturn($album);
        $this->repositoryMock
            ->expects($this->once())
            ->method('save')
            ->with($album)
            ->willReturn(true);

        $result = $this->service->restore(1);

        $this->assertFalse($album->is_deleted);
        $this->assertNull($album->delete_reason);
        $this->assertSame($album, $result);
    }

    // ==================== getByUser ====================

    public function testGetByUserScopesToOwnerAndAliveAlbums(): void
    {
        $this->repositoryMock
            ->expects($this->once())
            ->method('getAllDP')
            ->with($this->callback(
                fn ($criteria) => $criteria->scope === ['user_id' => 7, 'is_deleted' => 0]
            ))
            ->willReturn(new LengthAwarePaginator([], 0, 20));

        $this->service->getByUser(7);
    }
}
