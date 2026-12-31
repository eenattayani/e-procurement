<?php

namespace App\Support\Imports;

use App\Domain\Administration\Models\User;
use App\Support\Files\PrivateFile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $type
 * @property int $total
 * @property int $success
 * @property int $failed
 * @property ImportStatus $status
 * @property int $processed_row Nomor baris terakhir yang sudah diproses
 * @property string|null $error
 * @property int $created_by
 * @property int|null $started_by
 * @property Carbon|null $completed_at
 * @property Carbon $created_at
 */
class ImportBatch extends Model
{
    protected $guarded = ['*'];

    protected $attributes = ['status' => 'completed', 'total' => 0, 'success' => 0, 'failed' => 0, 'processed_row' => 0, 'error' => null, 'started_by' => null, 'completed_at' => null];

    protected function casts(): array
    {
        return ['status' => ImportStatus::class, 'completed_at' => 'datetime'];
    }

    /** @return MorphTo<Model, $this> */
    public function target(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return HasMany<ImportFailure, $this> */
    public function failures(): HasMany
    {
        return $this->hasMany(ImportFailure::class, 'batch_id')->orderBy('row_number');
    }

    /** @return MorphOne<PrivateFile, $this> */
    public function file(): MorphOne
    {
        return $this->morphOne(PrivateFile::class, 'owner');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> Pelaku yang tercatat sebagai pembuat datanya */
    public function starter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by');
    }
}
