<?php

namespace App\Support\Numbering;

use App\Support\Audit\Auditable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property DocumentType $document_type
 * @property string $pattern
 * @property ResetPeriod $reset_period
 * @property int $padding
 */
class DocumentNumberFormat extends Model
{
    use Auditable;

    protected $fillable = ['document_type', 'pattern', 'reset_period', 'padding'];

    protected function casts(): array
    {
        return ['document_type' => DocumentType::class, 'reset_period' => ResetPeriod::class, 'padding' => 'integer'];
    }

    public function render(int $sequence, CarbonInterface $date): string
    {
        return strtr($this->pattern, [
            '{YYYY}' => $date->format('Y'),
            '{YY}' => $date->format('y'),
            '{MM}' => $date->format('m'),
            '{SEQ}' => str_pad((string) $sequence, $this->padding, '0', STR_PAD_LEFT),
        ]);
    }

    protected function auditedAttributes(): array
    {
        return ['document_type', 'pattern', 'reset_period', 'padding'];
    }
}
