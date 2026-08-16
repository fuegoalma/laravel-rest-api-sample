<?php

namespace App\Services;

use App\Contracts\Repository\ApiRepositoryInterface;
use App\Contracts\Service\ApiServiceInterface;
use App\DTOs\SearchCriteria;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Data has already been validated (required/types/unique/exists) by the
 * controller's FormRequest before it reaches a service — unlike Yii's
 * ActiveRecord::rules(), Eloquent models carry no second validation pass, so
 * create()/update() persist directly instead of returning a model with
 * errors attached.
 */
abstract readonly class BaseCrudService implements ApiServiceInterface
{
    public function __construct(
        protected ApiRepositoryInterface $repository
    ) {
    }

    /**
     * @return class-string<Model>
     */
    abstract protected function modelClass(): string;

    public function getAll(?SearchCriteria $criteria = null): LengthAwarePaginator
    {
        return $this->repository->getAllDP($criteria);
    }

    /**
     * @throws NotFoundHttpException
     */
    public function findOrFail(int $id): Model
    {
        $model = $this->repository->findById($id);
        if (!$model) {
            throw new NotFoundHttpException(Str::afterLast($this->modelClass(), '\\').' not found');
        }

        return $model;
    }

    public function create(array $data): Model
    {
        $modelClass = $this->modelClass();
        $model = new $modelClass($data);
        $this->repository->save($model);

        return $model;
    }

    /**
     * @throws NotFoundHttpException
     */
    public function update(int $id, array $data): Model
    {
        $model = $this->findOrFail($id);
        $model->fill($data);
        $this->repository->save($model);

        return $model;
    }

    /*
     * delete() is deliberately NOT implemented here, even though
     * ApiServiceInterface declares it: every resource's delete carries
     * resource-specific cleanup — stored files for photos, the pseudo-delete
     * rules for albums, owned-data teardown for users, the last-role-manager
     * invariant for roles. A naive "find it, then delete it" default would be
     * silently wrong for a future subclass that forgot to override it, so
     * leaving the method implicitly abstract makes the compiler ask for it.
     */
}
