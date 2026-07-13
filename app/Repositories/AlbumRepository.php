<?php

namespace App\Repositories;

use App\Models\Album;

class AlbumRepository extends BaseRepository
{
    protected function modelClass(): string
    {
        return Album::class;
    }

    protected function viewRelations(): array
    {
        return ['photos', 'user'];
    }

    public function batchInsert(array $rows): void
    {
        $this->batchInsertRows($rows);
    }

    public function findByTitles(array $titles): array
    {
        return Album::query()->whereIn('title', $titles)->get()->all();
    }

    /**
     * Ids of every album owned by the user — soft-deleted ones included (the
     * `albums` relation hides those, but a full account wipe must take them
     * too). Used to scope photo/file cleanup before the albums are deleted.
     *
     * @return int[]
     */
    public function findIdsByUser(int $userId): array
    {
        return Album::query()->where('user_id', $userId)->pluck('id')->map(intval(...))->all();
    }

    /**
     * Batch-deletes the given album rows.
     */
    public function deleteByIds(array $ids): int
    {
        if ($ids === []) {
            return 0;
        }

        return $this->deleteInBatches(['id' => $ids]);
    }
}
