<?php

namespace ZPMPackages\LaravelSshManagement\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use ZPMPackages\LaravelSshManagement\Repositories\ArraySshRepository;
use ZPMPackages\LaravelSshManagement\Support\ConfiguredSshServer;
use ZPMPackages\LaravelSshManagement\Support\Records\ConfiguredSshServerRecord;
use ZPMPackages\LaravelSshManagement\Support\Records\DirectSshKeyRecord;
use ZPMPackages\LaravelSshManagement\Support\Records\DirectSshUserRecord;
use ZPMPackages\SshManager\Entities\SshEntryEntity;

class SshDirectDataService
{
    public function __construct(
        protected SshManagerResolver $managerResolver,
    ) {}

    /**
     * @return array<int, ConfiguredSshServerRecord>
     */
    public function listServers(): array
    {
        return array_map(function (ConfiguredSshServer $server): ConfiguredSshServerRecord {
            return $this->toServerRecord(
                configuredServer: $server,
                users: $this->listUsers($server),
            );
        }, $this->managerResolver->configuredServers());
    }

    public function findServer(string | Model $server): ?ConfiguredSshServerRecord
    {
        $configuredServer = $this->resolveConfiguredServer($server);

        if ($configuredServer === null) {
            return null;
        }

        return $this->toServerRecord($configuredServer, $this->listUsers($configuredServer));
    }

    /**
     * @return array<int, DirectSshUserRecord>
     */
    public function listUsers(string | Model | ConfiguredSshServer $server): array
    {
        $configuredServer = $this->resolveConfiguredServer($server);

        if ($configuredServer === null) {
            return [];
        }

        return array_map(
            fn (SshEntryEntity $entry): DirectSshUserRecord => $this->toUserRecord($configuredServer, $entry),
            $this->scanEntries($configuredServer),
        );
    }

    public function findUser(string | Model | ConfiguredSshServer | null $server, string $userKey): ?DirectSshUserRecord
    {
        [$resolvedServerKey, $resolvedUserKey] = $this->parseDirectUserKey($userKey);

        if (($resolvedServerKey !== null) && $server === null) {
            $server = $resolvedServerKey;
        }

        if ($server === null) {
            return null;
        }

        foreach ($this->listUsers($server) as $user) {
            if (
                ((string) $user->getKey() === $userKey)
                || ((string) $user->getAttribute('manager_entry_id') === $resolvedUserKey)
                || ((string) $user->getAttribute('username') === $resolvedUserKey)
            ) {
                return $user;
            }
        }

        return null;
    }

    /**
     * @return array<int, DirectSshKeyRecord>
     */
    public function listKeys(Model $user): array
    {
        $keys = $user->getRelationValue('sshKeys');

        if ($keys instanceof Collection) {
            return $keys->all();
        }

        return $this->findUserForRecord($user)?->getRelationValue('sshKeys')?->all() ?? [];
    }

    public function findKey(Model $user, string $keyId): ?DirectSshKeyRecord
    {
        foreach ($this->listKeys($user) as $key) {
            if ((string) $key->getKey() === $keyId) {
                return $key;
            }
        }

        return null;
    }

    public function findUserByKey(string $userKey): ?DirectSshUserRecord
    {
        [$serverKey] = $this->parseDirectUserKey($userKey);

        if ($serverKey === null) {
            return null;
        }

        return $this->findUser($serverKey, $userKey);
    }

    public function findKeyByKey(string $keyId): ?DirectSshKeyRecord
    {
        [$userKey] = $this->parseDirectKeyId($keyId);

        if ($userKey === null) {
            return null;
        }

        $user = $this->findUserByKey($userKey);

        if ($user === null) {
            return null;
        }

        return $this->findKey($user, $keyId);
    }

    public function createUser(array $data, string | Model | ConfiguredSshServer $server): DirectSshUserRecord
    {
        $configuredServer = $this->requireConfiguredServer($server);
        $username = trim((string) ($data['username'] ?? ''));

        if ($username === '') {
            throw ValidationException::withMessages(['username' => 'The username field is required.']);
        }

        if ($this->findUser($configuredServer, $username) !== null) {
            throw ValidationException::withMessages(['username' => 'The username has already been taken.']);
        }

        $repository = $this->seededRepository($configuredServer);
        $manager = $this->managerResolver->forServer($configuredServer, $repository);
        $entry = $manager->createEntry($this->toUserEntry($this->makeUserRecord($configuredServer, $data)));

        return $this->toUserRecord($configuredServer, $entry);
    }

