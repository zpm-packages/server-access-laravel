<?php

namespace ZPMPackages\LaravelSshManagement\Services;

use Illuminate\Database\Eloquent\Model;
use ZPMPackages\SshManager\Entities\SshEntryEntity;
use ZPMPackages\SshManager\Entities\SshPermissionEntity;

class SshUserManagerService
{
    public function __construct(
        protected SshManagerResolver $managerResolver,
    ) {}

    public function buildEntity(Model $user, ?string $keyPassphrase = null): SshEntryEntity
    {
        $userModelClass = $this->managerResolver->userModelClass();

        $user->loadMissing('sshKeys');
        $groups = $userModelClass::normalizeList($user->getAttribute('groups'));
        $managedDirectories = $userModelClass::normalizeList($user->getAttribute('managed_directories'));

        $managedKey = $user->sshKeys->firstWhere('is_managed', true) ?? $user->sshKeys->first();
        $authorizedKeys = $user->sshKeys
            ->pluck('public_key')
            ->filter(fn (?string $key): bool => is_string($key) && trim($key) !== '')
            ->map(fn (string $key): string => trim($key))
            ->unique()
            ->values()
            ->all();

        return new SshEntryEntity(
            id: $user->getAttribute('manager_entry_id') ?? $user->getKey(),
            username: (string) $user->getAttribute('username'),
            name: $user->getAttribute('name'),
            homeDirectory: $user->getAttribute('home_directory'),
            keyPassphrase: $keyPassphrase,
            publicKeyPath: $managedKey?->public_key_path,
            privateKeyPath: $managedKey?->private_key_path,
            publicKey: $managedKey?->public_key,
            authorizedKeys: $authorizedKeys,
            comment: $user->getAttribute('comment'),
            groups: $groups,
            ownerId: $user->getAttribute('owner_id'),
            keyType: $managedKey?->key_type ?? 'ed25519',
            keyBits: $managedKey?->key_bits,
            canReadEntries: (bool) $user->getAttribute('can_read_entries'),
            canWriteEntries: (bool) $user->getAttribute('can_write_entries'),
            canManageEntries: (bool) $user->getAttribute('can_manage_entries'),
            managedDirectories: $managedDirectories,
            permissions: array_values(array_filter(array_map(
                fn (array $permission): ?SshPermissionEntity => $this->mapArrayToPermission($permission),
                $user->getAttribute('permissions') ?? [],
            ))),
        );
    }

    public function syncUser(Model $user, ?Model $server = null, bool $creating = false, ?string $keyPassphrase = null): Model
    {
        $userModelClass = $this->managerResolver->userModelClass();
        $server ??= $user->sshServer;
        $user->load('sshKeys');
        $manager = $this->managerResolver->forServer($server, new \ZPMPackages\LaravelSshManagement\Repositories\DatabaseSshRepository($server));

        $entry = $creating
            ? $manager->createEntry($this->buildEntity($user, $keyPassphrase))
            : $manager->updateEntry($this->buildEntity($user));

        return $userModelClass::query()
            ->when($server !== null, fn ($query) => $query->where('ssh_server_id', $server->getKey()))
            ->where(fn ($query) => $query
                ->where('manager_entry_id', $entry->getId())
                ->orWhere('username', $entry->getUsername()))
            ->with('sshKeys')
            ->firstOrFail();
    }

    public function deleteUser(Model $user, ?Model $server = null): void
    {
        $server ??= $user->sshServer;

        $this->managerResolver
            ->forServer($server, new \ZPMPackages\LaravelSshManagement\Repositories\DatabaseSshRepository($server))
            ->deleteEntry((string) ($user->getAttribute('manager_entry_id') ?? $user->getKey()));
    }

    public function generateKey(Model $user, ?Model $server = null, ?string $label = null, ?string $keyType = 'ed25519', ?int $bits = null, ?string $comment = null, ?string $publicKeyPath = null, ?string $privateKeyPath = null, ?string $passphrase = null): Model
    {
        $keyModelClass = $this->managerResolver->keyModelClass();
        $server ??= $user->sshServer;
        $user->load('sshKeys');

        $manager = $this->managerResolver->forServer($server, new \ZPMPackages\LaravelSshManagement\Repositories\DatabaseSshRepository($server));
        $generatedKey = $manager->generateKeyPairForUser(
            (string) $user->getAttribute('username'),
            $label,
            $keyType,
            $bits,
            $passphrase,
            $publicKeyPath,
            $privateKeyPath,
        );

        $managedKey = new $keyModelClass([
            'ssh_user_id' => $user->getKey(),
            'is_managed' => true,
        ]);

        $managedKey->fill([
            'ssh_user_id' => $user->getKey(),
            'name' => $label ?? $generatedKey->getName(),
            'public_key_path' => $generatedKey->getPublicKeyPath(),
            'private_key_path' => $generatedKey->getPrivateKeyPath(),
            'public_key' => $generatedKey->getPublicKey(),
            'comment' => $comment ?? $generatedKey->getComment(),
            'key_type' => $generatedKey->getKeyType(),
            'key_bits' => $generatedKey->getKeyBits(),
            'is_managed' => true,
        ]);
        $managedKey->save();

        return $keyModelClass::query()->findOrFail($managedKey->getKey());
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
}