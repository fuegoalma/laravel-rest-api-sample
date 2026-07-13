<?php

namespace App\Console\Commands;

use App\Services\SeederService;
use Illuminate\Console\Command;

class SeederClear extends Command
{
    protected $signature = 'seeder:clear';

    protected $description = 'Delete every user (and, via FK cascade, their albums/photos)';

    public function handle(SeederService $seeder): int
    {
        $seeder->clear();
        $this->info('Cleared seeded data.');

        return self::SUCCESS;
    }
}
