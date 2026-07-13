<?php

namespace App\Repositories;

use App\Models\Photo;

/**
 * @extends BaseRepository<Photo>
 */
class PhotoRepository extends BaseRepository
{
    protected function modelClass(): string
    {
        return Photo::class;
    }

    protected function viewRelations(): array
    {
        return ['album'];
    }

    public function batchInsert(array $rows): void
    {
        $this->batchInsertRows($rows);
    }

    /**
     * Batch-deletes every photo belonging to the given albums. Done before the
     * albums are removed so the FK cascade never has to delete a large photo
     * set in one statement.
     */
    public function deleteByAlbumIds(array $albumIds): int
    {
        return $this->deleteInBatchesBy('album_id', $albumIds);
    }
}
