<?php

namespace Tests\Unit;

use App\Contracts\Service\AlbumServiceInterface;
use App\Models\User;
use App\Contracts\Repository\UserRepositoryInterface;
use App\Services\UserService;
use Tests\AppTestCase;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\Concerns\InteractsWithTransactions;

/**
 * On AppTestCase, not UnitTestCase: create() hashes the plain password through the Hash facade; running this on UnitTestCase fails with 'Target class [hash] does not exist'.
 */
class UserServiceTest extends AppTestCase
{
    use InteractsWithTransactions;

    private UserRepositoryInterface $repositoryMock;

    private AlbumServiceInterface $albumsStub;

    protected function setUp(): void
    {
        parent::setUp();

        $this->repositoryMock = $this->createMock(UserRepositoryInterface::class);
        // only the two delete tests care about album teardown; they pass their
        // own mock to service()
        $this->albumsStub = $this->createStub(AlbumServiceInterface::class);
    }

    private function service(?AlbumServiceInterface $albums = null): UserService
    {
        return new UserService($this->repositoryMock, $albums ?? $this->albumsStub, $this->immediateTx());
    }

    // ==================== findOrFail ====================

    public function testFindOrFailReturnsUserWhenExists(): void
    {
        $user = new User();
        $user->id = 1;
        $user->first_name = 'John';
        $user->last_name = 'Doe';

        $this->repositoryMock
            ->expects($this->once())
            ->method('findById')
            ->with(1)
            ->willReturn($user);

        $result = $this->service()->findOrFail(1);

        $this->assertEquals('John', $result->first_name);
        $this->assertEquals('Doe', $result->last_name);
    }

    public function testFindOrFailThrowsNotFoundHttpExceptionWhenUserDoesNotExist(): void
    {
        $this->repositoryMock
            ->expects($this->once())
            ->method('findById')
            ->with(99999)
            ->willReturn(null);

        $this->expectException(NotFoundHttpException::class);
        $this->service()->findOrFail(99999);
    }

    // ==================== create ====================

    public function testCreateReturnsSavedUser(): void
    {
        $this->repositoryMock
            ->expects($this->once())
            ->method('save')
            ->willReturn(true);

        $result = $this->service()->create([
            'first_name' => 'New',
            'last_name' => 'User',
            'email' => 'unit.new@example.com',
            'password' => 'secret123',
        ]);

        $this->assertEquals('New', $result->first_name);
        $this->assertEquals('User', $result->last_name);
    }

    public function testCreateHashesPlainPassword(): void
    {
        $this->repositoryMock
            ->expects($this->once())
            ->method('save')
            ->willReturn(true);

        /** @var User $result */
        $result = $this->service()->create([
            'first_name' => 'New',
            'last_name' => 'User',
            'email' => 'unit.new@example.com',
            'password' => 'secret123',
        ]);

        $this->assertNotSame('secret123', $result->password_hash);
        $this->assertTrue($result->validatePassword('secret123'));
    }

    public function testCreateIgnoresClientSuppliedPasswordHash(): void
    {
        $this->repositoryMock
            ->expects($this->once())
            ->method('save')
            ->willReturn(true);

        /** @var User $result */
        $result = $this->service()->create([
            'first_name' => 'New',
            'last_name' => 'User',
            'email' => 'unit.new@example.com',
            'password' => 'secret123',
            'password_hash' => '$2y$13$client-supplied-hash',
        ]);

        $this->assertNotSame('$2y$13$client-supplied-hash', $result->password_hash);
        $this->assertTrue($result->validatePassword('secret123'));
    }

    // ==================== delete ====================

    public function testDeleteWipesOwnedAlbumsThenTheUser(): void
    {
        $user = new User();
        $user->id = 1;

        $this->repositoryMock
            ->expects($this->once())
            ->method('findById')
            ->with(1)
            ->willReturn($user);

        // album teardown (photos + files) is delegated to the album service
        $albums = $this->createMock(AlbumServiceInterface::class);
        $albums->expects($this->once())->method('deleteByUser')->with(1);

        $this->repositoryMock
            ->expects($this->once())
            ->method('delete')
            ->with($user)
            ->willReturn(true);

        $this->service($albums)->delete(1);
    }

    public function testDeleteThrowsNotFoundHttpExceptionWhenUserDoesNotExist(): void
    {
        $this->repositoryMock
            ->expects($this->once())
            ->method('findById')
            ->with(99999)
            ->willReturn(null);

        $this->repositoryMock
            ->expects($this->never())
            ->method('delete');

        // a user that isn't there must not trigger any album teardown either
        $albums = $this->createMock(AlbumServiceInterface::class);
        $albums->expects($this->never())->method('deleteByUser');

        $this->expectException(NotFoundHttpException::class);
        $this->service($albums)->delete(99999);
    }
}
