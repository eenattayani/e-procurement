<?php

namespace App\Domain\Reporting\Models;

use App\Domain\Administration\Models\User;
use App\Domain\Reporting\Enums\ExportFormat;
use App\Domain\Reporting\Enums\ExportStatus;
use App\Domain\Reporting\Report;
use App\Domain\Reporting\ReportFilter;
use App\Domain\Reporting\ReportRegistry;
use App\Support\Files\PrivateFile;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphOne;

/**
 * @property int $id
 * @property int $user_id
 * @property string $report
 * @property ExportFormat $format
 * @property array<string, string|int> $filters
 * @property ExportStatus $status
 * @property int|null $row_count
 * @property string|null $error
 * @property CarbonImmutable|null $completed_at
 * @property CarbonImmutable $created_at
 * @property-read User $user
 * @property-read PrivateFile|null $file
 */
class ReportExport extends Model
{
    protected $guarded = ['*'];

    protected $attributes = ['row_count' => null, 'error' => null, 'completed_at' => null];

    protected function casts(): array
    {
        return ['format' => ExportFormat::class, 'status' => ExportStatus::class, 'filters' => 'array', 'completed_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return MorphOne<PrivateFile, $this> */
    public function file(): MorphOne
    {
        return $this->morphOne(PrivateFile::class, 'owner');
    }

    /** Null bila laporannya tidak ada lagi, misalnya setelah pembaruan. */
    public function definition(): ?Report
    {
        return app(ReportRegistry::class)->find($this->report);
    }

    public function filter(): ReportFilter
    {
        return ReportFilter::fromArray($this->filters);
    }

    public function label(): string
    {
        return $this->definition()?->label() ?? $this->report;
    }
}