    public function updateUser(Model $user, array $data): DirectSshUserRecord
    {
        $currentUser = $this->findUserForRecord($user, shouldFail: true);
        $configuredServer = $this->requireConfiguredServer($currentUser->getRelationValue('sshServer'));
        $sourceUser = $user instanceof DirectSshUserRecord ? $user : $currentUser;
        $updatedUser = $this->makeUserRecord($configuredServer, [
            ...$currentUser->attributesToArray(),
            ...$sourceUser->attributesToArray(),
            ...$data,
        ], $this->listKeys($sourceUser));
        $newUsername = trim((string) $updatedUser->getAttribute('username'));

        if ($newUsername !== (string) $currentUser->getAttribute('username') && $this->findUser($configuredServer, $newUsername) !== null) {
            throw ValidationException::withMessages(['username' => 'The username has already been taken.']);
        }

        $repository = $this->seededRepository($configuredServer);
        $manager = $this->managerResolver->forServer($configuredServer, $repository);
        $entry = $manager->updateEntry($this->toUserEntry($updatedUser));

        return $this->toUserRecord($configuredServer, $entry);
    }

    public function deleteUser(Model $user): void
    {
        $currentUser = $this->findUserForRecord($user, shouldFail: true);
        $configuredServer = $this->requireConfiguredServer($currentUser->getRelationValue('sshServer'));
        $repository = $this->seededRepository($configuredServer);
        $manager = $this->managerResolver->forServer($configuredServer, $repository);

        $manager->deleteEntry((string) ($currentUser->getAttribute('manager_entry_id') ?: $currentUser->getKey()));
    }

    public function createKey(Model $user, array $data): DirectSshKeyRecord
    {
        $currentUser = $this->findUserForRecord($user, shouldFail: true);

        if (($data['creation_mode'] ?? 'generate') === 'generate') {
            return $this->generateKey($currentUser, $data);
        }

        $keys = Collection::make($this->listKeys($currentUser));
        $keys->push($this->makeKeyRecord($currentUser, [
            'id' => $this->makeDirectKeyId((string) $currentUser->getKey(), (string) ($data['public_key'] ?? '')),
            'ssh_user_id' => $currentUser->getKey(),
            'name' => $data['name'] ?? null,
            'public_key' => $data['public_key'] ?? null,
            'comment' => $data['comment'] ?? null,
            'key_type' => $data['key_type'] ?? null,
            'key_bits' => $data['key_bits'] ?? null,
            'is_managed' => false,
        ]));

        $updatedUser = $this->makeUserRecord(
            $this->requireConfiguredServer($currentUser->getRelationValue('sshServer')),
            $currentUser->attributesToArray(),
            $keys->all(),
        );

        $freshUser = $this->updateUser($updatedUser, []);

        return $this->findKey($freshUser, $this->makeDirectKeyId((string) $freshUser->getKey(), (string) ($data['public_key'] ?? '')))
            ?? throw ValidationException::withMessages(['public_key' => 'Unable to create the SSH key.']);
    }

