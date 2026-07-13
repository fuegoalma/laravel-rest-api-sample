<?php

namespace Tests\Unit;

use App\Services\HealthService;
use Illuminate\Database\ConnectionInterface;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class HealthServiceTest extends TestCase
{
    private ConnectionInterface $dbMock;
    private HealthService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dbMock = $this->createMock(ConnectionInterface::class);
        $this->service = new HealthService($this->dbMock);
    }

    public function testCheckIsHealthyWhenDatabaseRespondsToQuery(): void
    {
        $this->dbMock
            ->expects($this->once())
            ->method('select')
            ->with('SELECT 1')
            ->willReturn([['1' => 1]]);

        $result = $this->service->check();

        $this->assertTrue($result->healthy);
        $this->assertSame(['database' => 'ok'], $result->checks);
    }

    public function testCheckIsUnhealthyWhenDatabaseQueryFails(): void
    {
        $this->dbMock
            ->method('select')
            ->willThrowException(new RuntimeException('connection refused'));

        $result = $this->service->check();

        $this->assertFalse($result->healthy);
        $this->assertSame(['database' => 'error'], $result->checks);
    }
}
