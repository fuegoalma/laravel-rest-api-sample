<?php

namespace Tests\Unit;

use App\Jobs\DeleteAlbumDirectoryJob;
use League\Flysystem\FilesystemOperator;
use PHPUnit\Framework\TestCase;

/**
 * The custom QueueInterface/DbQueue/SyncQueue abstraction from the original
 * app is gone — Laravel's native queue (database driver, `sync` in tests)
 * replaces it, so this only needs to verify the job's own handle() logic.
 */
class DeleteAlbumDirectoryJobTest extends TestCase
{
    public function testHandleDeletesTheAlbumDirectory(): void
    {
        $storage = $this->createMock(FilesystemOperator::class);
        $storage->expects($this->once())->method('deleteDirectory')->with('42');

        (new DeleteAlbumDirectoryJob('42'))->handle($storage);
    }
}
