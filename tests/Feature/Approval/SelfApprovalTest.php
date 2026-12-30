<?php

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Administration\Models\Role;
use App\Domain\Approval\Actions\DecideApproval;
use App\Domain\Approval\Actions\SaveApprovalRule;
use App\Domain\Approval\Enums\ApprovalDecision;
use App\Domain\Approval\Enums\ApprovalStepStatus;
use App\Domain\Approval\Models\ApprovalRule;
use App\Domain\Requisition\Actions\SaveRequisition;
use App\Domain\Requisition\Actions\SubmitRequisition;
use App\Domain\Requisition\Enums\RequisitionStatus;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Filament\Admin\Resources\Approvals\ApprovalResource;
use App\Filament\Admin\Resources\Approvals\Pages\ViewApproval;
use App\Filament\Admin\Resources\Requisitions\Pages\ViewRequisition;
use Illuminate\Auth\Access\AuthorizationException;

use function Pest\Livewire\livewire;

/**
 * M04: pembuat tidak dapat menyetujui dokumennya lewat UI, URL langsung, maupun delegasi.
 * Pembuat di sini memegang semua jabatan penyetuju, sehingga hanya larangan ini yang menahannya.
 */
beforeEach(function () {
    $this->office = new Workplace;
    $this->budget = $this->office->budget('1000000000');
    $this->creator = $this->office->head;
    $this->creator->assignRole(RoleName::ProcurementManager->value, RoleName::Management->value, RoleName::SuperAdmin->value);

    // Tingkat pertama diganti peran, agar pembuat sekaligus memegang jabatan tingkat yang sedang berjalan.
    $this->submitted = function (string $price = '50000000'): PurchaseRequisition {
        $requisition = app(SaveRequisition::class)->execute($this->creator, ['title' => 'PR kepala divisi', 'priority' => 'normal', 'needed_at' => now()->addMonth()->toDateString(), 'unplanned_reason' => 'x', 'items' => [$this->office->line($this->budget, $price)]]);

        return app(SubmitRequisition::class)->execute($this->creator, $requisition);
    };

    $second = internalUser(RoleName::ProcurementManager);
    $rule = ApprovalRule::query()->where('document_type', 'purchase_requisition')->where('min_amount', 10000000)->sole();
    $role = Role::query()->where('name', RoleName::ProcurementManager->value)->value('id');
    app(SaveApprovalRule::class)->execute(superAdmin(), [...$rule->only(['document_type', 'name', 'min_amount', 'max_amount', 'is_active']), 'steps' => [['approver_type' => 'role', 'role_id' => $role]]], $rule);
    $this->second = $second;
});

it('menolak pembuat lewat Action walau memegang semua peran penyetuju', function (ApprovalDecision $decision) {
    $requisition = ($this->submitted)();
    expect(fn () => decide($this->creator, $requisition, $decision))->toThrow(AuthorizationException::class);
    expect($requisition->refresh()->status)->toBe(RequisitionStatus::Submitted)->and(currentStep($requisition)->status)->toBe(ApprovalStepStatus::Pending);
})->with(ApprovalDecision::cases());

it('menyembunyikan tombol di UI dan menolak pemanggilan yang dipaksakan', function (string $page) {
    $requisition = ($this->submitted)();
    $request = $requisition->approvalRequests()->sole();
    $record = $page === ViewApproval::class ? $request->id : $requisition->id;
    actingInAdmin($this->creator);

    $component = livewire($page, ['record' => $record])->assertOk()->assertActionHidden('approve')->assertActionHidden('reject')->assertActionHidden('revise');
    $component->call('mountAction', 'approve')->call('callMountedAction');

    expect($requisition->refresh()->status)->toBe(RequisitionStatus::Submitted)->and($request->refresh()->status->value)->toBe('pending');
})->with([ViewApproval::class, ViewRequisition::class]);

it('tidak memberi jalan lewat URL langsung', function () {
    $requisition = ($this->submitted)();
    $request = $requisition->approvalRequests()->sole();
    actingInAdmin($this->creator);

    $this->get(ApprovalResource::getUrl('view', ['record' => $request]))->assertOk()->assertDontSee("mountAction('approve'", false);
    foreach (['approve', 'decide'] as $path) {
        $this->post("/admin/approvals/{$request->id}/{$path}")->assertNotFound();
    }
    expect($request->refresh()->status->value)->toBe('pending');
});

it('menolak pembuat sebagai penerima delegasi', function () {
    delegate($this->second, $this->creator);
    expect(fn () => decide($this->creator, ($this->submitted)()))->toThrow(AuthorizationException::class);
});

it('menolak orang yang diberi delegasi oleh pembuat', function () {
    $deputy = internalUser(RoleName::Warehouse);
    delegate($this->creator, $deputy);
    expect(fn () => decide($deputy, ($this->submitted)()))->toThrow(AuthorizationException::class);
});

it('membolehkan penyetuju lain yang sah', function () {
    $requisition = ($this->submitted)();
    app(DecideApproval::class)->execute($this->second, currentStep($requisition), ApprovalDecision::Approve);
    expect($requisition->refresh()->status)->toBe(RequisitionStatus::Approved);
});
