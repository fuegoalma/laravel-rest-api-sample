<?php

namespace App\Repositories;

use App\Contracts\Repository\ApiRepositoryInterface;
use App\DTOs\SearchCriteria;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * @template TModel of Model
 */
abstract class BaseRepository implements ApiRepositoryInterface
{
    protected const int PAGE_SIZE = 20;

    /**
     * Chunk size for {@see deleteInBatches()}. Kept deliberately small so each
     * delete statement is short and releases its locks quickly.
     */
    protected const int DELETE_BATCH_SIZE = 500;

    /**
     * @return class-string<TModel>
     */
    abstract protected function modelClass(): string;

    /**
     * Relations to eager-load in findById()
     */
    protected function viewRelations(): array
    {
        return [];
    }

    public function getAllDP(?SearchCriteria $criteria = null): LengthAwarePaginator
    {
        $criteria ??= new SearchCriteria();
        $modelClass = $this->modelClass();
        /** @var Builder $query */
        $query = $modelClass::query();

        $this->applyCondition($query, $criteria->scope);

        // mirrors Yii's andFilterWhere: empty operands (null/''/[]) are skipped
        // so an absent filter never turns into a `column = NULL` condition
        foreach ($criteria->filters as $column => $value) {
            if ($value === null || $value === '' || $value === []) {
                continue;
            }
            $this->applyCondition($query, [$column => $value]);
        }

        foreach ($criteria->likeFilters as $column => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            // Escape LIKE wildcards in the user input so `%`/`_`/`\` match
            // literally, mirroring Yii2's andFilterWhere(['like', ...]) which
            // escapes them before wrapping the term in `%...%`.
            $escaped = addcslashes((string) $value, '%_\\');
            $query->where($column, 'like', '%'.$escaped.'%');
        }

        foreach ($criteria->orderBy as $column => $direction) {
            $query->orderBy($column, $direction);
        }

        // viewRelations() is deliberately NOT eager-loaded here: an index
        // listing never expands relations (only findById() — a single
        // resource view — does), matching the original's behavior where a
        // soft-deleted-album's photos or a user's albums only ever appear on
        // GET /resource/{id}, never on GET /resource.

        // Don't clamp an out-of-range page back to the last page — return an
        // empty result set instead (proper REST behavior). Laravel's
        // paginate() already does this natively (no validatePage equivalent
        // needed).
        return $query->paginate($criteria->pageSize ?? static::PAGE_SIZE);
    }

    public function findById(int $id): ?Model
    {
        $modelClass = $this->modelClass();

        return $modelClass::query()
            ->with($this->viewRelations())
            ->find($id);
    }

    public function save(Model $model): bool
    {
        return $model->save();
    }

    public function delete(Model $model): bool
    {
        return (bool) $model->delete();
    }

    /**
     * Deletes every row matching $condition in fixed-size chunks. Each chunk
     * selects up to $batchSize primary keys and removes them in one short,
     * self-committing DELETE per batch, so locks are taken and released per
     * chunk instead of being held for a single table-wide delete. That is
     * what keeps a large table responsive during bulk removal. The trade-off
     * is that the whole operation is not atomic; callers must be able to
     * tolerate a partial delete (i.e. safely retry).
     *
     * @return int total number of rows deleted
     */
    protected function deleteInBatches(array $condition, int $batchSize = self::DELETE_BATCH_SIZE): int
    {
        $modelClass = $this->modelClass();
        $total = 0;

        while (true) {
            $query = $modelClass::query();
            $this->applyCondition($query, $condition);
            $ids = $query
                ->limit($batchSize)
                ->pluck('id');

            if ($ids->isEmpty()) {
                break;
            }

            $total += $modelClass::query()->whereIn('id', $ids)->delete();
        }

        return $total;
    }

    /**
     * Applies a hash condition the way Yii's query builder does: an array
     * value becomes a whereIn(), everything else an equality where().
     */
    private function applyCondition(Builder $query, array $condition): void
    {
        foreach ($condition as $column => $value) {
            if (is_array($value)) {
                $query->whereIn($column, $value);
            } else {
                $query->where($column, $value);
            }
        }
    }

    /**
     * Inserts many rows in one statement, bypassing Eloquent's per-model save
     * (the seeder's bulk path). Public on the base rather than re-declared as
     * a one-line wrapper on every repository that needs it.
     *
     * @param array<int, array<string, mixed>> $rows
     */
    public function batchInsert(array $rows): void
    {
        if ($rows === []) {
            return;
        }

        DB::table((new ($this->modelClass()))->getTable())->insert($rows);
    }

    /**
     * @return array<int, TModel>
     */
    protected function findByColumnIn(string $column, array $values): array
    {
        $modelClass = $this->modelClass();

        return $modelClass::query()->whereIn($column, $values)->get()->all();
    }

    /**
     * @return TModel|null
     */
    protected function findOneByColumn(string $column, mixed $value): ?Model
    {
        $modelClass = $this->modelClass();

        return $modelClass::query()->where($column, $value)->first();
    }

    /**
     * Guards the empty case, then deletes every row whose $column matches one
     * of $values via {@see deleteInBatches()}.
     */
    protected function deleteInBatchesBy(string $column, array $values): int
    {
        if ($values === []) {
            return 0;
        }

        return $this->deleteInBatches([$column => $values]);
    }
}
