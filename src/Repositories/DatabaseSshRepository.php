<?php

namespace ZPMPackages\LaravelSshManagement\Repositories;

use Illuminate\Database\Eloquent\Model;
use ZPMPackages\SshManager\Contracts\SshRepositoryContract;
use ZPMPackages\SshManager\Entities\SshEntryEntity;
use ZPMPackages\SshManager\Entities\SshPermissionEntity;

class DatabaseSshRepository implements SshRepositoryContract
{
    public function __construct(
        protected ?Model $server = null,
    ) {}

    public function create(SshEntryEntity $entry): SshEntryEntity
    {
        return $this->persist($entry);
    }

    public function update(SshEntryEntity $entry): SshEntryEntity
    {
        return $this->persist($entry);
    }

    public function delete(string $id): void
    {
        $this->scopedQuery()
            ->where(fn ($query) => $query
                ->where('manager_entry_id', $id)
                ->orWhere('id', $id))
            ->delete();
    }

    public function find(string $id): ?SshEntryEntity
    {
        $record = $this->scopedQuery()
            ->with('sshKeys')
            ->where(fn ($query) => $query
                ->where('manager_entry_id', $id)
                ->orWhere('id', $id))
            ->first();

        if ($record === null) {
            return null;
        }

        return $this->mapRecordToEntity($record);
    }

    public function all(?string $ownerId = null): array
    {
        return $this->scopedQuery()
            ->with('sshKeys')
            ->when($ownerId !== null, fn ($query) => $query->where('owner_id', $ownerId))
            ->orderBy('username')
            ->get()
            ->map(fn (Model $record): SshEntryEntity => $this->mapRecordToEntity($record))
            ->all();
    }

    public function userModelClass(): string
    {
        return (string) config('ssh-management.models.user');
    }

    public function keyModelClass(): string
    {
        return (string) config('ssh-management.models.key');
    }

    protected function persist(SshEntryEntity $entry): SshEntryEntity
    {
        $userModelClass = $this->userModelClass();

        $record = $this->scopedQuery()
            ->where(fn ($query) => $query
                ->where('manager_entry_id', $entry->getId())
                ->orWhere('username', $entry->getUsername()))
            ->first();

        if ($record === null) {
            $record = new $userModelClass();
        }

        if ($this->server !== null) {
            $record->setAttribute('ssh_server_id', $this->server->getKey());
        }

        $record->fill($this->mapEntityToAttributes($entry));
        $record->save();

        $this->syncKeys($record, $entry);

        return $this->mapRecordToEntity($record->fresh('sshKeys') ?? $record->load('sshKeys'));
    }

    protected function scopedQuery()
    {
        $userModelClass = $this->userModelClass();

        return $userModelClass::query()
            ->when($this->server !== null, fn ($query) => $query->where('ssh_server_id', $this->server->getKey()));
    }

    /**
     * @return array<string, mixed>
     */
    protected function mapEntityToAttributes(SshEntryEntity $entry): array
    {
        $userModelClass = $this->userModelClass();
        $operatingSystem = strtolower((string) ($this->server?->getAttribute('operating_system') ?? ''));
        $groups = array_values($entry->getGroups());

        return [
            'username' => $entry->getUsername(),
            'manager_entry_id' => $entry->getId(),
            'name' => $entry->getName(),
            'home_directory' => $entry->getHomeDirectory(),
            'comment' => $entry->getComment(),
            'groups' => $groups,
            'owner_id' => $entry->getOwnerId(),
            'is_root' => $this->isPrivilegedUser($operatingSystem, $entry->getUsername(), $groups),
            'can_read_entries' => $entry->canReadEntries(),
            'can_write_entries' => $entry->canWriteEntries(),
            'can_manage_entries' => $entry->canManageEntries(),
            'managed_directories' => array_values($entry->getManagedDirectories()),
            'permissions' => array_values(array_filter(array_map(
                fn (array | SshPermissionEntity $permission): ?array => $this->mapPermissionToArray($permission),
                $entry->getPermissions(),
            ))),
        ];
    }

    /**
     * @param  array<int, string>  $groups
     */
    protected function isPrivilegedUser(string $operatingSystem, string $username, array $groups): bool
    {
        $normalizedUsername = strtolower(trim($username));
        $normalizedGroups = array_map(
            static fn (string $group): string => strtolower(trim($group)),
            $groups,
        );

        if ($normalizedUsername === 'root') {
            return true;
        }

        if ($operatingSystem === 'windows') {
            return ($normalizedUsername === 'administrator') || in_array('administrators', $normalizedGroups, true);
        }

        return in_array('root', $normalizedGroups, true);
    }