    public function generateKey(Model $user, array $data): DirectSshKeyRecord
    {
        $currentUser = $this->findUserForRecord($user, shouldFail: true);
        $configuredServer = $this->requireConfiguredServer($currentUser->getRelationValue('sshServer'));
        $repository = $this->seededRepository($configuredServer);
        $manager = $this->managerResolver->forServer($configuredServer, $repository);

        $generatedKey = $manager->generateKeyPairForUser(
            (string) $currentUser->getAttribute('username'),
            filled($data['name'] ?? null) ? (string) $data['name'] : null,
            filled($data['key_type'] ?? null) ? (string) $data['key_type'] : 'ed25519',
            filled($data['key_bits'] ?? null) ? (int) $data['key_bits'] : null,
            filled($data['passphrase'] ?? null) ? (string) $data['passphrase'] : null,
            filled($data['public_key_path'] ?? null) ? (string) $data['public_key_path'] : null,
            filled($data['private_key_path'] ?? null) ? (string) $data['private_key_path'] : null,
        );

        Log::info("
[DirectDataService] Generated new SSH key for user '{$currentUser->getAttribute('username')}' on server '{$configuredServer->name()}'. Key name: '{$generatedKey->getName()}', type: '{$generatedKey->getKeyType()}', bits: '{$generatedKey->getKeyBits()}'. Public key path: '{$generatedKey->getPublicKeyPath()}', Private key path: '{$generatedKey->getPrivateKeyPath()}'.
        ");

        $keys = Collection::make($this->listKeys($currentUser))
            ->reject(fn (DirectSshKeyRecord $key): bool => (bool) $key->getAttribute('is_managed'))
            ->values();

        $keys->prepend($this->makeKeyRecord($currentUser, [
            'id' => $this->makeDirectKeyId((string) $currentUser->getKey(), (string) $generatedKey->getPublicKey(), true),
            'ssh_user_id' => $currentUser->getKey(),
            'name' => $data['name'] ?? $generatedKey->getName(),
            'public_key_path' => $generatedKey->getPublicKeyPath(),
            'private_key_path' => $generatedKey->getPrivateKeyPath(),
            'public_key' => $generatedKey->getPublicKey(),
            'comment' => $data['comment'] ?? $generatedKey->getComment(),
            'key_type' => $generatedKey->getKeyType(),
            'key_bits' => $generatedKey->getKeyBits(),
            'is_managed' => true,
        ]));

        $updatedUser = $this->makeUserRecord(
            $configuredServer,
            [
                ...$currentUser->attributesToArray(),
                'comment' => $data['comment'] ?? $currentUser->getAttribute('comment'),
            ],
            $keys->all(),
        );

        $freshUser = $this->updateUser($updatedUser, []);

        return $this->findKey($freshUser, $this->makeDirectKeyId((string) $freshUser->getKey(), (string) $generatedKey->getPublicKey(), true))
            ?? throw ValidationException::withMessages(['public_key' => 'Unable to generate the SSH key.']);
    }

    public function updateKey(Model $user, string $keyId, array $data): DirectSshKeyRecord
    {
        $currentUser = $this->findUserForRecord($user, shouldFail: true);
        $keys = Collection::make($this->listKeys($currentUser));
        $updatedKeyId = null;

        $updatedKeys = $keys->map(function (DirectSshKeyRecord $key) use ($currentUser, $keyId, $data, &$updatedKeyId): DirectSshKeyRecord {
            if ((string) $key->getKey() !== $keyId) {
                return $key;
            }

            $updatedKey = $this->makeKeyRecord($currentUser, [
                ...$key->attributesToArray(),
                ...$data,
            ]);
            $updatedKeyId = (string) $updatedKey->getKey();

            return $updatedKey;
        })->all();

        $updatedUser = $this->makeUserRecord(
            $this->requireConfiguredServer($currentUser->getRelationValue('sshServer')),
            $currentUser->attributesToArray(),
            $updatedKeys,
        );

        $freshUser = $this->updateUser($updatedUser, []);

        return $this->findKey($freshUser, $updatedKeyId ?? $keyId)
            ?? throw ValidationException::withMessages(['public_key' => 'Unable to update the SSH key.']);
    }

    public function deleteKey(Model $user, string $keyId): void
    {
        $currentUser = $this->findUserForRecord($user, shouldFail: true);
        $updatedKeys = array_values(array_filter(
            $this->listKeys($currentUser),
            fn (DirectSshKeyRecord $key): bool => (string) $key->getKey() !== $keyId,
        ));

        $updatedUser = $this->makeUserRecord(
            $this->requireConfiguredServer($currentUser->getRelationValue('sshServer')),
            $currentUser->attributesToArray(),
            $updatedKeys,
        );

        $this->updateUser($updatedUser, []);
    }

    /**
     * @return array<int, SshEntryEntity>
     */
    protected function scanEntries(ConfiguredSshServer $server): array
    {
        return $this->managerResolver->forServer($server)->scanSystemUsers();
    }

    protected function toServerRecord(ConfiguredSshServer $configuredServer, array $users): ConfiguredSshServerRecord
    {
        return new ConfiguredSshServerRecord([
            'id' => $configuredServer->key(),
            'name' => $configuredServer->name(),
            'host' => $configuredServer->host(),
            'port' => $configuredServer->port(),
            'operating_system' => $configuredServer->operatingSystem(),
            'manager_username' => $configuredServer->managerUsername(),
            'is_current_system' => $configuredServer->isCurrentSystem(),
            'ssh_users_count' => count($users),
        ]);
    }

    protected function toUserRecord(ConfiguredSshServer $server, SshEntryEntity $entry): DirectSshUserRecord
    {
        $localUserKey = $entry->getId() !== '' ? $entry->getId() : $entry->getUsername();
        $user = new DirectSshUserRecord([
            'id' => $this->makeDirectUserId($server->key(), $localUserKey),
            'ssh_server_id' => $server->key(),
            'manager_entry_id' => $entry->getId(),
            'username' => $entry->getUsername(),
            'name' => $entry->getName(),
            'home_directory' => $entry->getHomeDirectory(),
            'comment' => $entry->getComment(),
            'groups' => array_values($entry->getGroups()),
            'owner_id' => $entry->getOwnerId(),
            'is_root' => $this->isPrivilegedUser($server->operatingSystem(), $entry->getUsername(), $entry->getGroups()),
            'can_read_entries' => $entry->canReadEntries(),
            'can_write_entries' => $entry->canWriteEntries(),
            'can_manage_entries' => $entry->canManageEntries(),
            'managed_directories' => array_values($entry->getManagedDirectories()),
            'permissions' => $entry->getPermissions(),
        ]);
        $keys = Collection::make($this->toKeyRecords($user, $entry));

        $user->setAttribute('ssh_keys_count', $keys->count());
        $user->setRelation('sshServer', $this->toServerRecord($server, []));
        $user->setRelation('sshKeys', $keys);

        return $user;
    }

    /**
     * @return array<int, DirectSshKeyRecord>
     */
    protected function toKeyRecords(DirectSshUserRecord $user, SshEntryEntity $entry): array
    {
        $records = [];
        $managedPublicKey = is_string($entry->getPublicKey()) ? trim($entry->getPublicKey()) : '';
        $discoveredManagedKeys = $this->discoverManagedKeys((string) $user->getAttribute('home_directory'));

        if ($managedPublicKey !== '') {
            $managedMetadata = $discoveredManagedKeys[$managedPublicKey] ?? [];

            $records[] = $this->makeKeyRecord($user, [
                'id' => $this->makeDirectKeyId((string) $user->getKey(), $managedPublicKey, true),
                'ssh_user_id' => $user->getKey(),
                'name' => $managedMetadata['name'] ?? $entry->getName(),
                'public_key_path' => $managedMetadata['public_key_path'] ?? $entry->getPublicKeyPath(),
                'private_key_path' => $managedMetadata['private_key_path'] ?? $entry->getPrivateKeyPath(),
                'public_key' => $managedPublicKey,
                'comment' => $managedMetadata['comment'] ?? $entry->getComment(),
                'key_type' => $managedMetadata['key_type'] ?? $entry->getKeyType(),
                'key_bits' => $managedMetadata['key_bits'] ?? $entry->getKeyBits(),
                'is_managed' => true,
            ]);
        }

        foreach ($entry->getAuthorizedKeys() as $authorizedKey) {
            if (! is_string($authorizedKey) || trim($authorizedKey) === '') {
                continue;
            }

            $normalizedKey = trim($authorizedKey);

            if ($normalizedKey === $managedPublicKey) {
                continue;
            }

            $managedMetadata = $discoveredManagedKeys[$normalizedKey] ?? null;

            $records[] = $this->makeKeyRecord($user, [
                'id' => $this->makeDirectKeyId((string) $user->getKey(), $normalizedKey, $managedMetadata !== null),
                'ssh_user_id' => $user->getKey(),
                'name' => $managedMetadata['name'] ?? null,
                'public_key_path' => $managedMetadata['public_key_path'] ?? null,
                'private_key_path' => $managedMetadata['private_key_path'] ?? null,
                'public_key' => $normalizedKey,
                'comment' => $managedMetadata['comment'] ?? null,
                'key_type' => $managedMetadata['key_type'] ?? null,
                'key_bits' => $managedMetadata['key_bits'] ?? null,
                'is_managed' => $managedMetadata !== null,
            ]);
        }

        return $records;
    }

    /**
     * @return array<string, array{name: ?string, public_key_path: string, private_key_path: ?string, comment: ?string, key_type: ?string, key_bits: ?int}>
     */
    protected function discoverManagedKeys(?string $homeDirectory): array
    {
        if (! is_string($homeDirectory) || trim($homeDirectory) === '') {
            return [];
        }

        $sshDirectory = rtrim($homeDirectory, '\\/') . DIRECTORY_SEPARATOR . '.ssh';

        if (! is_dir($sshDirectory)) {
            return [];
        }

        $publicKeyPaths = glob($sshDirectory . DIRECTORY_SEPARATOR . '*.pub') ?: [];
        $managedKeys = [];

        foreach ($publicKeyPaths as $publicKeyPath) {
            if (! is_string($publicKeyPath) || ! is_file($publicKeyPath) || ! is_readable($publicKeyPath)) {
                continue;
            }

            $publicKey = trim((string) file_get_contents($publicKeyPath));

            if ($publicKey === '') {
                continue;
            }

            $privateKeyPath = Str::replaceLast('.pub', '', $publicKeyPath);
            $privateKeyPath = is_file($privateKeyPath) ? $privateKeyPath : null;
            $segments = preg_split('/\s+/', $publicKey, 3) ?: [];
            $fileName = pathinfo($publicKeyPath, PATHINFO_FILENAME);

            $managedKeys[$publicKey] = [
                'name' => $segments[2] ?? ($fileName !== '' ? $fileName : null),
                'public_key_path' => $publicKeyPath,
                'private_key_path' => $privateKeyPath,
                'comment' => $segments[2] ?? null,
                'key_type' => isset($segments[0]) ? Str::replaceStart('ssh-', '', $segments[0]) : null,
                'key_bits' => null,
            ];
        }

        return $managedKeys;
    }

    /**
     * @param  array<int, DirectSshKeyRecord>|null  $keys
     */
    protected function makeUserRecord(ConfiguredSshServer $server, array $attributes, ?array $keys = null): DirectSshUserRecord
    {
        $localUserKey = (string) ($attributes['manager_entry_id'] ?? $attributes['id'] ?? $attributes['username']);
        $user = new DirectSshUserRecord([
            'id' => $this->makeDirectUserId($server->key(), $localUserKey),
            'ssh_server_id' => $server->key(),
            'manager_entry_id' => $localUserKey,
            'username' => (string) ($attributes['username'] ?? ''),
            'name' => $attributes['name'] ?? null,
            'home_directory' => $attributes['home_directory'] ?? null,
            'comment' => $attributes['comment'] ?? null,
            'groups' => DirectSshUserRecord::normalizeList($attributes['groups'] ?? []),
            'owner_id' => $attributes['owner_id'] ?? null,
            'is_root' => (bool) ($attributes['is_root'] ?? false),
            'can_read_entries' => (bool) ($attributes['can_read_entries'] ?? true),
            'can_write_entries' => (bool) ($attributes['can_write_entries'] ?? false),
            'can_manage_entries' => (bool) ($attributes['can_manage_entries'] ?? false),
            'managed_directories' => DirectSshUserRecord::normalizeList($attributes['managed_directories'] ?? []),
            'permissions' => $attributes['permissions'] ?? [],
            'ssh_key_passphrase' => $attributes['ssh_key_passphrase'] ?? null,
        ]);

        $keys ??= [];
        $user->setAttribute('ssh_keys_count', count($keys));
        $user->setRelation('sshServer', $this->toServerRecord($server, []));
        $user->setRelation('sshKeys', Collection::make($keys));

        return $user;
    }

    protected function makeKeyRecord(Model $user, array $attributes): DirectSshKeyRecord
    {
        $publicKey = trim((string) ($attributes['public_key'] ?? ''));
        $isManaged = (bool) ($attributes['is_managed'] ?? false);
        $key = new DirectSshKeyRecord([
            'id' => (string) ($attributes['id'] ?? $this->makeDirectKeyId((string) $user->getKey(), $publicKey, $isManaged)),
            'ssh_user_id' => (string) ($attributes['ssh_user_id'] ?? $user->getKey()),
            'name' => $attributes['name'] ?? null,
            'public_key_path' => $attributes['public_key_path'] ?? null,
            'private_key_path' => $attributes['private_key_path'] ?? null,
            'public_key' => $publicKey,
            'comment' => $attributes['comment'] ?? null,
            'key_type' => $attributes['key_type'] ?? null,
            'key_bits' => $attributes['key_bits'] ?? null,
            'is_managed' => $isManaged,
        ]);

        $key->setRelation('sshUser', $user);

        return $key;
    }

    protected function toUserEntry(Model $user): SshEntryEntity
    {
        $keys = Collection::make($this->listKeys($user));
        $managedKey = $keys->first(fn (DirectSshKeyRecord $key): bool => (bool) $key->getAttribute('is_managed'));
        $authorizedKeys = $keys
            ->pluck('public_key')
            ->filter(fn (mixed $key): bool => is_string($key) && trim($key) !== '')
            ->map(fn (string $key): string => trim($key))
            ->unique()
            ->values()
            ->all();

        return new SshEntryEntity(
            id: (string) ($user->getAttribute('manager_entry_id') ?: $user->getKey()),
            username: (string) $user->getAttribute('username'),
            name: filled($user->getAttribute('name')) ? (string) $user->getAttribute('name') : null,
            homeDirectory: filled($user->getAttribute('home_directory')) ? (string) $user->getAttribute('home_directory') : null,
            keyPassphrase: filled($user->getAttribute('ssh_key_passphrase')) ? (string) $user->getAttribute('ssh_key_passphrase') : null,
            publicKeyPath: $managedKey?->getAttribute('public_key_path'),
            privateKeyPath: $managedKey?->getAttribute('private_key_path'),
            publicKey: $managedKey?->getAttribute('public_key'),
            authorizedKeys: $authorizedKeys,
            comment: filled($user->getAttribute('comment')) ? (string) $user->getAttribute('comment') : null,
            groups: DirectSshUserRecord::normalizeList($user->getAttribute('groups')),
            ownerId: filled($user->getAttribute('owner_id')) ? (string) $user->getAttribute('owner_id') : null,
            keyType: $managedKey?->getAttribute('key_type'),
            keyBits: $managedKey?->getAttribute('key_bits'),
            canReadEntries: (bool) ($user->getAttribute('can_read_entries') ?? true),
            canWriteEntries: (bool) ($user->getAttribute('can_write_entries') ?? false),
            canManageEntries: (bool) ($user->getAttribute('can_manage_entries') ?? false),
            managedDirectories: DirectSshUserRecord::normalizeList($user->getAttribute('managed_directories')),
            permissions: is_array($user->getAttribute('permissions')) ? $user->getAttribute('permissions') : [],
        );
    }

    protected function seededRepository(ConfiguredSshServer $server): ArraySshRepository
    {
        return new ArraySshRepository($this->scanEntries($server));
    }

    protected function findUserForRecord(Model $user, bool $shouldFail = false): ?DirectSshUserRecord
    {
        $server = $user->getRelationValue('sshServer') ?? $user->getAttribute('ssh_server_id');
        $resolvedUser = $this->findUser($server, (string) ($user->getAttribute('manager_entry_id') ?: $user->getKey()));

        if ($resolvedUser !== null) {
            return $resolvedUser;
        }

        if ($shouldFail) {
            throw ValidationException::withMessages(['user' => 'Unable to resolve the OS user.']);
        }

        return null;
    }

    protected function requireConfiguredServer(string | Model | ConfiguredSshServer | null $server): ConfiguredSshServer
    {
        $resolvedServer = $this->resolveConfiguredServer($server);

        if ($resolvedServer !== null) {
            return $resolvedServer;
        }

        throw ValidationException::withMessages(['server' => 'Unable to resolve the SSH server configuration.']);
    }

    protected function resolveConfiguredServer(string | Model | ConfiguredSshServer | null $server): ?ConfiguredSshServer
    {
        if ($server instanceof ConfiguredSshServer) {
            return $server;
        }

        if ($server instanceof Model) {
            if ($server instanceof ConfiguredSshServerRecord) {
                return $this->managerResolver->configuredServer((string) $server->getKey());
            }

            return $this->managerResolver->configuredServerFromModel($server);
        }

        if (is_string($server) && $server !== '') {
            return $this->managerResolver->configuredServer($server);
        }

        return $this->managerResolver->currentConfiguredServer();
    }

    protected function makeDirectKeyId(string $userId, string $publicKey, bool $isManaged = false): string
    {
        $keyHash = Str::substr(sha1(trim($publicKey)), 0, 16);

        return $userId . '::key::' . ($isManaged ? 'managed-' . $keyHash : $keyHash);
    }

    protected function makeDirectUserId(string $serverKey, string $userId): string
    {
        return $serverKey . '::' . $userId;
    }

    /**
     * @return array{0: ?string, 1: string}
     */
    protected function parseDirectUserKey(string $userKey): array
    {
        if (! str_contains($userKey, '::')) {
            return [null, $userKey];
        }

        $segments = explode('::', $userKey, 2);

        return [$segments[0], $segments[1]];
    }

    /**
     * @return array{0: ?string, 1: string}
     */
    protected function parseDirectKeyId(string $keyId): array
    {
        if (! str_contains($keyId, '::key::')) {
            return [null, $keyId];
        }

        $segments = explode('::key::', $keyId, 2);

        return [$segments[0], $segments[1]];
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
}