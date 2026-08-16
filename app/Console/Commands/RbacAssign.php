<?php

namespace App\Console\Commands;

use App\Contracts\Repository\RoleRepositoryInterface;
use App\Contracts\Repository\UserRepositoryInterface;
use Illuminate\Console\Command;

/**
 * RBAC bootstrap helper. The API can only be driven by someone who already
 * holds `role.manage`, so the very first super admin has to be appointed from
 * the console: `php artisan rbac:assign super_admin <email>` (`make rbac-assign`).
 */
class RbacAssign extends Command
{
    protected $signature = 'rbac:assign {role} {email}';

    protected $description = "Assign a role to a user by email (idempotent)";

    public function handle(UserRepositoryInterface $users, RoleRepositoryInterface $roles): int
    {
        $role = $this->argument('role');
        $email = $this->argument('email');

        $user = $users->findByEmail($email);
        if ($user === null) {
            $this->error("User with email '{$email}' not found.");

            return self::FAILURE;
        }

        $roleModel = $roles->findByName($role);
        if ($roleModel === null) {
            $this->error("Role '{$role}' not found.");

            return self::FAILURE;
        }

        $roles->addUserRole($user->id, $roleModel->id);
        $this->info("Assigned role '{$role}' to {$email}.");

        return self::SUCCESS;
    }
}
