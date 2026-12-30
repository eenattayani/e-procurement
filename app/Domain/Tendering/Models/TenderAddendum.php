<?php

namespace App\Domain\Tendering\Models;

use App\Domain\Administration\Models\User;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Support\Files\PrivateFile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/**
 * Perubahan dokumen setelah tender dipublikasikan. Tidak dapat diubah, hanya disusul addendum berikutnya.
 *
 * @property int $id
 * @property int $package_id
 * @property int $number
 * @property string $title
 * @property string $content
 * @property int $published_by
 * @property Carbon $created_at
 */
class TenderAddendum extends Model
{
    protected $table = 'tender_addenda';

    protected $fillable = ['title', 'content'];

    protected function casts(): array
    {
        return ['number' => 'integer'];
    }

    /** @return BelongsTo<SourcingPackage, $this> */
    public function package(): BelongsTo
    {
        return $this->belongsTo(SourcingPackage::class, 'package_id');
    }

    /** @return BelongsTo<User, $this> */
    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    /** @return MorphMany<PrivateFile, $this> */
    public function files(): MorphMany
    {
        return $this->morphMany(PrivateFile::class, 'owner');
    }
}
