<?php

namespace App\Console\Commands;

use App\Contracts\Service\RefreshTokenServiceInterface;
use Illuminate\Console\Command;

/**
 * Hard-deletes fully-expired refresh tokens — expired tokens can't be
 * exchanged and aren't needed for reuse detection, so this keeps the
 * refresh_tokens table bounded. Scheduled daily (see routes/console.php).
 */
class RefreshTokenPrune extends Command
{
    protected $signature = 'refresh-token:prune';

    protected $description = 'Delete expired refresh tokens';

    public function handle(RefreshTokenServiceInterface $service): int
    {
        $count = $service->pruneExpired();
        $this->info("Pruned {$count} expired refresh token(s).");

        return self::SUCCESS;
    }
}
