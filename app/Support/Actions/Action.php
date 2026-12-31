<?php

namespace App\Support\Actions;

use App\Support\Audit\Audit;
use App\Support\Audit\AuditContext;
use App\Support\Extensions\DocumentStatusChanged;
use App\Support\Extensions\StatusChange;
use App\Support\Extensions\TransitionGuard;
use App\Support\Modules\Module;
use App\Support\Modules\Modules;
use BackedEnum;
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

    /**
     * Satu pintu perubahan status dokumen, dipanggil setelah transisinya dinyatakan sah. Penjaga dari Extensions dapat
     * menolaknya, dan peristiwanya dikirim setelah transaksi selesai (docs/EXTENSIONS.md).
     *
     * @param  array<string, mixed>  $properties
     */
    protected function applyStatus(Model $document, BackedEnum $from, BackedEnum $to, string $event, array $properties = []): void
    {
        $change = new StatusChange($document, (string) $from->value, (string) $to->value, $event, app(AuditContext::class)->actor());

        /** @var TransitionGuard $guard */
        foreach (app()->tagged(TransitionGuard::class) as $guard) {
            $guard->check($change);
        }

        $document->forceFill(['status' => $to])->save();
        Audit::record($event, $document, ['status' => $from->value], ['status' => $to->value], $properties);
        DocumentStatusChanged::dispatch($change);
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
