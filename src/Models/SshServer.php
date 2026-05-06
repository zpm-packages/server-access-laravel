<?php

namespace ZPMPackages\LaravelSshManagement\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SshServer extends Model
{
    use HasUlids;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'name',
        'host',
        'port',
        'operating_system',
        'manager_username',
        'is_current_system',
    ];

    protected function casts(): array
    {
        return [
            'port' => 'integer',
            'is_current_system' => 'boolean',
        ];
    }

    public function sshUsers(): HasMany
    {
        return $this->hasMany(config('ssh-management.models.user', SshUser::class), 'ssh_server_id')->orderBy('username');
    }
}