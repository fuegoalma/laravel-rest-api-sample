<?php

namespace App\Contracts\Repository;

use App\Models\Album;

/**
 * Album persistence: the generic CRUD contract plus the bulk operations the
 * album teardown and the demo seeder need. Declared here rather than letting
 * consumers type-hint the concrete repository, so a service depends on what it
 * uses and nothing more.
 */
interface AlbumRepositoryInterface extends ApiRepositoryInterface
{
    /**
     * @param array<int, array<string, mixed>> $rows
     */
    public function batchInsert(array $rows): void;

    /**
     * @param string[] $titles
     *
     * @return Album[]
     */
    public function findByTitles(array $titles): array;

    /**
     * Ids of every album owned by the user — soft-deleted ones included (a full
     * account wipe must take those too).
     *
     * @return int[]
     */
    public function findIdsByUser(int $userId): array;

    /**
     * Batch-deletes the given album rows.
     *
     * @param int[] $ids
     *
     * @return int rows deleted
     */
    public function deleteByIds(array $ids): int;
}
