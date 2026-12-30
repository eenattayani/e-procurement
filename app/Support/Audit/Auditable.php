<?php

namespace App\Support\Audit;

use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/** Mencatat nilai sebelum dan sesudah untuk atribut yang didaftarkan model. */
trait Auditable
{
    use LogsActivity;

    /** @return list<string> */
    abstract protected function auditedAttributes(): array;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly($this->auditedAttributes())
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }
}
