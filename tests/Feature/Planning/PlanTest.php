<?php

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Approval\Actions\DecideApproval;
use App\Domain\Approval\Enums\ApprovalDecision;
use App\Domain\Budget\Models\Budget;
use App\Domain\Master\Models\Category;
use App\Domain\Ordering\Actions\CancelPurchaseOrder;
use App\Domain\Planning\Actions\AllocatePlanBudgets;
use App\Domain\Planning\Actions\CancelPlan;
use App\Domain\Planning\Actions\DeletePlanItem;
use App\Domain\Planning\Actions\ImportPlanItems;
use App\Domain\Planning\Actions\RevisePlan;
use App\Domain\Planning\Actions\SavePlanItem;
use App\Domain\Planning\Actions\SaveProcurementPlan;
use App\Domain\Planning\Actions\SubmitPlan;
use App\Domain\Planning\Enums\PlanStatus;
use App\Domain\Planning\Models\ProcurementPlan;
use App\Domain\Planning\Models\ProcurementPlanItem;
use App\Domain\Planning\PlanRealization;
use App\Domain\Requisition\Actions\SubmitRequisition;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Filament\Admin\Pages\PlanRealizationReport;
use App\Filament\Admin\Resources\ProcurementPlans\Pages\CreateProcurementPlan;
use App\Filament\Admin\Resources\ProcurementPlans\Pages\ListProcurementPlans;
use App\Filament\Admin\Resources\ProcurementPlans\Pages\ViewProcurementPlan;
use App\Filament\Admin\Resources\ProcurementPlans\RelationManagers\ImportsRelationManager;
use App\Filament\Admin\Resources\ProcurementPlans\RelationManagers\PlanItemsRelationManager;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Exceptions\ModuleDisabledException;
use App\Support\Modules\Module;
use App\Support\Modules\SetModuleState;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Tests\Market;

use function Pest\Livewire\livewire;

beforeEach(fn () => $this->office = new Workplace);

/** Rencana yang berlaku dan sudah dialokasikan sesuai usulan. */
function allocatedPlan(Workplace $office, array $items = [[]]): ProcurementPlan
{
    $plan = $office->activePlan($items);

    return app(AllocatePlanBudgets::class)->execute($office->finance, $plan, app(AllocatePlanBudgets::class)->proposals($plan));
}