    protected function mapRecordToEntity(Model $record): SshEntryEntity
    {
        $userModelClass = $this->userModelClass();
        $managedKey = $record->sshKeys->firstWhere('is_managed', true) ?? $record->sshKeys->first();

        return new SshEntryEntity(
            id: (string) ($record->manager_entry_id ?? $record->getKey()),
            username: $record->username,
            name: $record->name,
            homeDirectory: $record->home_directory,
            publicKeyPath: $managedKey?->public_key_path,
            privateKeyPath: $managedKey?->private_key_path,
            publicKey: $managedKey?->public_key,
            authorizedKeys: $record->sshKeys
                ->pluck('public_key')
                ->filter(fn (?string $key): bool => is_string($key) && trim($key) !== '')
                ->map(fn (string $key): string => trim($key))
                ->unique()
                ->values()
                ->all(),
            comment: $record->comment,
            groups: $userModelClass::normalizeList($record->groups),
            ownerId: $record->owner_id,
            keyType: $managedKey?->key_type,
            keyBits: $managedKey?->key_bits,
            canReadEntries: (bool) ($record->can_read_entries ?? true),
            canWriteEntries: (bool) ($record->can_write_entries ?? false),
            canManageEntries: (bool) ($record->can_manage_entries ?? false),
            managedDirectories: $userModelClass::normalizeList($record->managed_directories),
            permissions: array_values(array_filter(array_map(
                fn (array $permission): ?SshPermissionEntity => $this->mapArrayToPermission($permission),
                $record->permissions ?? [],
            ))),
        );
    }

    protected function syncKeys(Model $user, SshEntryEntity $entry): void
    {
        $keyModelClass = $this->keyModelClass();

        $user->loadMissing('sshKeys');

        $existingKeys = $user->sshKeys->keyBy(fn (Model $key): string => trim((string) $key->public_key));
        $retainedKeyIds = [];
        $managedPublicKey = is_string($entry->getPublicKey()) ? trim($entry->getPublicKey()) : '';

        if ($managedPublicKey !== '') {
            $managedKey = $user->sshKeys->firstWhere('is_managed', true)
                ?? $existingKeys->get($managedPublicKey)
                ?? new $keyModelClass(['ssh_user_id' => $user->getKey()]);

            $managedKey->fill([
                'ssh_user_id' => $user->getKey(),
                'name' => $managedKey->name ?? $entry->getName(),
                'public_key_path' => $entry->getPublicKeyPath(),
                'private_key_path' => $entry->getPrivateKeyPath(),
                'public_key' => $entry->getPublicKey(),
                'comment' => $managedKey->comment ?? $entry->getComment(),
                'key_type' => $entry->getKeyType(),
                'key_bits' => $entry->getKeyBits(),
                'is_managed' => true,
            ]);
            $managedKey->save();

            $retainedKeyIds[] = (string) $managedKey->getKey();
        }

        foreach ($entry->getAuthorizedKeys() as $authorizedKey) {
            if (! is_string($authorizedKey) || trim($authorizedKey) === '') {
                continue;
            }

            $normalizedKey = trim($authorizedKey);

            if ($normalizedKey === $managedPublicKey) {
                continue;
            }

            $unmanagedKey = $existingKeys->get($normalizedKey) ?? new $keyModelClass([
                'ssh_user_id' => $user->getKey(),
                'is_managed' => false,
            ]);

            $unmanagedKey->fill([
                'ssh_user_id' => $user->getKey(),
                'public_key' => $authorizedKey,
                'is_managed' => false,
            ]);
            $unmanagedKey->save();

            $retainedKeyIds[] = (string) $unmanagedKey->getKey();
        }

        $user->sshKeys()
            ->when($retainedKeyIds !== [], fn ($query) => $query->whereNotIn('id', $retainedKeyIds))
            ->when($retainedKeyIds === [], fn ($query) => $query)
            ->delete();
    }

    protected function mapArrayToPermission(array $permission): ?SshPermissionEntity
    {
        $userId = filled($permission['user_id'] ?? null)
            ? (string) $permission['user_id']
            : null;

        if ($userId === null) {
            return null;
        }

        return new SshPermissionEntity(
            userId: $userId,
            canRead: (bool) ($permission['can_read'] ?? true),
            canWrite: (bool) ($permission['can_write'] ?? false),
            canManage: (bool) ($permission['can_manage'] ?? false),
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function mapPermissionToArray(array | SshPermissionEntity $permission): ?array
    {
        if ($permission instanceof SshPermissionEntity) {
            return [
                'user_id' => $permission->getUserId(),
                'can_read' => $permission->canRead(),
                'can_write' => $permission->canWrite(),
                'can_manage' => $permission->canManage(),
            ];
        }

        $userId = filled($permission['user_id'] ?? null)
            ? (string) $permission['user_id']
            : null;

        if ($userId === null) {
            return null;
        }

        return [
            'user_id' => $userId,
            'can_read' => (bool) ($permission['can_read'] ?? true),
            'can_write' => (bool) ($permission['can_write'] ?? false),
            'can_manage' => (bool) ($permission['can_manage'] ?? false),
        ];
    }
}