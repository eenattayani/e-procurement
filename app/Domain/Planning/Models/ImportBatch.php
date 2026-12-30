<?php

namespace App\Domain\Planning\Models;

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
 * @property int $created_by
 * @property Carbon $created_at
 */
class ImportBatch extends Model
{
    protected $guarded = ['*'];

    protected $attributes = ['total' => 0, 'success' => 0, 'failed' => 0];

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
}
