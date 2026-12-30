<?php

namespace Database\Seeders;

use App\Domain\Administration\Models\User;
use App\Domain\Approval\Actions\CreateApprovalDelegation;
use App\Domain\Approval\Actions\DecideApproval;
use App\Domain\Approval\Enums\ApprovalDecision;
use App\Domain\Approval\Enums\ApprovalStepStatus;
use App\Domain\Approval\Models\Approvable;
use App\Domain\Approval\Models\ApprovalStep;
use App\Domain\Budget\Actions\SaveBudget;
use App\Domain\Budget\Models\Budget;
use App\Domain\Master\Models\Category;
use App\Domain\Master\Models\Item;
use App\Domain\Planning\Actions\AllocatePlanBudgets;
use App\Domain\Planning\Actions\SavePlanItem;
use App\Domain\Planning\Actions\SaveProcurementPlan;
use App\Domain\Planning\Actions\SubmitPlan;
use App\Domain\Planning\Models\ProcurementPlan;
use App\Domain\Planning\Models\ProcurementPlanItem;
use App\Domain\Requisition\Actions\CancelRequisition;
use App\Domain\Requisition\Actions\RequestMethodChange;
use App\Domain\Requisition\Actions\SaveRequisition;
use App\Domain\Requisition\Actions\SubmitRequisition;
use App\Domain\Requisition\Models\PurchaseRequisition;
use Carbon\CarbonInterface;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Date;

/** Dipanggil DemoSeeder. Rencana, anggaran, dan PR dalam berbagai status, termasuk yang menunggu persetujuan. */
class DemoProcurementSeeder extends Seeder
{
    /** @var array<string, User> */
    private array $users;

    private CarbonInterface $now;

    private CarbonInterface $needed;

    /** @param array<string, User> $users */
    public function run(array $users): void
    {
        $this->users = $users;
        $this->now = Date::now();
        // Semua kebutuhan jatuh pada satu tahun anggaran, juga bila data demo dibuat pada akhir tahun.
        $this->needed = $this->now->copy()->addDays(45);

        try {
            $plan = $this->technologyPlan();
            $this->technologyRequisitions($plan);
            $this->operations();
        } finally {
            Date::setTestNow();
        }

        app(CreateApprovalDelegation::class)->execute($this->users['head'], [
            'delegate_id' => $this->users['head2']->id, 'starts_at' => $this->now->copy()->addDays(7)->toDateString(), 'ends_at' => $this->now->copy()->addDays(14)->toDateString(), 'reason' => 'Cuti tahunan (contoh)',
        ]);
    }

    private function daysAgo(int $days): void
    {
        Date::setTestNow($this->now->copy()->subDays($days));
    }

    private function technologyPlan(): ProcurementPlan
    {
        $this->daysAgo(60);
        $plan = $this->plan($this->users['requester'], [
            ['TI', 'Peremajaan laptop karyawan', 'Capex', '400000000'],
            ['TI', 'Monitor dan periferal', 'Capex', '60000000'],
            ['JTI', 'Sewa server awan', 'Opex', '100000000'],
            ['ATK', 'Alat tulis kantor divisi', 'Opex', '24000000'],
        ]);
        $this->daysAgo(58);
        $this->decide('head', $plan);
        $this->daysAgo(55);
        $allocate = app(AllocatePlanBudgets::class);
        $allocate->execute($this->users['finance'], $plan->refresh(), $allocate->proposals($plan));
        $this->budget($this->users['requester'], 'TI-CADANGAN', 'Cadangan operasional TI', null, '50000000');

        return $plan->refresh();
    }

    private function technologyRequisitions(ProcurementPlan $plan): void
    {
        $requester = $this->users['requester'];
        $reserve = Budget::query()->where('code', 'TI-CADANGAN')->firstOrFail();
        $items = $plan->items()->get()->keyBy('name');
        $planned = fn (string $name): ProcurementPlanItem => $items->get($name);

        // Nilai sampai Rp10 juta: pembelian langsung, cukup kepala divisi.
        $this->daysAgo(40);
        $monitors = $this->requisition($requester, 'Monitor untuk tim aplikasi', [['TI-002', '4', $planned('Monitor dan periferal')]]);
        $this->submit($monitors, ['head' => 39]);

        // Nilai RFQ, dengan usulan penggantian metode yang menunggu Procurement Manager.
        $this->daysAgo(35);
        $laptops = $this->requisition($requester, 'Laptop karyawan tahap 1', [['TI-001', '8', $planned('Peremajaan laptop karyawan')]]);
        $this->submit($laptops, ['head' => 34, 'manager' => 33]);
        $this->daysAgo(1);
        app(RequestMethodChange::class)->execute($this->users['officer'], $laptops->refresh(), ['method' => 'tender', 'reason' => 'Digabung dengan kebutuhan tahap berikutnya (contoh).']);

        // Nilai tender, menunggu Management.
        $this->daysAgo(6);
        $second = $this->requisition($requester, 'Laptop karyawan tahap 2', [['TI-001', '15', $planned('Peremajaan laptop karyawan')]]);
        $this->submit($second, ['head' => 5, 'manager' => 1]);

        // Menunggu kepala divisi dan sudah lewat batas waktu.
        $this->daysAgo(5);
        $this->submit($this->requisition($requester, 'Sewa server awan satu tahun', [['JTI-004', '12', $planned('Sewa server awan')]], ['priority' => 'high']));

        $this->daysAgo(12);
        $stationery = $this->requisition($requester, 'Alat tulis triwulan pertama', [['ATK-001', '60', $planned('Alat tulis kantor divisi')], ['ATK-004', '40', $planned('Alat tulis kantor divisi')]]);
        $this->submit($stationery);
        $this->daysAgo(11);
        $this->decide('head', $stationery, ApprovalDecision::Revise, 'Kurangi tinta printer, stok gudang masih ada.');

        $this->daysAgo(25);
        $table = $this->requisition($requester, 'Meja rapat ruang TI', [['FURN-004', '1', $reserve]], ['unplanned_reason' => 'Ruang rapat baru selesai direnovasi.']);
        $this->submit($table);
        $this->daysAgo(24);
        $this->decide('head', $table, ApprovalDecision::Reject, 'Gunakan ruang rapat bersama.');

        $this->daysAgo(20);
        $mice = $this->requisition($requester, 'Tetikus nirkabel', [['TI-006', '20', $reserve]], ['unplanned_reason' => 'Penggantian perangkat rusak.']);
        $this->submit($mice, ['head' => 19]);
        $this->daysAgo(15);
        app(CancelRequisition::class)->execute($requester, $mice->refresh(), 'Kebutuhan dipenuhi dari stok gudang.');

        $this->daysAgo(2);
        $this->requisition($requester, 'Printer laser lantai 3', [['TI-003', '2', $reserve]], ['unplanned_reason' => 'Printer lama rusak dan tidak dapat diperbaiki.']);
    }

