<?php

namespace App\Support\Actions;

use App\Support\Audit\AuditContext;
use App\Support\Modules\Module;
use App\Support\Modules\Modules;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * Satu-satunya pintu tulis untuk UI, API, impor, dan seeder.
 */
abstract class Action
{
    /** Modul opsional pemilik Action ini. Null berarti fitur inti. */
    protected function module(): ?Module
    {
        return null;
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    protected function transact(?Model $actor, Closure $callback): mixed
    {
        if ($module = $this->module()) {
            app(Modules::class)->ensureEnabled($module);
        }

        return app(AuditContext::class)->actingAs(
            $actor,
            fn (): mixed => DB::transaction($callback, attempts: 3),
        );
    }

    protected function authorize(Authenticatable $actor, string $ability, mixed $arguments = []): void
    {
        Gate::forUser($actor)->authorize($ability, $arguments);
    }

    /**
     * Kode master disimpan dalam huruf besar agar pencarian dan keunikannya konsisten.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function normalizeCode(array $data): array
    {
        if (is_string($data['code'] ?? null)) {
            $data['code'] = Str::upper(trim($data['code']));
        }

        return $data;
    }

    /** @return list<string> */
    protected function codeRules(int $max): array
    {
        return ['string', "max:{$max}", 'regex:/^[A-Z0-9][A-Z0-9\-.\/]*$/'];
    }
}
