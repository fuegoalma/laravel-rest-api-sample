<?php

namespace App\Repositories;

use App\Models\User;

/**
 * @extends BaseRepository<User>
 */
class UserRepository extends BaseRepository
{
    protected function modelClass(): string
    {
        return User::class;
    }

    protected function viewRelations(): array
    {
        return ['albums'];
    }

    public function batchInsert(array $rows): void
    {
        $this->batchInsertRows($rows);
    }

    public function findByEmail(string $email): ?User
    {
        return $this->findOneByColumn('email', $email);
    }

    public function findByFirstNames(array $names): array
    {
        return $this->findByColumnIn('first_name', $names);
    }

    public function clearAll(): void
    {
        User::query()->delete();
    }
}
