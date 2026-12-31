<?php

namespace App\Domain\Reporting;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Baris dokumen yang cocok dengan saringan divisi dan kategori. Semua laporan memakai pencocokan yang sama. */
final class MatchingLines
{
    /** Item PR beserta PR-nya: `pi` dan `pr`. */
    public static function requisitionItems(ReportFilter $filter): Builder
    {
        return self::constrain(DB::table('purchase_requisition_items as pi')->join('purchase_requisitions as pr', 'pr.id', '=', 'pi.requisition_id'), $filter);
    }

    /** Bagian baris PO menurut item PR asalnya: `a` alokasi, `oi` baris PO. */
    public static function orderAllocations(ReportFilter $filter): Builder
    {
        return self::constrain(DB::table('purchase_order_item_allocations as a')
            ->join('purchase_order_items as oi', 'oi.id', '=', 'a.po_item_id')
            ->join('purchase_requisition_items as pi', 'pi.id', '=', 'a.pr_item_id')
            ->join('purchase_requisitions as pr', 'pr.id', '=', 'pi.requisition_id'), $filter);
    }

    /** Bagian baris paket menurut item PR asalnya: `si` item paket, `ss` sumbernya. */
    public static function sourcingItems(ReportFilter $filter): Builder
    {
        return self::constrain(DB::table('sourcing_items as si')
            ->join('sourcing_item_sources as ss', 'ss.sourcing_item_id', '=', 'si.id')
            ->join('purchase_requisition_items as pi', 'pi.id', '=', 'ss.pr_item_id')
            ->join('purchase_requisitions as pr', 'pr.id', '=', 'pi.requisition_id'), $filter);
    }

    private static function constrain(Builder $query, ReportFilter $filter): Builder
    {
        return $query->when($filter->divisionId, fn (Builder $q, int $id) => $q->where('pr.division_id', $id))
            ->when($filter->categoryId !== null, fn (Builder $q) => $q->whereIn('pi.category_id', $filter->categoryIds() ?? []));
    }
}
