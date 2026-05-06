<?php

namespace ZPMPackages\LaravelSshManagement\Support\Records;

use ZPMPackages\LaravelSshManagement\Services\SshDirectDataService;

class ConfiguredSshServerRecord extends ArrayBackedRecord
{
    protected function casts(): array
    {
        return [
            'port' => 'integer',
            'is_current_system' => 'boolean',
            'ssh_users_count' => 'integer',
        ];
    }

    protected static function restoreDirectRecord(string $key): ?static
    {
        return app(SshDirectDataService::class)->findServer($key);
    }
}