describe('penyusunan', function () {
    it('dibuat untuk divisi penyusun, disetujui kepala divisi, lalu berlaku', function () {
        $plan = $this->office->draftPlan([['estimated_amount' => '30000000'], ['estimated_amount' => '20000000.50', 'planned_month' => 12]]);
        expect($plan->number)->toStartWith('RKP/')->and($plan->division_id)->toBe($this->office->division->id)->and($plan->revision)->toBe(1)->and($plan->total()->amount)->toBe('50000000.50');

        app(SubmitPlan::class)->execute($this->office->requester, $plan);
        expect($plan->refresh()->status)->toBe(PlanStatus::Submitted);
        decide($this->office->head, $plan);
        expect($plan->refresh()->status)->toBe(PlanStatus::Active)->and($plan->activated_at)->not->toBeNull();
    });

    it('kembali ke draft saat ditolak atau diminta revisi', function (ApprovalDecision $decision) {
        $plan = app(SubmitPlan::class)->execute($this->office->requester, $this->office->draftPlan());
        decide($this->office->head, $plan, $decision);
        expect($plan->refresh()->status)->toBe(PlanStatus::Draft);
    })->with([ApprovalDecision::Reject, ApprovalDecision::Revise]);

    it('terkunci setelah diajukan', function () {
        $plan = app(SubmitPlan::class)->execute($this->office->requester, $this->office->draftPlan());
        $item = $plan->items()->sole();
        expect(fn () => app(SavePlanItem::class)->execute($this->office->requester, $plan, planItemData(), $item))->toThrow(AuthorizationException::class)
            ->and(fn () => app(DeletePlanItem::class)->execute($this->office->requester, $plan, $item))->toThrow(AuthorizationException::class)
            ->and(fn () => app(SaveProcurementPlan::class)->execute($this->office->requester, ['notes' => 'x'], $plan))->toThrow(AuthorizationException::class)
            ->and(fn () => app(CancelPlan::class)->execute($this->office->requester, $plan, 'x'))->toThrow(AuthorizationException::class);
    });

    it('menolak rencana kosong, rencana ganda, dan item yang tidak sah', function () {
        $plan = $this->office->draftPlan([]);
        expect(fn () => app(SubmitPlan::class)->execute($this->office->requester, $plan))->toThrow(BusinessRuleException::class, 'minimal satu item')
            ->and($plan->refresh()->status)->toBe(PlanStatus::Draft)
            ->and(fn () => $this->office->draftPlan())->toThrow(BusinessRuleException::class, 'sudah memiliki rencana');

        $inactive = Category::factory()->create(['is_active' => false])->id;
        foreach ([['planned_month' => 13], ['planned_month' => 0], ['estimated_amount' => '0'], ['estimated_amount' => '1.999'], ['name' => ''], ['category_id' => $inactive]] as $data) {
            expect(fn () => app(SavePlanItem::class)->execute($this->office->requester, $plan, planItemData($data)))->toThrow(ValidationException::class);
        }
    });

    it('dibatalkan dari draft dengan alasan, lalu dapat dibuat ulang', function () {
        $plan = $this->office->draftPlan();
        expect(fn () => app(CancelPlan::class)->execute($this->office->requester, $plan, ''))->toThrow(ValidationException::class);
        app(CancelPlan::class)->execute($this->office->requester, $plan, 'Salah tahun');
        expect($this->office->draftPlan()->revision)->toBe(2);
    });

    it('ditolak untuk peran tanpa izin, divisi lain, dan akun tanpa divisi', function () {
        $plan = $this->office->draftPlan();
        $other = new Workplace;
        expect(fn () => app(SaveProcurementPlan::class)->execute($this->office->finance, ['fiscal_year' => 2027]))->toThrow(AuthorizationException::class)
            ->and(fn () => app(SavePlanItem::class)->execute($other->requester, $plan, planItemData()))->toThrow(AuthorizationException::class)
            ->and(fn () => app(SubmitPlan::class)->execute($this->office->head, $plan))->toThrow(AuthorizationException::class)
            ->and(fn () => app(SaveProcurementPlan::class)->execute(internalUser(RoleName::Requester), ['fiscal_year' => 2027]))->toThrow(BusinessRuleException::class, 'divisi');
    });
});

describe('revisi', function () {
    it('menggantikan rencana lama hanya setelah disetujui', function () {
        $plan = $this->office->activePlan([['estimated_amount' => '10000000']]);
        $revision = app(RevisePlan::class)->execute($this->office->requester, $plan, 'Harga naik');
        expect($revision->revision)->toBe(2)->and($revision->items()->sole()->lineage)->toBe($plan->items()->sole()->lineage)
            ->and($plan->refresh()->status)->toBe(PlanStatus::Active)
            ->and(fn () => app(RevisePlan::class)->execute($this->office->requester, $plan, 'Lagi'))->toThrow(BusinessRuleException::class, 'belum selesai');

        app(SavePlanItem::class)->execute($this->office->requester, $revision, planItemData(['estimated_amount' => '12000000']), $revision->items()->sole());
        app(SubmitPlan::class)->execute($this->office->requester, $revision);
        decide($this->office->head, $revision);

        expect($plan->refresh()->status)->toBe(PlanStatus::Superseded)->and($plan->items()->sole()->estimated_amount)->toBe('10000000.00')
            ->and($revision->refresh()->status)->toBe(PlanStatus::Active);
    });

    it('membutuhkan alasan dan hanya untuk rencana yang berlaku', function () {
        $draft = $this->office->draftPlan();
        expect(fn () => app(RevisePlan::class)->execute($this->office->requester, $draft, 'x'))->toThrow(AuthorizationException::class);
        $active = $this->office->activePlan(year: now()->addMonth()->year + 1);
        expect(fn () => app(RevisePlan::class)->execute($this->office->requester, $active, ''))->toThrow(ValidationException::class);
    });

    it('tidak boleh membuang item yang sudah dipakai PR', function () {
        $plan = allocatedPlan($this->office, [['name' => 'Laptop dipakai'], ['name' => 'Kursi bebas']]);
        $used = $plan->items()->where('name', 'Laptop dipakai')->sole();
        $this->office->requisition(Budget::query()->find($used->budget_id), overrides: ['items' => [$this->office->line(Budget::query()->find($used->budget_id), overrides: ['plan_item_id' => $used->id, 'category_id' => $used->category_id])]]);
        $revision = app(RevisePlan::class)->execute($this->office->requester, $plan, 'Rapikan');
        [$laptop, $chair] = [$revision->items()->where('name', 'Laptop dipakai')->sole(), $revision->items()->where('name', 'Kursi bebas')->sole()];

        // Draft PR belum mengikat rencana. Setelah diajukan, itemnya wajib tetap ada.
        app(SubmitRequisition::class)->execute($this->office->requester, PurchaseRequisition::query()->sole());
        expect(fn () => app(DeletePlanItem::class)->execute($this->office->requester, $revision, $laptop))->toThrow(BusinessRuleException::class, 'Laptop dipakai');
        app(DeletePlanItem::class)->execute($this->office->requester, $revision, $chair);
        expect($revision->items()->count())->toBe(1);
    });
});

