<?php

namespace Database\Seeders;

use App\Domain\Administration\Models\User;
use App\Domain\Approval\Actions\CreateApprovalDelegation;
use App\Domain\Approval\Enums\ApprovalDecision;
use App\Domain\Budget\Models\Budget;
use App\Domain\Planning\Actions\AllocatePlanBudgets;
use App\Domain\Planning\Actions\SavePlanItem;
use App\Domain\Planning\Actions\SaveProcurementPlan;
use App\Domain\Planning\Actions\SubmitPlan;
use App\Domain\Planning\Models\ProcurementPlan;
use App\Domain\Planning\Models\ProcurementPlanItem;
use App\Domain\Requisition\Actions\CancelRequisition;
use App\Domain\Requisition\Actions\RequestMethodChange;
use Database\Seeders\Concerns\BuildsDocuments;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Date;

/** Dipanggil DemoSeeder. Rencana, anggaran, dan PR dalam berbagai status, termasuk yang menunggu persetujuan. */
class DemoProcurementSeeder extends Seeder
{
    use BuildsDocuments;

    /** @param array<string, User> $users */
    public function run(array $users): void
    {
        $this->begin($users);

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
}
