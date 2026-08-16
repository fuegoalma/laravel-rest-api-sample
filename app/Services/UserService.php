<?php

namespace App\Services;

use App\Contracts\Repository\UserRepositoryInterface;
use App\Contracts\Service\AlbumServiceInterface;
use App\Contracts\Service\TransactionRunnerInterface;
use App\Contracts\Service\UserServiceInterface;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

readonly class UserService extends BaseCrudService implements UserServiceInterface
{
    public function __construct(
        UserRepositoryInterface $repository,
        private AlbumServiceInterface $albumService,
        private TransactionRunnerInterface $tx,
    ) {
        parent::__construct($repository);
    }

    protected function modelClass(): string
    {
        return User::class;
    }

    /**
     * Deletes a user together with everything they own. Tearing down the user's
     * albums (their photos and on-disk files) is the album service's concern —
     * we only orchestrate the order: albums first, then the account. The FK
     * cascade (album→user, photo→album) is kept as a safety net, never the
     * workhorse.
     */
    public function delete(int $id): void
    {
        $user = $this->findOrFail($id);

        // albums (their photos + files) and the account go together or not at all
        $this->tx->run(function () use ($id, $user): void {
            $this->albumService->deleteByUser($id);
            $this->repository->delete($user);
        });
    }

    public function create(array $data): Model
    {
        return parent::create($this->hashPassword($data));
    }

    public function update(int $id, array $data): Model
    {
        return parent::update($id, $this->hashPassword($data));
    }

    /**
     * Replaces the plain-text password from the request with its hash.
     * A client-supplied password_hash is never accepted — the hash is
     * only ever produced server-side from the plain password.
     */
    private function hashPassword(array $data): array
    {
        unset($data['password_hash']);

        $password = (string) ($data['password'] ?? '');
        unset($data['password']);

        if ($password !== '') {
            $data['password_hash'] = User::getEncryptedPassword($password);
        }

        return $data;
    }
}
