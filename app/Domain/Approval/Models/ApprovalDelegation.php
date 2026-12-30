<?php

namespace App\Domain\Approval\Models;

use App\Domain\Administration\Models\User;
use App\Domain\Approval\Enums\ApprovalDocumentType;
use App\Support\Audit\Auditable;
use App\Support\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Wewenang tidak berantai: penerima delegasi tidak dapat meneruskannya.
 *
 * @property int $id
 * @property int $delegator_id
 * @property int $delegate_id
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $ends_at
 * @property ApprovalDocumentType|null $document_type Null berarti semua dokumen
 * @property string $reason
 * @property Carbon|null $revoked_at
 */
class ApprovalDelegation extends Model
{
    use Auditable;

    protected $fillable = ['delegate_id', 'starts_at', 'ends_at', 'document_type', 'reason'];

    protected $attributes = ['document_type' => null, 'revoked_at' => null];

    protected function casts(): array
    {
        return [
            'starts_at' => 'immutable_date:Y-m-d', 'ends_at' => 'immutable_date:Y-m-d',
            'document_type' => ApprovalDocumentType::class, 'revoked_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function delegator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delegator_id');
    }

    /** @return BelongsTo<User, $this> */
    public function delegate(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delegate_id');
    }

    /** @param Builder<self> $query */
    public function scopeInEffect(Builder $query): void
    {
        $today = self::today();
        $query->whereNull('revoked_at')->where('starts_at', '<=', $today)->where('ends_at', '>=', $today);
    }

    /** Hari ini menurut zona waktu pengaturan. */
    public static function today(): string
    {
        return now(app(Settings::class)->timezone())->toDateString();
    }

    /** @return array{label: string, color: string} */
    public function state(): array
    {
        $today = self::today();

        return match (true) {
            $this->revoked_at !== null => ['label' => __('Dicabut'), 'color' => 'gray'],
            $this->ends_at->toDateString() < $today => ['label' => __('Selesai'), 'color' => 'gray'],
            $this->starts_at->toDateString() > $today => ['label' => __('Terjadwal'), 'color' => 'info'],
            default => ['label' => __('Berlaku'), 'color' => 'success'],
        };
    }

    public function isRevocable(): bool
    {
        return $this->revoked_at === null && $this->ends_at->toDateString() >= self::today();
    }

    protected function auditedAttributes(): array
    {
        return ['delegator_id', 'delegate_id', 'starts_at', 'ends_at', 'document_type', 'reason', 'revoked_at'];
    }
}
