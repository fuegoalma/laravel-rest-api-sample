<?php

namespace App\Console\Commands;

use App\Services\SeederService;
use Illuminate\Console\Command;

class SeederCreate extends Command
{
    protected $signature = 'seeder:create {count=10}';

    protected $description = 'Seed demo users, albums and photos';

    public function handle(SeederService $seeder): int
    {
        $seeder->seed((int) $this->argument('count'));
        $this->info('Seeded demo data.');

        return self::SUCCESS;
    }
}