describe('alokasi oleh Finance', function () {
    it('membuat satu pos per kategori dan sumber, dan aman diulang', function () {
        $category = Category::factory()->create();
        $plan = allocatedPlan($this->office, [['category_id' => $category->id, 'estimated_amount' => '10000000'], ['category_id' => $category->id, 'estimated_amount' => '5000000'], ['category_id' => $category->id, 'funding_source' => 'Capex', 'estimated_amount' => '7000000']]);

        expect(Budget::query()->orderBy('allocated')->pluck('allocated')->all())->toBe(['7000000.00', '15000000.00'])->and($plan->items()->whereNull('budget_id')->count())->toBe(0);

        app(AllocatePlanBudgets::class)->execute($this->office->finance, $plan, app(AllocatePlanBudgets::class)->proposals($plan));
        expect(Budget::query()->count())->toBe(2)->and(Budget::query()->sum('allocated'))->toEqual(22000000);
    });

    it('ditolak untuk rencana yang belum berlaku, peran lain, atau kode milik divisi lain', function () {
        $draft = $this->office->draftPlan();
        expect(fn () => app(AllocatePlanBudgets::class)->execute($this->office->finance, $draft, []))->toThrow(AuthorizationException::class);
        app(SubmitPlan::class)->execute($this->office->requester, $draft);
        decide($this->office->head, $draft);
        $foreign = (new Workplace)->budget('1000');
        $rows = app(AllocatePlanBudgets::class)->proposals($draft->refresh());

        expect(fn () => app(AllocatePlanBudgets::class)->execute($this->office->requester, $draft, $rows))->toThrow(AuthorizationException::class)
            ->and(fn () => app(AllocatePlanBudgets::class)->execute($this->office->finance, $draft, [[...$rows[0], 'code' => $foreign->code]]))->toThrow(BusinessRuleException::class, 'sudah dipakai')
            ->and($foreign->refresh()->allocated)->toBe('1000.00');
    });
});

