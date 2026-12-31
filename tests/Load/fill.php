<?php

/**
 * Menggandakan transaksi demo sampai 10.000 PO untuk uji kinerja (PRD 6). Hanya untuk database eprocurement_test_*.
 *   DB_DATABASE=eprocurement_test_load php tests/Load/fill.php
 *
 * Baris disalin langsung dengan SQL agar selesai dalam hitungan menit. Isinya realistis untuk mengukur waktu,
 * tetapi saldo anggaran dan urutan nomornya tidak sah, jadi database ini tidak boleh dipakai untuk hal lain.
 */

use App\Domain\Ordering\Models\PurchaseOrder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
(require __DIR__.'/../../bootstrap/app.php')->make(Kernel::class)->bootstrap();

const TARGET_ORDERS = 10_000;
const TARGET_VENDORS = 1_000;
const TARGET_USERS = 200;
const STEP = 1_000_000;

$database = DB::connection()->getDatabaseName();

if (! str_starts_with($database, 'eprocurement_test_')) {
    exit("Bukan database uji kinerja: {$database}\n");
}

$orders = PurchaseOrder::query()->count();

if ($orders === 0 || $orders > 1000) {
    exit("Mulai dari database berisi data demo yang baru. PO saat ini: {$orders}\n");
}

$transactions = [
    'purchase_requisitions', 'purchase_requisition_items', 'direct_quotes', 'sourcing_packages', 'sourcing_items', 'sourcing_item_sources', 'sourcing_participants',
    'sourcing_rounds', 'sourcing_round_participants', 'tender_details', 'tender_schedules', 'committee_members', 'bids', 'bid_envelopes', 'bid_item_prices', 'evaluation_criteria', 'evaluation_scores',
    'evaluation_results', 'awards', 'award_items', 'contracts', 'contract_terms', 'contract_obligations', 'purchase_orders', 'purchase_order_items', 'purchase_order_item_allocations',
    'purchase_order_versions', 'receipts', 'receipt_items', 'invoices', 'invoice_items', 'invoice_match_results', 'invoice_payments', 'document_taxes', 'approval_requests', 'approval_steps',
    'budget_entries', 'activity_log', 'notifications',
];
$sets = [
    [$transactions, (int) ceil(TARGET_ORDERS / $orders)],
    [['vendors', 'vendor_users', 'vendor_documents', 'vendor_bank_accounts', 'vendor_contacts', 'category_vendor', 'vendor_evaluations', 'vendor_evaluation_scores'], (int) ceil(TARGET_VENDORS / DB::table('vendors')->count())],
    [['users', 'model_has_roles'], (int) ceil(TARGET_USERS / DB::table('users')->count())],
];
$morphs = Relation::morphMap();
$columns = DB::table('information_schema.columns')->where('table_schema', $database)->where('extra', 'not like', '%GENERATED%')
    ->orderBy('ordinal_position')->selectRaw('table_name as t, column_name as c, data_type as d, character_maximum_length as l')->get()->groupBy('t');
$foreign = DB::table('information_schema.key_column_usage')->where('table_schema', $database)->whereNotNull('referenced_table_name')
    ->selectRaw('table_name as t, column_name as c, referenced_table_name as r')->get()->mapWithKeys(fn (object $row): array => ["{$row->t}.{$row->c}" => $row->r]);
$unique = DB::table('information_schema.statistics')->where('table_schema', $database)->where('non_unique', 0)
    ->selectRaw('table_name as t, column_name as c')->get()->mapWithKeys(fn (object $row): array => ["{$row->t}.{$row->c}" => true]);

DB::statement('SET SESSION foreign_key_checks = 0, SESSION cte_max_recursion_depth = 100000');

foreach ($sets as [$tables, $copies]) {
    foreach ($tables as $table) {
        $types = array_keys(array_filter($morphs, fn (string $class): bool => in_array((new $class)->getTable(), $tables, true)));
        $names = $columns[$table]->pluck('c');
        $select = $columns[$table]->map(function (object $column) use ($table, $tables, $types, $foreign, $unique, $names): string {
            $name = "s.`{$column->c}`";
            $key = "{$table}.{$column->c}";
            $number = in_array($column->d, ['bigint', 'int'], true);
            $morph = str_ends_with($column->c, '_id') ? substr($column->c, 0, -3).'_type' : null;

            return match (true) {
                $column->c === 'id' && $number, in_array($foreign[$key] ?? null, $tables, true) => "{$name} + n.k * ".STEP,
                $morph !== null && $names->contains($morph) && $types !== [] => "IF(s.`{$morph}` IN ('".implode("','", $types)."'), {$name} + n.k * ".STEP.", {$name})",
                $column->l === 36 => 'UUID()',
                isset($unique[$key]) && $column->l !== null && $column->l < 40 && $column->c !== 'period' => "LEFT(MD5(CONCAT({$name}, n.k)), {$column->l})",
                isset($unique[$key]) && ! $number && $column->l !== null && ! str_ends_with($column->c, '_type') && $column->c !== 'period' => "CONCAT(LEFT({$name}, {$column->l} - 5), '~', n.k)",
                default => $name,
            };
        });
        // Persetujuan atas dokumen yang tidak digandakan, misalnya blacklist vendor, akan melanggar batas uniknya.
        $only = match ($table) {
            'approval_requests' => "WHERE s.approvable_type IN ('".implode("','", $types)."')",
            'approval_steps' => 'WHERE s.request_id + n.k * '.STEP.' IN (SELECT id FROM approval_requests)',
            default => '',
        };
        $list = $names->map(fn (string $name): string => "`{$name}`")->implode(', ');
        DB::statement("INSERT INTO `{$table}` ({$list}) WITH RECURSIVE n AS (SELECT 1 k UNION ALL SELECT k + 1 FROM n WHERE k < ".($copies - 1).") SELECT {$select->implode(', ')} FROM `{$table}` s JOIN n {$only}");
        DB::statement("ANALYZE TABLE `{$table}`");
        echo str_pad($table, 34), DB::table($table)->count(), "\n";
    }
}
