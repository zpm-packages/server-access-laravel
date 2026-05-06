<?php

namespace ZPMPackages\LaravelSshManagement\Support\Records;

use Closure;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;

class ArrayBackedRecordQuery
{
    public function __construct(
        protected string $modelClass,
        protected Closure $resolver,
    ) {}

    public function useWritePdo(): static
    {
        return $this;
    }

    public function firstOrFail(): ArrayBackedRecord
    {
        $record = ($this->resolver)();

        if ($record instanceof ArrayBackedRecord) {
            return $record;
        }

        throw (new ModelNotFoundException())->setModel($this->modelClass);
    }

    public function get(): Collection
    {
        $record = ($this->resolver)();

        if ($record instanceof Collection) {
            return $record;
        }

        if ($record instanceof ArrayBackedRecord) {
            return collect([$record]);
        }

        return collect();
    }
}