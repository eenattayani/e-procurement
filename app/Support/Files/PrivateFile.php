<?php

namespace App\Support\Files;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * @property int $id
 * @property string $uuid
 * @property string $disk
 * @property string $path
 * @property string $original_name
 * @property string $mime
 * @property int $size
 * @property string $sha256
 * @property string $collection
 * @property bool $is_sealed Isinya terenkripsi dan hanya dibaca lewat SealedBidReader
 */
class PrivateFile extends Model
{
    protected $fillable = ['uuid', 'disk', 'path', 'original_name', 'mime', 'size', 'sha256', 'collection'];

    protected $attributes = ['is_sealed' => false];

    protected function casts(): array
    {
        return ['is_sealed' => 'boolean'];
    }

    /** @return MorphTo<Model, $this> */
    public function owner(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return MorphTo<Model, $this> */
    public function uploader(): MorphTo
    {
        return $this->morphTo();
    }

    public function url(): string
    {
        return route('files.download', $this->uuid);
    }
}
