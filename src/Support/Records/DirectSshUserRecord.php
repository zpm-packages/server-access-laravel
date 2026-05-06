<?php

namespace ZPMPackages\LaravelSshManagement\Support\Records;

use ZPMPackages\LaravelSshManagement\Services\SshDirectDataService;

class DirectSshUserRecord extends ArrayBackedRecord
{
    protected function casts(): array
    {
        return [
            'groups' => 'array',
            'is_root' => 'boolean',
            'can_read_entries' => 'boolean',
            'can_write_entries' => 'boolean',
            'can_manage_entries' => 'boolean',
            'managed_directories' => 'array',
            'permissions' => 'array',
            'ssh_keys_count' => 'integer',
        ];
    }

    public function isRootUser(): bool
    {
        $normalizedUsername = strtolower(trim((string) $this->getAttribute('username')));
        $normalizedGroups = array_map(
            static fn (string $group): string => strtolower(trim($group)),
            self::normalizeList($this->getAttribute('groups') ?? []),
        );

        return (bool) $this->getAttribute('is_root')
            || ($normalizedUsername === 'root')
            || ($normalizedUsername === 'administrator')
            || in_array('administrators', $normalizedGroups, true);
    }

    /**
     * @return array<int, string>
     */
    public static function normalizeList(array | string | null $values): array
    {
        if ($values === null) {
            return [];
        }

        if (is_string($values)) {
            $decoded = json_decode($values, true);

            if (is_array($decoded)) {
                $values = $decoded;
            } else {
                $values = preg_split('/\s*,\s*|\r\n|\r|\n/', $values, flags: PREG_SPLIT_NO_EMPTY) ?: [];
            }
        }

        return array_values(array_filter(array_map(
            static fn (mixed $value): string => trim((string) $value),
            $values,
        )));
    }

    protected static function restoreDirectRecord(string $key): ?static
    {
        return app(SshDirectDataService::class)->findUserByKey($key);
    }
}