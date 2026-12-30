<?php

namespace App\Domain\Administration\Concerns;

use App\Domain\Administration\Enums\Permission;
use App\Domain\Administration\Models\Division;
use App\Domain\Administration\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pembatas daftar yang sejalan dengan DivisionScopedPolicy.
 *
 * @phpstan-require-extends Model
 */
trait BelongsToDivision
{
    abstract public static function viewAllPermission(): Permission;

    /** @return BelongsTo<Division, $this> */
    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }

    /** @param Builder<self> $query */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if (! $user->checkPermissionTo(static::viewAllPermission()->value, 'web')) {
            // Tanpa divisi tidak ada yang terlihat.
            $query->where($this->qualifyColumn('division_id'), $user->division_id ?? 0);
        }
    }

    /**
     * ID divisi yang datanya boleh dilihat pengguna, untuk laporan yang menggabungkan beberapa tabel.
     *
     * @return Builder<Division>
     */
    public static function divisionsVisibleTo(User $user): Builder
    {
        return Division::query()->select('id')->unless(
            $user->checkPermissionTo(static::viewAllPermission()->value, 'web'),
            fn (Builder $query) => $query->whereKey($user->division_id ?? 0),
        );
    }
}
