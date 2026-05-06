<?php

namespace ZPMPackages\LaravelSshManagement\Support\Records;

use Illuminate\Database\Eloquent\Model;

abstract class ArrayBackedRecord extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];

    protected $keyType = 'string';

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $this->exists = true;
        $this->wasRecentlyCreated = false;
    }

    public function newQueryForRestoration($ids): ArrayBackedRecordQuery
    {
        return new ArrayBackedRecordQuery(static::class, fn () => static::restoreDirectRecord((string) $ids));
    }

    protected static function restoreDirectRecord(string $key): ?static
    {
        return null;
    }
}