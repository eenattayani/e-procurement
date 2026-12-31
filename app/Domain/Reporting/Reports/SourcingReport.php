<?php

namespace App\Domain\Reporting\Reports;

use App\Domain\Administration\Models\User;
use App\Domain\Evaluation\Enums\AwardStatus;
use App\Domain\Reporting\Enums\ColumnTotal;
use App\Domain\Reporting\MatchingLines;
use App\Domain\Reporting\Report;
use App\Domain\Reporting\ReportColumn;
use App\Domain\Reporting\ReportFilter;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Enums\SourcingType;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Support\Modules\Module;
use App\Support\Modules\Modules;
use App\Support\Settings\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Tidak memuat jumlah maupun isi penawaran, karena keduanya tersegel sebelum pembukaan (PRD 4.6). */
class SourcingReport extends Report
{
    public function key(): string
    {
        return 'sourcing';
    }

    public function label(): string
    {
        return __('RFQ dan tender');
    }

    public function description(): string
    {
        return __('Paket menurut tanggal dibuat. Nilai pemenang sebelum pajak, terisi setelah penetapannya disetujui.');
    }

    protected function authorized(User $user): bool
    {
        return Gate::forUser($user)->allows('viewAny', SourcingPackage::class);
    }

    public function segments(User $user): array
    {
        $types = $this->withTenders() ? SourcingType::cases() : [SourcingType::Rfq];
        $segments = [
            'running' => __('Sedang berjalan'), 'awaiting_opening' => __('Ditutup, belum dibuka'), 'rfq' => __('Semua RFQ'),
            ...($this->withTenders() ? ['tender' => __('Semua tender'), 'tender_running' => __('Tender aktif')] : []),
        ];

        foreach ($types as $type) {
            foreach (SourcingStatus::options($type) as $status => $label) {
                $segments["{$type->value}.{$status}"] = "{$type->label()}: {$label}";
            }
        }

        return $segments;
    }

    public function columns(User $user, ReportFilter $filter): array
    {
        $timezone = app(Settings::class)->timezone();

        return [
            ReportColumn::text('number', __('Nomor')), self::createdColumn(__('Dibuat')),
            ReportColumn::text('type', __('Jenis'), fn (SourcingPackage $row): string => $row->type->label()),
            ReportColumn::text('title', __('Judul')),
            ReportColumn::date('submission_deadline', __('Batas penawaran'), fn (SourcingPackage $row): ?string => $row->submission_deadline?->timezone($timezone)->toDateString()),
            ReportColumn::number('participants_count', __('Peserta diikutkan'), ColumnTotal::Sum),
            ReportColumn::text('winners', __('Pemenang')),
            ReportColumn::money('amount', __('Nilai pemenang')), ReportColumn::status(),
        ];
    }

    protected function rows(User $user, ReportFilter $filter): Builder
    {
        $lines = MatchingLines::sourcingItems($filter)->whereColumn('si.package_id', 'sourcing_packages.id');
        $awards = fn () => DB::table('awards')->whereColumn('awards.package_id', 'sourcing_packages.id')->where('awards.status', AwardStatus::Approved->value);

        $query = SourcingPackage::query()->visibleTo($user)->select('sourcing_packages.*')
            ->withCount('participants')
            ->selectSub($awards()->join('vendors', 'vendors.id', '=', 'awards.vendor_id')->selectRaw("GROUP_CONCAT(vendors.name ORDER BY vendors.name SEPARATOR ', ')"), 'winners')
            ->selectSub($filter->splitsAmounts()
                ? (clone $lines)->join('award_items as ai', 'ai.sourcing_item_id', '=', 'si.id')->join('awards', 'awards.id', '=', 'ai.award_id')
                    ->where('awards.status', AwardStatus::Approved->value)->selectRaw('COALESCE(ROUND(SUM(ai.total * ss.quantity / si.quantity), 2), 0)')
                : $awards()->selectRaw('COALESCE(SUM(awards.total), 0)'), 'amount')
            ->unless($this->withTenders(), fn (Builder $q) => $q->where('type', SourcingType::Rfq))
            ->when($filter->splitsAmounts(), fn (Builder $q) => $q->whereExists($lines));

        $this->segment($query, $filter->segment);

        return $this->createdWithin($query, $filter)->orderByDesc('id');
    }

    /** @param Builder<SourcingPackage> $query */
    private function segment(Builder $query, ?string $segment): void
    {
        $running = [SourcingStatus::Published, SourcingStatus::Closed, SourcingStatus::SubmissionClosed, SourcingStatus::Opened, SourcingStatus::Evaluation, SourcingStatus::AwardApproval, SourcingStatus::Objection];

        match ($segment) {
            null => $query,
            'rfq', 'tender' => $query->where('type', $segment),
            'running' => $query->where(fn (Builder $q) => $q->whereIn('status', $running)->orWhere(fn (Builder $tender) => $tender->where(['type' => SourcingType::Tender, 'status' => SourcingStatus::Awarded]))),
            // Tender yang pemenangnya disetujui masih berjalan sampai diumumkan dan masa sanggahnya selesai.
            'tender_running' => $query->where('type', SourcingType::Tender)->whereIn('status', [...$running, SourcingStatus::Awarded]),
            'awaiting_opening' => $query->whereIn('status', [SourcingStatus::Closed, SourcingStatus::SubmissionClosed]),
            // Gabungan jenis dan status, misalnya rfq.published.
            default => $query->where(array_combine(['type', 'status'], array_pad(explode('.', $segment, 2), 2, ''))),
        };
    }

    private function withTenders(): bool
    {
        return app(Modules::class)->isEnabled(Module::Tendering);
    }
}