    /** Divisi kedua, agar pembatasan antar divisi dapat diperagakan. */
    private function operations(): void
    {
        $requester = $this->users['requester2'];
        $this->daysAgo(30);
        $safety = $this->budget($requester, 'OPS-K3', 'Keselamatan kerja', 'APD', '30000000');
        $this->budget($requester, 'OPS-UMUM', 'Operasional umum', null, '75000000');

        $this->daysAgo(18);
        $helmets = $this->requisition($requester, 'Perlengkapan keselamatan lapangan', [['APD-001', '50', $safety], ['APD-002', '30', $safety]], ['unplanned_reason' => 'Penambahan regu lapangan.']);
        $this->submit($helmets, ['head2' => 17, 'manager' => 16]);

        $this->daysAgo(1);
        $this->submit($this->requisition($requester, 'Sarung tangan dan masker', [['APD-004', '100', $safety], ['APD-006', '20', $safety]], ['unplanned_reason' => 'Stok habis lebih cepat dari perkiraan.']));

        // Rencana yang menunggu persetujuan kepala divisi.
        $this->plan($requester, [['APD', 'Alat pelindung diri', 'Opex', '45000000'], ['JPELIHARA', 'Pemeliharaan genset', 'Opex', '20000000']]);
    }

    /** @param list<array{string, string, string, string}> $items */
    private function plan(User $requester, array $items): ProcurementPlan
    {
        $plan = app(SaveProcurementPlan::class)->execute($requester, ['fiscal_year' => $this->needed->year]);

        foreach ($items as [$category, $name, $source, $amount]) {
            app(SavePlanItem::class)->execute($requester, $plan, [
                'category_id' => $this->category($category), 'name' => $name, 'funding_source' => $source, 'estimated_amount' => $amount, 'planned_month' => $this->needed->month,
            ]);
        }

        return app(SubmitPlan::class)->execute($requester, $plan);
    }

    private function budget(User $member, string $code, string $name, ?string $category, string $allocated): Budget
    {
        return app(SaveBudget::class)->execute($this->users['finance'], [
            'fiscal_year' => $this->needed->year, 'division_id' => $member->division_id, 'category_id' => $category === null ? null : $this->category($category),
            'code' => $code, 'name' => $name, 'funding_source' => 'Opex', 'is_active' => true, 'allocated' => $allocated,
        ]);
    }

    private function category(string $code): int
    {
        return Category::query()->where('code', $code)->firstOrFail()->id;
    }

    /**
     * @param  list<array{string, string, ProcurementPlanItem|Budget}>  $lines  kode barang, jumlah, lalu item rencana atau anggaran
     * @param  array<string, mixed>  $overrides
     */
    private function requisition(User $requester, string $title, array $lines, array $overrides = []): PurchaseRequisition
    {
        return app(SaveRequisition::class)->execute($requester, [
            'title' => $title, 'priority' => 'normal', 'needed_at' => $this->needed->toDateString(),
            'items' => array_map(function (array $line): array {
                [$code, $quantity, $source] = $line;
                $item = Item::query()->where('code', $code)->firstOrFail();

                return [
                    'item_id' => $item->id, 'category_id' => $item->category_id, 'description' => $item->name, 'unit_id' => $item->unit_id, 'quantity' => $quantity, 'estimated_price' => $item->reference_price,
                    'plan_item_id' => $source instanceof ProcurementPlanItem ? $source->id : null, 'budget_id' => $source instanceof ProcurementPlanItem ? $source->budget_id : $source->id,
                ];
            }, $lines),
            ...$overrides,
        ]);
    }

    /** @param array<string, int> $approvals penyetuju dan berapa hari yang lalu */
    private function submit(PurchaseRequisition $requisition, array $approvals = []): void
    {
        app(SubmitRequisition::class)->execute($requisition->requester, $requisition);

        foreach ($approvals as $approver => $days) {
            $this->daysAgo($days);
            $this->decide($approver, $requisition);
        }
    }

    private function decide(string $approver, Approvable $document, ApprovalDecision $decision = ApprovalDecision::Approve, ?string $note = null): void
    {
        $step = ApprovalStep::query()->where('status', ApprovalStepStatus::Pending)->whereIn('request_id', $document->approvalRequests()->select('id'))->firstOrFail();
        app(DecideApproval::class)->execute($this->users[$approver], $step, $decision, $note);
    }
}
