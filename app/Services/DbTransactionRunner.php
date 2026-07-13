<?php

namespace App\Services;

use App\Contracts\Service\TransactionRunnerInterface;
use Illuminate\Support\Facades\DB;

readonly class DbTransactionRunner implements TransactionRunnerInterface
{
    public function run(callable $operation): mixed
    {
        return DB::transaction($operation);
    }
}
