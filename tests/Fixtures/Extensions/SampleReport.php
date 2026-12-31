<?php

namespace Tests\Fixtures\Extensions;

use App\Domain\Administration\Enums\Permission;
use App\Domain\Administration\Models\User;
use App\Domain\Master\Models\Unit;
use App\Domain\Reporting\Report;
use App\Domain\Reporting\ReportColumn;
use App\Domain\Reporting\ReportFilter;
use Illuminate\Database\Eloquent\Builder;

class SampleReport extends Report
{
    public function key(): string
    {
        return 'sample';
    }

    public function label(): string
    {
        return 'Laporan contoh';
    }

    public function description(): string
    {
        return 'Daftar satuan';
    }

    protected function authorized(User $user): bool
    {
        return $user->checkPermissionTo(Permission::MasterView->value, 'web');
    }

    public function columns(User $user, ReportFilter $filter): array
    {
        return [ReportColumn::text('name', 'Nama')];
    }

    protected function rows(User $user, ReportFilter $filter): Builder
    {
        return Unit::query();
    }
}
