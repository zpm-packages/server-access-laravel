<?php

namespace ZPMPackages\LaravelSshManagement\Support;

class ConfiguredSshServer
{
    public function __construct(
        protected string $key,
        protected string $name,
        protected ?string $host,
        protected int $port,
        protected string $operatingSystem,
        protected ?string $managerUsername,
        protected ?string $managerPassword,
        protected bool $isCurrentSystem,
    ) {}

    /**
     * @param  array<string, mixed>  $config
     */
    public static function fromConfig(string $key, array $config, ?string $defaultManagerUsername = null): self
    {
        $isCurrentSystem = (bool) ($config['is_current_system'] ?? false);

        return new self(
            key: $key,
            name: (string) ($config['name'] ?? $key),
            host: filled($config['host'] ?? null) ? (string) $config['host'] : null,
            port: (int) ($config['port'] ?? 22),
            operatingSystem: strtolower((string) ($config['operating_system'] ?? 'linux')),
            managerUsername: filled($config['manager_username'] ?? null)
                ? (string) $config['manager_username']
                : ($isCurrentSystem ? $defaultManagerUsername : null),
            managerPassword: filled($config['manager_password'] ?? null) ? (string) $config['manager_password'] : null,
            isCurrentSystem: $isCurrentSystem,
        );
    }

    public function key(): string
    {
        return $this->key;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function host(): ?string
    {
        return $this->host;
    }

    public function port(): int
    {
        return $this->port;
    }

    public function operatingSystem(): string
    {
        return $this->operatingSystem;
    }

    public function managerUsername(): ?string
    {
        return $this->managerUsername;
    }

    public function managerPassword(): ?string
    {
        return $this->managerPassword;
    }

    public function isCurrentSystem(): bool
    {
        return $this->isCurrentSystem;
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabaseAttributes(): array
    {
        return [
            'name' => $this->name(),
            'host' => $this->isCurrentSystem() ? null : $this->host(),
            'port' => $this->isCurrentSystem() ? 22 : $this->port(),
            'operating_system' => $this->operatingSystem(),
            'manager_username' => $this->managerUsername(),
            'is_current_system' => $this->isCurrentSystem(),
        ];
    }
}