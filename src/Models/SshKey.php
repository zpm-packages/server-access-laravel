<?php

namespace ZPMPackages\LaravelSshManagement\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SshKey extends Model
{
    use HasUlids;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $table = 'ssh_keys';

    protected $fillable = [
        'id',
        'ssh_user_id',
        'name',
        'public_key_path',
        'private_key_path',
        'public_key',
        'comment',
        'key_type',
        'key_bits',
        'is_managed',
    ];

    protected function casts(): array
    {
        return [
            'key_bits' => 'integer',
            'is_managed' => 'boolean',
        ];
    }

    public function sshUser(): BelongsTo
    {
        return $this->belongsTo(config('ssh-management.models.user', SshUser::class), 'ssh_user_id');
    }
}