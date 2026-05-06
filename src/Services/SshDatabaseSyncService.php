<?php

namespace ZPMPackages\LaravelSshManagement\Services;

use Illuminate\Database\Eloquent\Model;
use RuntimeException;
use ZPMPackages\LaravelSshManagement\Repositories\DatabaseSshRepository;
use ZPMPackages\LaravelSshManagement\Support\ConfiguredSshServer;

class SshDatabaseSyncService
{
    public function __construct(
        protected SshManagerResolver $managerResolver,
    ) {}

    public function syncAll(): int
    {
        if (! $this->managerResolver->usesDatabase()) {
            throw new RuntimeException('ssh-management.sync_with_database must be enabled before syncing.');
        }

        $count = 0;

        foreach ($this->managerResolver->configuredServers() as $configuredServer) {
            $count += $this->syncServer($configuredServer);
        }

        return $count;
    }

    public function syncServer(ConfiguredSshServer $configuredServer): int
    {
        $server = $this->upsertServer($configuredServer);
        $repository = new DatabaseSshRepository($server);
        $entries = $this->managerResolver->forServer($configuredServer, $repository)->scanSystemUsers();
        $userModelClass = $this->managerResolver->userModelClass();
        $seenUsernames = [];

        foreach ($entries as $entry) {
            $repository->update($entry);
            $seenUsernames[] = $entry->getUsername();
        }

        if ($seenUsernames !== []) {
            $userModelClass::query()
                ->where('ssh_server_id', $server->getKey())
                ->whereNotIn('username', $seenUsernames)
                ->delete();
        }

        return count($entries);
    }

    protected function upsertServer(ConfiguredSshServer $configuredServer): Model
    {
        $serverModelClass = $this->managerResolver->serverModelClass();

        $server = $serverModelClass::query()
            ->when(
                $configuredServer->isCurrentSystem(),
                fn ($query) => $query->where('is_current_system', true),
                fn ($query) => $query
                    ->where('name', $configuredServer->name())
                    ->where('host', $configuredServer->host())
                    ->where('port', $configuredServer->port()),
            )
            ->first();

        if ($server === null) {
            $server = new $serverModelClass();
        }

        $server->fill($configuredServer->toDatabaseAttributes());
        $server->save();

        if ($configuredServer->isCurrentSystem()) {
            $serverModelClass::query()
                ->whereKeyNot($server->getKey())
                ->update(['is_current_system' => false]);
        }

        return $server->refresh();
    }
}