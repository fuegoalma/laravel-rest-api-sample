<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use League\Flysystem\FilesystemOperator;

/**
 * Removes an album's upload directory (all of its stored photos) from storage.
 * Deferred to the queue because a large album can hold many files and this is
 * pure I/O with no bearing on the response. Carries only the directory name so
 * it serializes cleanly; the storage backend is resolved at run time.
 */
class DeleteAlbumDirectoryJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use SerializesModels;

    public function __construct(
        public readonly string $subDir,
    ) {
    }

    public function handle(FilesystemOperator $storage): void
    {
        $storage->deleteDirectory($this->subDir);
    }
}
