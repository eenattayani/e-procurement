<?php

namespace App\Filament\Admin\Reports;

use App\Domain\Budget\Models\Budget;
use App\Domain\Contract\Models\Contract;
use App\Domain\Invoicing\Models\Invoice;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Reporting\Metric;
use App\Domain\Reporting\ReportFilter;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Vendor\Models\Vendor;
use App\Filament\Admin\Pages\ViewReport;
use App\Filament\Admin\Resources\Budgets\BudgetResource;
use App\Filament\Admin\Resources\Contracts\ContractResource;
use App\Filament\Admin\Resources\Invoices\InvoiceResource;
use App\Filament\Admin\Resources\PurchaseOrders\PurchaseOrderResource;
use App\Filament\Admin\Resources\Requisitions\RequisitionResource;
use App\Filament\Admin\Resources\Sourcing\SourcingResource;
use App\Filament\Admin\Resources\Tenders\TenderResource;
use App\Filament\Admin\Resources\Vendors\VendorResource;
use Illuminate\Database\Eloquent\Model;

/** Tautan dari angka ke laporannya, dan dari baris laporan ke dokumennya. */
final class ReportLink
{
    public static function metric(Metric $metric): string
    {
        return self::report($metric->report, $metric->filter);
    }

    public static function report(string $key, ReportFilter $filter): string
    {
        return ViewReport::getUrl(['report' => $key, 'filter' => $filter->toArray() ?: ['segment' => '']]);
    }

    /** Hak buka dokumennya tetap diperiksa di halaman dokumen itu. */
    public static function document(Model $row): ?string
    {
        $resource = match (true) {
            $row instanceof PurchaseRequisition => RequisitionResource::class,
            $row instanceof SourcingPackage => $row->isTender() ? TenderResource::class : SourcingResource::class,
            $row instanceof PurchaseOrder => PurchaseOrderResource::class,
            $row instanceof Contract => ContractResource::class,
            $row instanceof Budget => BudgetResource::class,
            $row instanceof Vendor => VendorResource::class,
            $row instanceof Invoice => InvoiceResource::class,
            default => null,
        };

        return $resource !== null && $resource::canAccess() ? $resource::getUrl('view', ['record' => $row]) : null;
    }
}
