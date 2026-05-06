<?php

namespace ZPMPackages\LaravelSshManagement\Repositories;

use ZPMPackages\SshManager\Contracts\SshRepositoryContract;
use ZPMPackages\SshManager\Entities\SshEntryEntity;

class ArraySshRepository implements SshRepositoryContract
{
    /**
     * @var array<string, SshEntryEntity>
     */
    protected array $entries = [];

    /**
     * @param  array<int, SshEntryEntity>  $entries
     */
    public function __construct(array $entries = [])
    {
        foreach ($entries as $entry) {
            $this->store($entry);
        }
    }

    public function create(SshEntryEntity $entry): SshEntryEntity
    {
        return $this->store($entry);
    }

    public function update(SshEntryEntity $entry): SshEntryEntity
    {
        return $this->store($entry);
    }

    public function delete(string $id): void
    {
        unset($this->entries[$id]);

        foreach ($this->entries as $key => $entry) {
            if ($entry->getUsername() === $id) {
                unset($this->entries[$key]);
            }
        }
    }

    public function find(string $id): ?SshEntryEntity
    {
        if (isset($this->entries[$id])) {
            return $this->entries[$id];
        }

        foreach ($this->entries as $entry) {
            if ($entry->getUsername() === $id) {
                return $entry;
            }
        }

        return null;
    }

    public function all(?string $ownerId = null): array
    {
        $entries = array_values($this->entries);

        if ($ownerId === null) {
            return $entries;
        }

        return array_values(array_filter(
            $entries,
            fn (SshEntryEntity $entry): bool => $entry->getOwnerId() === $ownerId,
        ));
    }

    protected function store(SshEntryEntity $entry): SshEntryEntity
    {
        $key = $entry->getId() !== '' ? $entry->getId() : $entry->getUsername();
        $this->entries[$key] = $entry;

        return $entry;
    }
}