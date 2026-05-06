<?php

namespace ZPMPackages\LaravelSshManagement\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SshUser extends Model
{
    use HasUlids;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'ssh_server_id',
        'manager_entry_id',
        'username',
        'name',
        'home_directory',
        'comment',
        'groups',
        'owner_id',
        'is_root',
        'can_read_entries',
        'can_write_entries',
        'can_manage_entries',
        'managed_directories',
        'permissions',
    ];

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
        ];
    }

    public function sshKeys(): HasMany
    {
        return $this->hasMany(config('ssh-management.models.key', SshKey::class), 'ssh_user_id')->orderBy('created_at');
    }

    public function sshServer(): BelongsTo
    {
        return $this->belongsTo(config('ssh-management.models.server', SshServer::class), 'ssh_server_id');
    }

    public function isRootUser(): bool
    {
        $normalizedUsername = strtolower(trim((string) $this->username));
        $normalizedGroups = array_map(
            static fn (string $group): string => strtolower(trim($group)),
            self::normalizeList($this->groups ?? []),
        );

        return (bool) $this->is_root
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
}