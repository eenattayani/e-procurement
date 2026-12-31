<?php

namespace App\Domain\Reporting\Reports;

use App\Domain\Administration\Models\User;
use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Models\Contract;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Reporting\MatchingLines;
use App\Domain\Reporting\Report;
use App\Domain\Reporting\ReportColumn;
use App\Domain\Reporting\ReportFilter;
use App\Support\CustomFields\CustomFieldEntity;
use App\Support\Modules\Module;
use App\Support\Settings\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ContractReport extends Report
{
    public function key(): string
    {
        return 'contracts';
    }

    public function label(): string
    {
        return __('Kontrak');
    }

    public function description(): string
    {
        return __('Kontrak yang masa berlakunya mengenai periode terpilih. Nilai kontrak tidak dibagi per divisi atau kategori.');
    }

    public function module(): Module
    {
        return Module::Contract;
    }

    protected function authorized(User $user): bool
    {
        return Gate::forUser($user)->allows('viewAny', Contract::class);
    }

    public function segments(User $user): array
    {
        return ['expiring' => __('Aktif, berakhir dalam :days hari', ['days' => self::expiringDays()]), ...ContractStatus::options()];
    }

    public function customFieldEntity(): CustomFieldEntity
    {
        return CustomFieldEntity::Contract;
    }

    /** Pengingat terjauh menjadi ukuran "akan berakhir", sehingga dashboard dan pengingat sejalan. */
    public static function expiringDays(): int
    {
        return max(array_map(intval(...), explode(',', app(Settings::class)->string('contract.reminder_days'))));
    }

    public function columns(User $user, ReportFilter $filter): array
    {
        return [
            ReportColumn::text('number', __('Nomor')), ReportColumn::text('title', __('Judul')),
            ReportColumn::text('vendor', __('Vendor'), fn (Contract $row): ?string => $row->vendor?->name),
            ReportColumn::date('starts_at', __('Mulai')), ReportColumn::date('ends_at', __('Berakhir')),
            ReportColumn::money('original_amount', __('Nilai awal')), ReportColumn::money('amount', __('Nilai sekarang')), ReportColumn::money('ordered_amount', __('Sudah menjadi PO')),
            ReportColumn::status(),
        ];
    }

    protected function rows(User $user, ReportFilter $filter): Builder
    {
        $today = Contract::today();
        $query = Contract::query()->with('vendor')->select('contracts.*')->selectRaw('contracts.value as original_amount, contracts.current_value as amount')
            ->selectSub(DB::table('purchase_orders')->whereColumn('contract_id', 'contracts.id')->whereIn('status', array_column(OrderStatus::committing(), 'value'))->selectRaw('COALESCE(SUM(total), 0)'), 'ordered_amount')
            ->when($filter->from, fn (Builder $q) => $q->where('ends_at', '>=', $filter->from?->toDateString()))
            ->when($filter->to, fn (Builder $q) => $q->where('starts_at', '<=', $filter->to?->toDateString()));

        match ($filter->segment) {
            null => $query,
            'expiring' => $query->where('status', ContractStatus::Active)->whereBetween('ends_at', [$today, now()->parse($today)->addDays(self::expiringDays())->toDateString()]),
            default => $query->where('status', $filter->segment),
        };

        if ($filter->splitsAmounts()) {
            $query->where(fn (Builder $q) => $q
                ->whereExists(MatchingLines::orderAllocations($filter)->join('purchase_orders as po', 'po.id', '=', 'oi.purchase_order_id')->whereColumn('po.contract_id', 'contracts.id'))
                ->orWhereExists(MatchingLines::sourcingItems($filter)->join('award_items as ai', 'ai.sourcing_item_id', '=', 'si.id')->whereColumn('ai.award_id', 'contracts.award_id')));
        }

        return $query->orderBy('ends_at')->orderBy('id');
    }
}