describe('rencana dan realisasi', function () {
    it('menghitung PR yang disetujui per item dan per bulan, lintas revisi', function () {
        $month = now()->addMonth()->month;
        $plan = allocatedPlan($this->office, [['name' => 'Laptop', 'estimated_amount' => '5000000', 'planned_month' => $month]]);
        $item = $plan->items()->sole();
        $budget = Budget::query()->sole();
        $requisition = $this->office->requisition($budget, overrides: ['items' => [$this->office->line($budget, '2000000', ['plan_item_id' => $item->id, 'category_id' => $item->category_id]), $this->office->line($budget, '500000', ['category_id' => $item->category_id])]]);
        $report = app(PlanRealization::class);
        $total = fn () => $report->items($this->office->requester)->withApprovedTotal()->sole()->approvedTotal()->amount;

        app(SubmitRequisition::class)->execute($this->office->requester, $requisition);
        expect($total())->toBe('0.00');
        decide($this->office->head, $requisition);
        expect($total())->toBe('2000000.00');

        $revision = app(RevisePlan::class)->execute($this->office->requester, $plan, 'Sesuaikan');
        app(SubmitPlan::class)->execute($this->office->requester, $revision);
        decide($this->office->head, $revision);
        expect($total())->toBe('2000000.00');

        $row = $report->monthly($this->office->requester, $plan->fiscal_year)[$month - 1];
        expect([$row['planned']->amount, $row['approved']->amount, $row['unplanned']->amount, $row['difference']->amount])->toBe(['5000000.00', '2000000.00', '500000.00', '2500000.00']);
    });

    it('menghitung PO yang sudah disetujui saja', function () {
        $market = new Market;
        $office = $market->office;
        $plan = allocatedPlan($office, [['estimated_amount' => '9000000', 'planned_month' => (int) now()->addDays(30)->format('n')]]);
        $item = $plan->items()->sole();
        $budget = Budget::query()->findOrFail($item->budget_id);
        $requisition = $office->approvedLines($budget, [$office->line($budget, '2000000', ['quantity' => '4', 'plan_item_id' => $item->id, 'category_id' => $item->category_id])]);
        $market->quote($requisition);
        $order = $market->directOrder($requisition, [['3', '1500000']]);
        $total = fn () => app(PlanRealization::class)->items($office->requester)->withApprovedTotal()->withOrderedTotal()->findOrFail($item->id)->orderedTotal()->amount;
        expect($total())->toBe('0.00');

        $market->approvedOrder($order);
        $months = collect(app(PlanRealization::class)->monthly($office->requester, $requisition->needed_at->year));
        expect($total())->toBe('4500000.00')->and($months->pluck('ordered.amount')->reject(fn (string $amount) => $amount === '0.00')->values()->all())->toBe(['4500000.00']);
        app(CancelPurchaseOrder::class)->execute($office->officer, $order->refresh(), 'Batal');
        expect($total())->toBe('0.00');
    });

    it('hanya menampilkan divisi sendiri, dan semua divisi untuk Finance', function () {
        $own = $this->office->activePlan([['name' => 'Milik sendiri']])->items()->sole();
        $other = (new Workplace)->activePlan([['name' => 'Milik divisi lain']])->items()->sole();
        $year = now()->addMonth()->year;

        actingInAdmin($this->office->requester);
        livewire(PlanRealizationReport::class)->filterTable('fiscal_year', $year)->assertCanSeeTableRecords([$own])->assertCanNotSeeTableRecords([$other])->assertSee('Per bulan');
        actingInAdmin($this->office->finance);
        livewire(PlanRealizationReport::class)->filterTable('fiscal_year', $year)->assertCanSeeTableRecords([$own, $other])
            ->filterTable('division_id', $this->office->division->id)->assertCanNotSeeTableRecords([$other]);
        actingInAdmin(internalUser(RoleName::Warehouse));
        $this->get('/admin/plan-realization')->assertForbidden();
    });
});

