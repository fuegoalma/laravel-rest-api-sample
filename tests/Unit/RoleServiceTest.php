<?php

namespace Tests\Unit;

use App\Contracts\Service\AccessControlInterface;
use App\Contracts\Service\TransactionRunnerInterface;
use App\Models\Permission;
use App\Models\Role;
use App\Repositories\RoleRepository;
use App\Services\RoleService;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class RoleServiceTest extends TestCase
{
    private RoleService $service;
    private RoleRepository $rolesMock;
    private AccessControlInterface $accessMock;

    protected function setUp(): void
    {
        parent::setUp();
        $this->rolesMock = $this->createMock(RoleRepository::class);
        $this->accessMock = $this->createMock(AccessControlInterface::class);
        $this->service = new RoleService($this->rolesMock, $this->accessMock, $this->immediateTx());
    }

    /**
     * A transaction runner that just executes the operation, so the service's
     * logic can be unit-tested without a database. Production wraps it in a real
     * DB transaction ({@see \App\Services\DbTransactionRunner}).
     */
    private function immediateTx(): TransactionRunnerInterface
    {
        return new class () implements TransactionRunnerInterface {
            public function run(callable $operation): mixed
            {
                return $operation();
            }
        };
    }

    // ==================== create ====================

    public function testCreateSyncsPermissions(): void
    {
        $this->rolesMock
            ->method('save')
            ->willReturnCallback(static function (Role $role): bool {
                $role->id = 42; // what the DB insert would have assigned
                return true;
            });

        $this->rolesMock
            ->expects($this->once())
            ->method('syncPermissions')
            ->with(42, ['photo.delete.any']);

        $result = $this->service->create([
            'name' => 'unit_photo_reaper',
            'permissions' => ['photo.delete.any'],
        ]);

        $this->assertInstanceOf(Role::class, $result);
    }

    public function testCreateWithoutPermissionsDoesNotSync(): void
    {
        $this->rolesMock
            ->method('save')
            ->willReturnCallback(static function (Role $role): bool {
                $role->id = 42;
                return true;
            });

        $this->rolesMock
            ->expects($this->never())
            ->method('syncPermissions');

        $this->service->create(['name' => 'unit_bare_role']);
    }

    // ==================== update ====================

    public function testUpdateRejectsRenamingSystemRole(): void
    {
        $role = new Role();
        $role->id = 2;
        $role->name = 'admin';
        $role->is_system = true;

        $this->rolesMock->method('findById')->with(2)->willReturn($role);
        $this->rolesMock->expects($this->never())->method('save');

        $this->expectException(ValidationException::class);
        $this->service->update(2, ['name' => 'boss']);
    }

    /**
     * Re-composing a role so it stops granting role.manage is blocked when
     * no other role would keep a manager in the system.
     */
    public function testUpdateDroppingManageFromLastSourceThrowsConflict(): void
    {
        $role = new Role();
        $role->id = 5;
        $role->name = 'temp_root';
        $role->is_system = false;

        $this->rolesMock->method('findById')->with(5)->willReturn($role);
        $this->rolesMock
            ->method('countPermissionHolders')
            ->with(Permission::ROLE_MANAGE, 5, null)
            ->willReturn(0);

        $this->expectException(ConflictHttpException::class);
        $this->service->update(5, ['permissions' => ['role.index']]);
    }

    // ==================== delete ====================

    public function testDeleteSystemRoleThrowsConflict(): void
    {
        $role = new Role();
        $role->id = 2;
        $role->name = 'admin';
        $role->is_system = true;

        $this->rolesMock->method('findById')->with(2)->willReturn($role);
        $this->rolesMock->expects($this->never())->method('delete');

        $this->expectException(ConflictHttpException::class);
        $this->service->delete(2);
    }

    public function testDeleteLastManageSourceThrowsConflict(): void
    {
        $role = new Role();
        $role->id = 5;
        $role->name = 'temp_root';
        $role->is_system = false;

        $this->rolesMock->method('findById')->with(5)->willReturn($role);
        $this->rolesMock->method('countPermissionHolders')->willReturn(0);
        $this->rolesMock->expects($this->never())->method('delete');

        $this->expectException(ConflictHttpException::class);
        $this->service->delete(5);
    }

    public function testDeleteCustomRoleDeletes(): void
    {
        $role = new Role();
        $role->id = 5;
        $role->name = 'custom';
        $role->is_system = false;

        $this->rolesMock->method('findById')->with(5)->willReturn($role);
        $this->rolesMock->method('countPermissionHolders')->willReturn(1);
        $this->rolesMock
            ->expects($this->once())
            ->method('delete')
            ->with($role)
            ->willReturn(true);

        $this->service->delete(5);
    }

    /**
     * The last-manager invariant is evaluated behind a row lock, so concurrent
     * mutations can't each pass the check and together remove the last manager.
     */
    public function testDeleteLocksManageHoldersBeforeCheckingInvariant(): void
    {
        $role = new Role();
        $role->id = 5;
        $role->name = 'custom';
        $role->is_system = false;

        $this->rolesMock->method('findById')->with(5)->willReturn($role);
        $this->rolesMock->method('countPermissionHolders')->willReturn(1);
        $this->rolesMock->expects($this->once())->method('lockManageHolders');
        $this->rolesMock->method('delete')->willReturn(true);

        $this->service->delete(5);
    }

    // ==================== assignRoles ====================

    public function testAssignRolesForbiddenForNonManagerOnPrivilegedChange(): void
    {
        $granted = new Role();
        $granted->id = 5;

        $this->accessMock->method('can')->with(Permission::ROLE_MANAGE)->willReturn(false);
        $this->rolesMock->method('findByNames')->with(['admin'])->willReturn([$granted]);
        $this->rolesMock->method('findByUser')->with(3)->willReturn([]);
        $this->rolesMock->method('anyGrants')->willReturn(true);
        $this->rolesMock->expects($this->never())->method('setUserRoles');

        $this->expectException(AccessDeniedHttpException::class);
        $this->service->assignRoles(3, ['admin']);
    }

    public function testAssignRolesAllowsUnprivilegedChangeForAssigner(): void
    {
        $granted = new Role();
        $granted->id = 5;

        $this->accessMock->method('can')->willReturn(false);
        $this->rolesMock->method('findByNames')->willReturn([$granted]);
        $this->rolesMock->method('findByUser')->willReturn([]);
        $this->rolesMock->method('anyGrants')->willReturn(false);
        $this->rolesMock
            ->expects($this->once())
            ->method('setUserRoles')
            ->with(3, [5]);

        $result = $this->service->assignRoles(3, ['moderator']);

        $this->assertSame([$granted], $result);
    }

    public function testAssignRolesConflictWhenLastManagerLosesRole(): void
    {
        $superRole = new Role();
        $superRole->id = 9;

        $this->accessMock->method('can')->willReturn(true);
        $this->rolesMock->method('findByNames')->with([])->willReturn([]);
        $this->rolesMock->method('findByUser')->with(3)->willReturn([$superRole]);
        // the current set grants role.manage, the (empty) new one does not
        $this->rolesMock
            ->method('anyGrants')
            ->willReturnCallback(static fn (array $roleIds) => $roleIds === [9]);
        $this->rolesMock->method('countPermissionHolders')->willReturn(0);
        $this->rolesMock->expects($this->never())->method('setUserRoles');

        $this->expectException(ConflictHttpException::class);
        $this->service->assignRoles(3, []);
    }

    // ==================== user guards ====================

    public function testAssertUserManageableThrowsForNonManagerOnManagedTarget(): void
    {
        $this->accessMock->method('can')->with(Permission::ROLE_MANAGE)->willReturn(false);
        $this->rolesMock->method('userHasPermission')->with(3, Permission::ROLE_MANAGE)->willReturn(true);

        $this->expectException(AccessDeniedHttpException::class);
        $this->service->assertUserManageable(3);
    }

    public function testAssertUserManageablePassesForManager(): void
    {
        $this->accessMock->method('can')->willReturn(true);

        $this->service->assertUserManageable(3);

        // reaching this point without an exception is the assertion
        $this->assertTrue(true);
    }

    public function testAssertUserRemovableConflictForLastManager(): void
    {
        $this->accessMock->method('can')->willReturn(true);
        $this->rolesMock->method('userHasPermission')->willReturn(true);
        $this->rolesMock
            ->method('countPermissionHolders')
            ->with(Permission::ROLE_MANAGE, null, 3)
            ->willReturn(0);

        $this->expectException(ConflictHttpException::class);
        $this->service->assertUserRemovable(3);
    }
}
