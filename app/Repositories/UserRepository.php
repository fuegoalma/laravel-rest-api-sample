<?php

namespace App\Repositories;

use App\Models\User;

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
        return User::query()->where('email', $email)->first();
    }

    public function findByFirstNames(array $names): array
    {
        return User::query()->whereIn('first_name', $names)->get()->all();
    }

    public function clearAll(): void
    {
        User::query()->delete();
    }
}
