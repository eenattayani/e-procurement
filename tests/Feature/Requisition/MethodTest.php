<?php

use App\Domain\Approval\Enums\ApprovalDecision;
use App\Domain\Requisition\Actions\CancelRequisition;
use App\Domain\Requisition\Actions\RequestMethodChange;
use App\Domain\Requisition\Enums\MethodChangeStatus;
use App\Domain\Requisition\Enums\ProcurementMethod;
use App\Domain\Requisition\ProcurementMethodSelector;
use App\Filament\Admin\Resources\Approvals\Pages\ViewApproval;
use App\Filament\Admin\Resources\Requisitions\Pages\ViewRequisition;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Modules\Module;
use App\Support\Modules\SetModuleState;
use App\Support\Money\Money;
use App\Support\Settings\UpdateSettings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

use function Pest\Livewire\livewire;

beforeEach(fn () => $this->office = new Workplace);

it('ditentukan dari nilai estimasi', function (string $amount, ProcurementMethod $method) {
    expect(app(ProcurementMethodSelector::class)->for(Money::of($amount)))->toBe($method);
})->with([
    ['10000000', ProcurementMethod::Direct], ['10000000.01', ProcurementMethod::Rfq], ['200000000', ProcurementMethod::Rfq], ['200000000.01', ProcurementMethod::Tender],
]);

it('mengikuti batas di pengaturan dan memakai RFQ bila E-Tendering mati', function () {
    app(UpdateSettings::class)->execute(superAdmin(), ['procurement.direct_max' => '5000000']);
    expect(app(ProcurementMethodSelector::class)->for(Money::of('6000000')))->toBe(ProcurementMethod::Rfq);
    app(SetModuleState::class)->execute(superAdmin(), Module::Tendering, false);
    expect(app(ProcurementMethodSelector::class)->for(Money::of('900000000')))->toBe(ProcurementMethod::Rfq)
        ->and(app(ProcurementMethodSelector::class)->options())->not->toHaveKey('tender');
});

it('menolak batas pembelian langsung di atas batas RFQ', function () {
    app(UpdateSettings::class)->execute(superAdmin(), ['procurement.direct_max' => '300000000']);
})->throws(ValidationException::class);

describe('penggantian', function () {
    beforeEach(function () {
        $this->requisition = $this->office->approved($this->office->budget('1000000000'), '50000000');
        $this->request = fn ($user, array $data = []) => app(RequestMethodChange::class)->execute($user, $this->requisition, ['method' => 'direct', 'reason' => 'Penyedia tunggal', ...$data]);
    });

    it('berlaku setelah disetujui Procurement Manager', function () {
        expect($this->requisition->method)->toBe(ProcurementMethod::Rfq);
        $change = ($this->request)($this->office->officer);
        expect($this->requisition->refresh()->method)->toBe(ProcurementMethod::Rfq)->and(fn () => decide($this->office->officer, $change))->toThrow(AuthorizationException::class);
        decide($this->office->manager, $change);
        expect($this->requisition->refresh()->only(['method', 'method_override_reason']))->toBe(['method' => ProcurementMethod::Direct, 'method_override_reason' => 'Penyedia tunggal'])
            ->and($change->refresh()->status)->toBe(MethodChangeStatus::Approved);
    });

    it('tidak mengubah apa pun saat ditolak', function () {
        $change = ($this->request)($this->office->officer);
        decide($this->office->manager, $change, ApprovalDecision::Reject, 'Pakai RFQ');
        expect($this->requisition->refresh()->method)->toBe(ProcurementMethod::Rfq)->and($change->refresh()->status)->toBe(MethodChangeStatus::Rejected);
    });

    it('menolak tanpa alasan, metode sama, usulan ganda, dan peran tanpa izin', function () {
        expect(fn () => ($this->request)($this->office->officer, ['reason' => '']))->toThrow(ValidationException::class)
            ->and(fn () => ($this->request)($this->office->officer, ['method' => 'rfq']))->toThrow(BusinessRuleException::class)
            ->and(fn () => ($this->request)($this->office->requester))->toThrow(AuthorizationException::class)
            ->and(fn () => ($this->request)($this->office->manager))->toThrow(BusinessRuleException::class, 'tidak memiliki penyetuju');
        ($this->request)($this->office->officer);
        expect(fn () => ($this->request)($this->office->officer))->toThrow(BusinessRuleException::class, 'belum diputuskan');
    });

    it('tidak tersedia sebelum PR disetujui', function () {
        $draft = $this->office->submitted($this->office->budget('1000000000'), '50000000');
        expect(fn () => app(RequestMethodChange::class)->execute($this->office->officer, $draft, ['method' => 'direct', 'reason' => 'x']))->toThrow(AuthorizationException::class);
    });

    it('ikut dibatalkan bersama PR', function () {
        $change = ($this->request)($this->office->officer);
        app(CancelRequisition::class)->execute($this->office->officer, $this->requisition, 'Batal');
        expect($change->refresh()->status)->toBe(MethodChangeStatus::Cancelled)->and($change->approvalRequests()->sole()->status->value)->toBe('cancelled');
    });

    it('diusulkan dan diputuskan dari layar', function () {
        actingInAdmin($this->office->officer);
        livewire(ViewRequisition::class, ['record' => $this->requisition->id])->callAction('changeMethod', ['method' => 'direct', 'reason' => 'Penyedia tunggal'])->assertHasNoErrors();
        $change = $this->requisition->methodChanges()->sole();
        actingInAdmin($this->office->manager);
        livewire(ViewApproval::class, ['record' => $change->approvalRequests()->sole()->id])->assertSee('Penyedia tunggal')->assertActionHidden('revise')->callAction('approve')->assertHasNoErrors();
        expect($this->requisition->refresh()->method)->toBe(ProcurementMethod::Direct);
    });
});
