<?php

namespace ZPMPackages\LaravelSshManagement\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

class SetupDatabaseCommand extends Command
{
    protected $signature = 'ssh-management:setup-db';

    protected $description = 'Run the SSH management package migrations and perform an initial sync.';

    public function handle(): int
    {
        if (! config('ssh-management.sync_with_database', false)) {
            $this->error('Set ssh-management.sync_with_database to true before running setup-db.');

            return self::FAILURE;
        }

        Artisan::call('migrate', [
            '--path' => __DIR__ . '/../../../database/migrations',
            '--realpath' => true,
            '--force' => true,
        ]);

        $this->output->write(Artisan::output());

        Artisan::call('ssh-management:sync');

        $this->output->write(Artisan::output());

        return self::SUCCESS;
    }
}