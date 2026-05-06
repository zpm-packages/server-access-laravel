<?php

namespace ZPMPackages\LaravelSshManagement\Repositories;

use ZPMPackages\SshManager\Contracts\SshRepositoryContract;
use ZPMPackages\SshManager\Entities\SshEntryEntity;

class NullSshRepository implements SshRepositoryContract
{
    public function create(SshEntryEntity $entry): SshEntryEntity
    {
        return $entry;
    }

    public function update(SshEntryEntity $entry): SshEntryEntity
    {
        return $entry;
    }

    public function delete(string $id): void
    {
    }

    public function find(string $id): ?SshEntryEntity
    {
        return null;
    }

    public function all(?string $ownerId = null): array
    {
        return [];
    }
}