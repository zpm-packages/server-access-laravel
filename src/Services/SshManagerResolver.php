<?php

namespace ZPMPackages\LaravelSshManagement\Services;

use Illuminate\Database\Eloquent\Model;
use ZPMPackages\LaravelSshManagement\Repositories\DatabaseSshRepository;
use ZPMPackages\LaravelSshManagement\Repositories\NullSshRepository;
use ZPMPackages\LaravelSshManagement\Support\ConfiguredSshServer;
use ZPMPackages\SshManager\Contracts\SshManagerContract;
use ZPMPackages\SshManager\Contracts\SshRepositoryContract;
use ZPMPackages\SshManager\Entities\SshManagerCredentialsEntity;
use ZPMPackages\SshManager\Enums\OperatingSystem;
use ZPMPackages\SshManager\Factories\SshManagerFactory;

class SshManagerResolver
{
    public function usesDatabase(): bool
    {
        return (bool) config('ssh-management.sync_with_database', false);
    }

    public function serverModelClass(): string
    {
        return (string) config('ssh-management.models.server');
    }

    public function userModelClass(): string
    {
        return (string) config('ssh-management.models.user');
    }

    public function keyModelClass(): string
    {
        return (string) config('ssh-management.models.key');
    }

    /**
     * @return array<int, ConfiguredSshServer>
     */
    public function configuredServers(): array
    {
        $servers = config('ssh-management.servers', []);
        $defaultManagerUsername = $this->defaultCurrentSystemUsername();
        $configuredServers = [];

        foreach (is_array($servers) ? $servers : [] as $key => $server) {
            if (! is_array($server)) {
                continue;
            }

            $configuredServers[] = ConfiguredSshServer::fromConfig((string) $key, $server, $defaultManagerUsername);
        }

        return $configuredServers;
    }

    public function configuredServer(string $key): ?ConfiguredSshServer
    {
        foreach ($this->configuredServers() as $server) {
            if ($server->key() === $key) {
                return $server;
            }
        }

        return null;
    }

    public function currentConfiguredServer(): ?ConfiguredSshServer
    {
        foreach ($this->configuredServers() as $server) {
            if ($server->isCurrentSystem()) {
                return $server;
            }
        }

        $servers = $this->configuredServers();

        return $servers[0] ?? null;
    }

    public function currentServerModel(): ?Model
    {
        $serverModelClass = $this->serverModelClass();

        return $serverModelClass::query()->where('is_current_system', true)->first();
    }

    /**
     * @return string[]
     */
    public function listCurrentSystemUsernames(): array
    {
        return $this->forServer($this->currentConfiguredServer())->listSystemUsernames();
    }

    public function defaultCurrentSystemUsername(): ?string
    {
        $configured = data_get(config('ssh-management.servers'), 'current-system.manager_username');

        if (filled($configured)) {
            return (string) $configured;
        }

        $username = strtoupper(substr(PHP_OS_FAMILY, 0, 3)) === 'WIN'
            ? (getenv('USERNAME') ?: null)
            : (get_current_user() ?: null);

        return filled($username) ? (string) $username : null;
    }

    public function forServer(ConfiguredSshServer | Model | null $server = null, ?SshRepositoryContract $repository = null): SshManagerContract
    {
        $configuredServer = $server instanceof Model
            ? $this->configuredServerFromModel($server)
            : ($server instanceof ConfiguredSshServer ? $server : $this->currentConfiguredServer());

        $os = OperatingSystem::tryFrom(strtolower((string) ($configuredServer?->operatingSystem() ?? '')))
            ?? null;

        $managerUsername = $configuredServer?->managerUsername();
        $managerPassword = $configuredServer?->managerPassword();

        $credentials = null;

        if (filled($managerUsername) && (($configuredServer && ! $configuredServer->isCurrentSystem()) || filled($managerPassword))) {
            $credentials = new SshManagerCredentialsEntity(
                (string) $managerUsername,
                filled($managerPassword) ? (string) $managerPassword : null,
                ($configuredServer && ! $configuredServer->isCurrentSystem() && filled($configuredServer->host())) ? (string) $configuredServer->host() : null,
                ($configuredServer && ! $configuredServer->isCurrentSystem()) ? $configuredServer->port() : null,
            );
        }

        $repository ??= $this->usesDatabase() && $server instanceof Model
            ? new DatabaseSshRepository($server)
            : new NullSshRepository();

        return SshManagerFactory::make(
            repository: $repository,
            os: $os,
            managerCredentials: $credentials,
        );
    }

    public function configuredServerFromModel(Model $server): ConfiguredSshServer
    {
        return new ConfiguredSshServer(
            key: (string) $server->getKey(),
            name: (string) $server->getAttribute('name'),
            host: filled($server->getAttribute('host')) ? (string) $server->getAttribute('host') : null,
            port: (int) ($server->getAttribute('port') ?: 22),
            operatingSystem: strtolower((string) $server->getAttribute('operating_system')),
            managerUsername: filled($server->getAttribute('manager_username')) ? (string) $server->getAttribute('manager_username') : null,
            managerPassword: null,
            isCurrentSystem: (bool) $server->getAttribute('is_current_system'),
        );
    }
}