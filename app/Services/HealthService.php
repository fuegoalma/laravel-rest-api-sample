<?php

namespace App\Services;

use App\Contracts\Service\HealthServiceInterface;
use App\DTOs\HealthCheckResult;
use Illuminate\Database\ConnectionInterface;
use Throwable;

readonly class HealthService implements HealthServiceInterface
{
    public function __construct(
        private ConnectionInterface $db,
    ) {
    }

    public function check(): HealthCheckResult
    {
        $database = 'ok';

        try {
            $this->db->select('SELECT 1');
        } catch (Throwable) {
            $database = 'error';
        }

        return new HealthCheckResult($database === 'ok', ['database' => $database]);
    }
}
