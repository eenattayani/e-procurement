<?php

namespace App\Support\Templates;

use App\Support\Audit\Auditable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property TemplateCode $code
 * @property string $channel
 * @property int $version
 * @property string $subject
 * @property string $body
 * @property bool $is_active
 */
class DocumentTemplate extends Model
{
    use Auditable;

    protected $fillable = ['code', 'channel', 'version', 'subject', 'body', 'is_active', 'created_by'];

    protected function casts(): array
    {
        return ['code' => TemplateCode::class, 'is_active' => 'boolean', 'version' => 'integer'];
    }

    protected function auditedAttributes(): array
    {
        return ['code', 'channel', 'version', 'subject', 'body', 'is_active'];
    }
}