describe('layar', function () {
    it('membuat rencana, menambah item, mengajukan, menyetujui, dan mengalokasikan', function () {
        actingInAdmin($this->office->requester);
        livewire(CreateProcurementPlan::class)->fillForm(['fiscal_year' => now()->year])->call('create')->assertHasNoFormErrors();
        $plan = ProcurementPlan::query()->sole();
        livewire(PlanItemsRelationManager::class, ['ownerRecord' => $plan, 'pageClass' => ViewProcurementPlan::class])
            ->callTableAction('create', data: [...planItemData(), 'estimated_amount' => '7.500.000'])->assertHasNoErrors();
        expect(ProcurementPlanItem::query()->sole()->estimated_amount)->toBe('7500000.00');

        livewire(ViewProcurementPlan::class, ['record' => $plan->id])->assertActionHidden('approve')->callAction('submit')->assertHasNoErrors();
        actingInAdmin($this->office->head);
        livewire(ViewProcurementPlan::class, ['record' => $plan->id])->assertActionVisible('approve')->callAction('approve')->assertHasNoErrors()->assertNotified('Disetujui');
        expect($plan->refresh()->status)->toBe(PlanStatus::Active);

        actingInAdmin($this->office->finance);
        livewire(ViewProcurementPlan::class, ['record' => $plan->id])->assertActionHidden('revise')->mountAction('allocateBudgets')->callMountedAction()->assertHasNoErrors();
        expect(Budget::query()->sole()->allocated)->toBe('7500000.00');
        actingInAdmin($this->office->requester);
        livewire(ViewProcurementPlan::class, ['record' => $plan->id])->assertActionHidden('allocateBudgets')->callAction('revise', ['reason' => 'Tambah'])->assertHasNoErrors();
    });

    it('menutup rencana divisi lain', function () {
        $plan = $this->office->draftPlan();
        $other = new Workplace;
        actingInAdmin($other->requester);
        livewire(ListProcurementPlans::class)->assertCanNotSeeTableRecords([$plan]);
        $this->get("/admin/plans/{$plan->id}")->assertForbidden();
        $this->get("/admin/plans/{$plan->id}/edit")->assertForbidden();
    });
});

it('hilang dari menu, URL, dan Action saat modulnya mati, sedangkan PR tetap berjalan', function () {
    $plan = $this->office->draftPlan();
    $submitted = app(SubmitPlan::class)->execute($this->office->requester, $this->office->draftPlan(year: now()->year + 3));
    $request = $submitted->approvalRequests()->sole();
    $step = currentStep($submitted);
    app(SetModuleState::class)->execute(superAdmin(), Module::Planning, false);

    actingInAdmin($this->office->head);
    $this->get('/admin/plans')->assertNotFound();
    $this->get("/admin/plans/{$plan->id}")->assertNotFound();
    $this->get('/admin/plan-realization')->assertNotFound();
    $this->get("/admin/approvals/{$request->id}")->assertNotFound();
    $this->get('/admin/approvals')->assertOk()->assertDontSee('/admin/plans');
    expect(fn () => app(SubmitPlan::class)->execute($this->office->requester, $plan))->toThrow(ModuleDisabledException::class)
        ->and(fn () => app(DecideApproval::class)->execute($this->office->head, $step, ApprovalDecision::Approve))->toThrow(ModuleDisabledException::class);

    $requisition = $this->office->requisition($this->office->budget(), overrides: ['unplanned_reason' => null]);
    expect($requisition->is_unplanned)->toBeFalse();
    app(SubmitRequisition::class)->execute($this->office->requester, $requisition);
    decide($this->office->head, $requisition);
    expect($requisition->refresh()->status->value)->toBe('approved');

    app(SetModuleState::class)->execute(superAdmin(), Module::Planning, true);
    $this->get('/admin/plans')->assertOk();
});

it('menampilkan beberapa item dan riwayat impor sekaligus tanpa memuat relasi per baris', function () {
    $office = new Workplace;
    $plan = $office->draftPlan([['name' => 'Laptop'], ['name' => 'Monitor'], ['name' => 'Printer']]);
    actingInAdmin($office->requester);

    foreach ([1, 2] as $ignored) {
        app(ImportPlanItems::class)->execute($office->requester, $plan, sheet([['X', 'Meja', 'Opex', 1, 1]]));
    }

    $params = ['ownerRecord' => $plan->fresh(), 'pageClass' => ViewProcurementPlan::class];
    livewire(PlanItemsRelationManager::class, $params)->assertCanSeeTableRecords($plan->items()->get())->assertTableActionVisible('edit', $plan->items()->firstOrFail());
    livewire(ImportsRelationManager::class, $params)->assertCanSeeTableRecords($plan->imports()->get());
});
