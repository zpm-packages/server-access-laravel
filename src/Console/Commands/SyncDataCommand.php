<?php

namespace ZPMPackages\LaravelSshManagement\Console\Commands;

use Illuminate\Console\Command;
use ZPMPackages\LaravelSshManagement\Services\SshDatabaseSyncService;

class SyncDataCommand extends Command
{
    protected $signature = 'ssh-management:sync';

    protected $description = 'Sync configured SSH server data from the system into the configured database models.';

    public function handle(SshDatabaseSyncService $syncService): int
    {
        if (! config('ssh-management.sync_with_database', false)) {
            $this->error('ssh-management.sync_with_database is disabled.');

            return self::FAILURE;
        }

        $count = $syncService->syncAll();

        $this->info('Synced ' . $count . ' SSH users from configured servers.');

        return self::SUCCESS;
    }
}