<?php

namespace Tests\Unit\Concerns;

use App\Contracts\Service\TransactionRunnerInterface;

/**
 * A transaction runner that just executes the operation, so a service's
 * logic can be unit-tested without a database. Production wraps it in a real
 * DB transaction ({@see \App\Services\DbTransactionRunner}).
 */
trait InteractsWithTransactions
{
    private function immediateTx(): TransactionRunnerInterface
    {
        return new class () implements TransactionRunnerInterface {
            public function run(callable $operation): mixed
            {
                return $operation();
            }
        };
    }
}
