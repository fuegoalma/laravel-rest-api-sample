<?php

namespace App\Contracts\Service;

use App\DTOs\HealthCheckResult;

interface HealthServiceInterface
{
    public function check(): HealthCheckResult;
}
