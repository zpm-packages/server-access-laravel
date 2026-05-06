<?php

namespace ZPMPackages\LaravelSshManagement\Support\Records;

use ZPMPackages\LaravelSshManagement\Services\SshDirectDataService;

class DirectSshKeyRecord extends ArrayBackedRecord
{
    protected function casts(): array
    {
        return [
            'key_bits' => 'integer',
            'is_managed' => 'boolean',
        ];
    }

    protected static function restoreDirectRecord(string $key): ?static
    {
        return app(SshDirectDataService::class)->findKeyByKey($key);
    }
}