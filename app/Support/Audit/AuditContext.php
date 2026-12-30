<?php

namespace App\Support\Audit;

use Closure;
use Illuminate\Database\Eloquent\Model;

/** Menyimpan pelaku Action yang sedang berjalan agar audit tidak bergantung pada sesi. */
class AuditContext
{
    /** @var list<?Model> */
    private array $actors = [];

    public function actor(): ?Model
    {
        return $this->actors === [] ? null : $this->actors[array_key_last($this->actors)];
    }

    public function hasActor(): bool
    {
        return $this->actors !== [];
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function actingAs(?Model $actor, Closure $callback): mixed
    {
        $this->actors[] = $actor;

        try {
            return $callback();
        } finally {
            array_pop($this->actors);
        }
    }
}
