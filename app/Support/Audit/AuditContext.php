<?php

namespace App\Support\Audit;

use Closure;
use Illuminate\Database\Eloquent\Model;

/** Menyimpan pelaku Action yang sedang berjalan agar audit tidak bergantung pada sesi. */
class AuditContext
{
    /** @var list<?Model> */
    private array $actors = [];

    /** @var list<?int> Pemberi delegasi untuk setiap pelaku di atas */
    private array $principals = [];

    public function actor(): ?Model
    {
        return $this->actors === [] ? null : $this->actors[array_key_last($this->actors)];
    }

    /** Pengguna yang diwakili pelaku saat memutuskan lewat delegasi. */
    public function onBehalfOf(): ?int
    {
        return $this->principals === [] ? null : $this->principals[array_key_last($this->principals)];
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
    public function actingAs(?Model $actor, Closure $callback, ?int $onBehalfOf = null): mixed
    {
        // Action di dalam Action oleh pelaku yang sama tetap membawa pemberi delegasinya.
        $inherited = $this->actors !== [] && $actor !== null && $this->actor()?->is($actor) ? $this->onBehalfOf() : null;

        $this->actors[] = $actor;
        $this->principals[] = $onBehalfOf ?? $inherited;

        try {
            return $callback();
        } finally {
            array_pop($this->actors);
            array_pop($this->principals);
        }
    }
}
