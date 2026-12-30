<?php

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Approval\Actions\DecideApproval;
use App\Domain\Approval\Enums\ApprovalDecision;
use App\Domain\Vendor\Actions\ActivateVendor;
use App\Domain\Vendor\Actions\CancelVendorBlacklist;
use App\Domain\Vendor\Actions\DeactivateVendor;
use App\Domain\Vendor\Actions\LiftVendorBlacklist;
use App\Domain\Vendor\Actions\ProposeVendorBlacklist;
use App\Domain\Vendor\Actions\SetVendorAvl;
use App\Domain\Vendor\Enums\BlacklistStatus;
use App\Domain\Vendor\Enums\VendorStatus;
use App\Domain\Vendor\Models\VendorBlacklist;
use App\Domain\Vendor\VendorEligibility;
use App\Filament\Admin\Resources\Approvals\Pages\ViewApproval;
use App\Filament\Admin\Resources\Vendors\Pages\ViewVendor;
use App\Filament\Admin\Resources\Vendors\RelationManagers\BlacklistsRelationManager;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Templates\TemplateCode;
use App\Support\Templates\TemplatedNotification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

use function Pest\Livewire\livewire;

beforeEach(function () {
    Storage::fake('private');
    $this->officer = internalUser(RoleName::ProcurementOfficer);
    $this->manager = internalUser(RoleName::ProcurementManager);
    $this->vendor = activeVendor();
    $this->propose = fn (array $overrides = []): VendorBlacklist => app(ProposeVendorBlacklist::class)->execute($this->officer, $this->vendor, ['reason' => 'Dokumen palsu', 'starts_at' => now('Asia/Jakarta')->toDateString(), ...$overrides]);
});

it('berlaku setelah disetujui Procurement Manager dan membuat vendor tidak layak', function () {
    app(SetVendorAvl::class)->execute($this->officer, $this->vendor, true);
    $blacklist = ($this->propose)();
    expect($this->vendor->refresh()->status)->toBe(VendorStatus::Active);

    Notification::fake();
    decide($this->manager, $blacklist);

    expect($this->vendor->refresh()->status)->toBe(VendorStatus::Blacklisted)->and($this->vendor->is_avl)->toBeFalse()
        ->and($blacklist->refresh()->only(['status', 'approved_by']))->toBe(['status' => BlacklistStatus::Active, 'approved_by' => $this->manager->id])
        ->and(app(VendorEligibility::class)->reasons($this->vendor))->not->toBe([])
        ->and(fn () => app(ActivateVendor::class)->execute($this->manager, $this->vendor))->toThrow(BusinessRuleException::class);

    Notification::assertSentTo($this->vendor->users()->firstOrFail(), TemplatedNotification::class, fn (TemplatedNotification $sent): bool => $sent->code === TemplateCode::VendorBlacklisted && ! str_contains(json_encode($sent), 'Dokumen palsu'));
});

it('ditolak bila satu-satunya penyetuju adalah pengusulnya', function () {
    $blacklist = app(ProposeVendorBlacklist::class)->execute($this->manager, $this->vendor, ['reason' => 'x', 'starts_at' => now('Asia/Jakarta')->toDateString()]);
})->throws(BusinessRuleException::class, 'tidak memiliki penyetuju');

it('menolak keputusan oleh yang tidak berwenang', function () {
    $second = internalUser(RoleName::ProcurementManager);
    $blacklist = app(ProposeVendorBlacklist::class)->execute($this->manager, $this->vendor, ['reason' => 'x', 'starts_at' => now('Asia/Jakarta')->toDateString()]);

    expect(fn () => decide($this->manager, $blacklist))->toThrow(AuthorizationException::class)
        ->and(fn () => decide($this->officer, $blacklist))->toThrow(AuthorizationException::class)
        ->and(fn () => decide($second, $blacklist, ApprovalDecision::Revise))->toThrow(BusinessRuleException::class);
    decide($second, $blacklist, ApprovalDecision::Reject, 'Bukti kurang');
    expect($blacklist->refresh()->status)->toBe(BlacklistStatus::Rejected)->and($this->vendor->refresh()->status)->toBe(VendorStatus::Active);
});

