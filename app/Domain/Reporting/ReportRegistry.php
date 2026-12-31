<?php

namespace App\Domain\Reporting;

use App\Domain\Administration\Models\User;
use App\Domain\Reporting\Reports\BudgetReport;
use App\Domain\Reporting\Reports\ContractReport;
use App\Domain\Reporting\Reports\CycleTimeReport;
use App\Domain\Reporting\Reports\InvoiceReport;
use App\Domain\Reporting\Reports\OrderReport;
use App\Domain\Reporting\Reports\PayablesReport;
use App\Domain\Reporting\Reports\PlanRealizationReport;
use App\Domain\Reporting\Reports\RequisitionReport;
use App\Domain\Reporting\Reports\SavingsReport;
use App\Domain\Reporting\Reports\SourcingReport;
use App\Domain\Reporting\Reports\VendorReport;

/** Daftar laporan yang dikenal. Extensions klien dapat menambah laporannya sendiri lewat register(). */
class ReportRegistry
{
    /** @var array<string, Report> */
    private array $reports = [];

    public function __construct()
    {
        foreach ([
            RequisitionReport::class, SourcingReport::class, OrderReport::class, ContractReport::class, BudgetReport::class, VendorReport::class, InvoiceReport::class,
            CycleTimeReport::class, SavingsReport::class, PayablesReport::class, PlanRealizationReport::class,
        ] as $class) {
            $this->register(app($class));
        }
    }

    public function register(Report $report): void
    {
        $this->reports[$report->key()] = $report;
    }

    public function find(string $key): ?Report
    {
        return $this->reports[$key] ?? null;
    }

    /** @return list<Report> Yang tampil di menu laporan bagi pengguna ini */
    public function visibleTo(User $user): array
    {
        return array_values(array_filter($this->reports, fn (Report $report): bool => $report->isListed() && $report->canView($user)));
    }
}
