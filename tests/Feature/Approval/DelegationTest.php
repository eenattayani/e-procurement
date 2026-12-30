<?php

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Approval\Actions\RevokeApprovalDelegation;
use App\Domain\Approval\Actions\SendApprovalReminders;
use App\Domain\Approval\ApprovalInbox;
use App\Domain\Approval\Models\ApprovalDelegation;
use App\Domain\Requisition\Enums\RequisitionStatus;
use App\Filament\Admin\Resources\ApprovalDelegations\Pages\ManageApprovalDelegations;
use App\Filament\Admin\Resources\Approvals\ApprovalResource;
use App\Filament\Admin\Resources\Approvals\Pages\ListApprovals;
use App\Support\Audit\AuditEntry;
use App\Support\Templates\TemplateCode;
use App\Support\Templates\TemplatedNotification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

use function Pest\Livewire\livewire;

beforeEach(function () {
    $this->office = new Workplace;
    $this->budget = $this->office->budget('1000000000');
    $this->deputy = internalUser(RoleName::Warehouse);
});

it('memberi wewenang sementara dan mencatat pemberi serta penerima delegasi', function () {
    $requisition = $this->office->submitted($this->budget);
    expect(fn () => decide($this->deputy, $requisition))->toThrow(AuthorizationException::class);

    delegate($this->office->head, $this->deputy);
    decide($this->deputy, $requisition);

    $step = $requisition->approvalRequests()->sole()->steps->sole();
    $entry = AuditEntry::query()->where('event', 'approval.approved')->sole();
    expect($requisition->refresh()->status)->toBe(RequisitionStatus::Approved)
        ->and([$step->acted_by, $step->on_behalf_of_id])->toBe([$this->deputy->id, $this->office->head->id])
        ->and([$entry->causer_id, $entry->on_behalf_of_id])->toBe([$this->deputy->id, $this->office->head->id]);
});

it('hanya berlaku pada masa, jenis dokumen, dan status yang tepat', function (array $overrides, string $travel) {
    delegate($this->office->head, $this->deputy, $overrides);
    $this->travelTo(now()->modify($travel));
    $requisition = $this->office->submitted($this->budget);
    expect(app(ApprovalInbox::class)->pendingFor($this->deputy)->exists())->toBeFalse()
        ->and(fn () => decide($this->deputy, $requisition))->toThrow(AuthorizationException::class);
})->with([
    'belum mulai' => [fn () => ['starts_at' => now('Asia/Jakarta')->addDays(3)->toDateString(), 'ends_at' => now('Asia/Jakarta')->addDays(4)->toDateString()], '+1 day'],
    'sudah berakhir' => [[], '+2 days'],
    'jenis lain' => [['document_type' => 'procurement_plan'], '+0 day'],
]);

it('berhenti setelah dicabut, dan hanya pemberinya yang dapat mencabut', function () {
    $delegation = delegate($this->office->head, $this->deputy);
    expect(fn () => app(RevokeApprovalDelegation::class)->execute($this->deputy, $delegation))->toThrow(AuthorizationException::class)
        ->and(fn () => app(RevokeApprovalDelegation::class)->execute(superAdmin(), $delegation))->toThrow(AuthorizationException::class);

    app(RevokeApprovalDelegation::class)->execute($this->office->head, $delegation);
    expect(fn () => decide($this->deputy, $this->office->submitted($this->budget)))->toThrow(AuthorizationException::class);
});

it('tidak berantai dan gugur bila pemberinya nonaktif', function () {
    $second = internalUser(RoleName::Warehouse);
    delegate($this->office->head, $this->deputy);
    delegate($this->deputy, $second);
    $requisition = $this->office->submitted($this->budget);
    expect(fn () => decide($second, $requisition))->toThrow(AuthorizationException::class);

    $this->office->head->forceFill(['is_active' => false])->save();
    expect(fn () => decide($this->deputy, $requisition))->toThrow(AuthorizationException::class);
});

it('menolak delegasi ke diri sendiri, tanggal lampau, tanpa alasan, atau bertumpuk', function () {
    delegate($this->office->head, $this->deputy);
    foreach ([['delegate_id' => $this->office->head->id], ['starts_at' => '2020-01-01'], ['reason' => ''], [], ['document_type' => 'purchase_requisition']] as $overrides) {
        expect(fn () => delegate($this->office->head, $this->deputy, $overrides))->toThrow(ValidationException::class);
    }
    expect(fn () => delegate(internalUser()->forceFill(['is_active' => false]), $this->deputy))->toThrow(AuthorizationException::class);
});

