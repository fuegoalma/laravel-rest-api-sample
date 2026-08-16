<?php

namespace App\Contracts\Repository;

use App\Models\User;

/**
 * User persistence: the generic CRUD contract plus the email lookup the auth
 * flow needs and the bulk operations behind the demo seeder.
 */
interface UserRepositoryInterface extends ApiRepositoryInterface
{
    /**
     * @param array<int, array<string, mixed>> $rows
     */
    public function batchInsert(array $rows): void;

    public function findByEmail(string $email): ?User;

    /**
     * @param string[] $names
     *
     * @return User[]
     */
    public function findByFirstNames(array $names): array;

    /**
     * Deletes every user (and, via the FK cascade, their albums and photos).
     */
    public function clearAll(): void;
}