it('menutup persetujuan saat usulan dibatalkan', function () {
    $blacklist = ($this->propose)();
    $step = currentStep($blacklist);
    app(CancelVendorBlacklist::class)->execute($this->officer, $blacklist);
    expect($blacklist->refresh()->status)->toBe(BlacklistStatus::Cancelled)->and($step->refresh()->status->value)->toBe('skipped')
        ->and(fn () => app(DecideApproval::class)->execute($this->manager, $step, ApprovalDecision::Approve))->toThrow(Exception::class);
    expect($this->vendor->refresh()->status)->toBe(VendorStatus::Active);
});

it('menunggu tanggal mulai, berlaku sampai akhir hari terakhir, lalu vendor menjadi nonaktif', function () {
    $today = now('Asia/Jakarta')->startOfDay()->addHours(9);
    $this->travelTo($today);
    $blacklist = ($this->propose)(['starts_at' => $today->copy()->addDays(5)->toDateString(), 'ends_at' => $today->copy()->addDays(10)->toDateString()]);
    decide($this->manager, $blacklist);
    expect($blacklist->refresh()->status)->toBe(BlacklistStatus::Scheduled)->and($this->vendor->refresh()->status)->toBe(VendorStatus::Active)
        ->and(fn () => ($this->propose)())->toThrow(BusinessRuleException::class);

    $status = function (int $days) use ($today): VendorStatus {
        $this->travelTo($today->copy()->addDays($days));
        $this->artisan('vendors:update-blacklists')->assertSuccessful();

        return $this->vendor->refresh()->status;
    };

    expect($status(4))->toBe(VendorStatus::Active)->and($status(5))->toBe(VendorStatus::Blacklisted)->and($status(10))->toBe(VendorStatus::Blacklisted)
        ->and($status(11))->toBe(VendorStatus::Inactive)->and($blacklist->refresh()->status)->toBe(BlacklistStatus::Ended);
});

it('menolak persetujuan bila masa berlakunya sudah lewat', function () {
    $blacklist = ($this->propose)(['ends_at' => now('Asia/Jakarta')->toDateString()]);
    $this->travelTo(now()->addDays(2));
    expect(fn () => decide($this->manager, $blacklist))->toThrow(BusinessRuleException::class, 'sudah lewat');
    expect(currentStep($blacklist)->status->value)->toBe('pending');
});

it('tetap berlaku untuk vendor yang dinonaktifkan selama menunggu', function () {
    $blacklist = ($this->propose)();
    app(DeactivateVendor::class)->execute($this->officer, $this->vendor, 'Berhenti');
    decide($this->manager, $blacklist);
    expect($this->vendor->refresh()->status)->toBe(VendorStatus::Blacklisted);
});

it('dicabut hanya oleh pemegang izin dan dengan alasan', function () {
    $blacklist = ($this->propose)();
    decide($this->manager, $blacklist);
    $blacklist->refresh();
    $lift = fn ($user, ?string $reason) => app(LiftVendorBlacklist::class)->execute($user, $blacklist, $reason);

    expect(fn () => $lift($this->officer, 'x'))->toThrow(AuthorizationException::class)->and(fn () => $lift($this->manager, ''))->toThrow(ValidationException::class);
    expect($lift($this->manager, 'Terbukti tidak bersalah')->status)->toBe(BlacklistStatus::Lifted)->and($this->vendor->refresh()->status)->toBe(VendorStatus::Inactive);
    expect(app(ActivateVendor::class)->execute($this->officer, $this->vendor)->status)->toBe(VendorStatus::Active);
});

it('diputuskan dan dicabut dari layar', function () {
    $blacklist = ($this->propose)();
    actingInAdmin($this->manager);
    livewire(ViewApproval::class, ['record' => $blacklist->approvalRequests()->sole()->id])->assertSee('Dokumen palsu')->assertActionHidden('revise')->callAction('approve')->assertHasNoErrors();
    $params = ['ownerRecord' => $this->vendor->refresh(), 'pageClass' => ViewVendor::class];
    livewire(BlacklistsRelationManager::class, $params)->assertTableActionVisible('lift', $blacklist)->callTableAction('lift', $blacklist, ['reason' => 'Selesai'])->assertHasNoErrors();
    expect($this->vendor->refresh()->status)->toBe(VendorStatus::Inactive);

    actingInAdmin($this->officer);
    livewire(BlacklistsRelationManager::class, $params)->assertTableActionHidden('lift', $blacklist);
});