it('dikelola lewat layar dan hanya menampilkan milik sendiri', function () {
    $foreign = delegate($this->office->manager, internalUser());
    actingInAdmin($this->office->head);
    livewire(ManageApprovalDelegations::class)->assertCanNotSeeTableRecords([$foreign])
        ->callAction('create', ['delegate_id' => $this->deputy->id, 'starts_at' => ApprovalDelegation::today(), 'ends_at' => ApprovalDelegation::today(), 'reason' => 'Dinas'])->assertHasNoErrors();
    $own = ApprovalDelegation::query()->where('delegator_id', $this->office->head->id)->sole();
    livewire(ManageApprovalDelegations::class)->assertCanSeeTableRecords([$own])->callTableAction('revoke', $own)->assertNotified('Delegasi dicabut');
    expect($own->refresh()->revoked_at)->not->toBeNull();

    actingInAdmin(internalUser(RoleName::Auditor));
    livewire(ManageApprovalDelegations::class)->assertCanSeeTableRecords([$own, $foreign])->assertTableActionHidden('revoke', $foreign);
});

describe('kotak masuk', function () {
    it('hanya berisi yang menunggu pengguna itu, termasuk lewat delegasi', function () {
        $request = $this->office->submitted($this->budget)->approvalRequests()->sole();
        delegate($this->office->head, $this->deputy);

        foreach ([$this->office->head, $this->deputy] as $user) {
            actingInAdmin($user);
            livewire(ListApprovals::class)->assertCanSeeTableRecords([$request]);
            expect(ApprovalResource::getNavigationBadge())->toBe('1');
        }

        foreach ([$this->office->requester, $this->office->manager, superAdmin()] as $user) {
            actingInAdmin($user);
            livewire(ListApprovals::class)->assertCanNotSeeTableRecords([$request]);
            expect(ApprovalResource::getNavigationBadge())->toBeNull();
        }
    });

    it('menyimpan riwayat keputusan dan pengajuan', function () {
        $requisition = $this->office->submitted($this->budget);
        $request = $requisition->approvalRequests()->sole();
        decide($this->office->head, $requisition);

        actingInAdmin($this->office->head);
        livewire(ListApprovals::class)->assertCanNotSeeTableRecords([$request])->set('activeTab', 'decided')->assertCanSeeTableRecords([$request]);
        actingInAdmin($this->office->requester);
        livewire(ListApprovals::class)->set('activeTab', 'submitted')->assertCanSeeTableRecords([$request]);
        actingInAdmin(internalUser(RoleName::Auditor));
        livewire(ListApprovals::class)->set('activeTab', 'all')->assertCanSeeTableRecords([$request]);
        // Tab yang dipaksa tidak membuka data orang lain.
        actingInAdmin($this->deputy);
        livewire(ListApprovals::class)->set('activeTab', 'all')->assertCanNotSeeTableRecords([$request]);
    });
});

describe('pengingat', function () {
    it('dikirim sekali sehari setelah lewat batas waktu, tanpa mengubah keputusan', function () {
        $requisition = $this->office->submitted($this->budget);
        Notification::fake();
        $send = fn (): int => app(SendApprovalReminders::class)->execute();

        $this->travelTo(now()->addDays(2)->subMinute());
        expect($send())->toBe(0);
        $this->travelTo(now()->addMinutes(2));
        expect($send())->toBe(1)->and($send())->toBe(0);
        Notification::assertSentTo($this->office->head, TemplatedNotification::class, fn (TemplatedNotification $sent): bool => $sent->code === TemplateCode::ApprovalOverdue);
        Notification::assertNotSentTo($this->office->manager, TemplatedNotification::class);
        $this->travelTo(now()->addDay());
        $this->artisan('approvals:remind')->assertSuccessful();
        Notification::assertSentToTimes($this->office->head, TemplatedNotification::class, 2);
        expect($requisition->refresh()->status)->toBe(RequisitionStatus::Submitted);

        decide($this->office->head, $requisition);
        $this->travelTo(now()->addDays(5));
        expect($send())->toBe(0);
    });
});
