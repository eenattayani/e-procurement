<?php

use App\Domain\Administration\Actions\DeleteRole;
use App\Domain\Administration\Actions\SyncReferenceData;
use App\Domain\Administration\Enums\RoleName;
use App\Domain\Administration\Models\Role;
use App\Domain\Approval\Actions\DecideApproval;
use App\Domain\Approval\Actions\SaveApprovalRule;
use App\Domain\Approval\Enums\ApprovalDecision;
use App\Domain\Approval\Enums\ApprovalDocumentType;
use App\Domain\Approval\Enums\ApprovalStatus;
use App\Domain\Approval\Enums\ApprovalStepStatus;
use App\Domain\Approval\Models\ApprovalRule;
use App\Domain\Approval\Models\ApprovalStep;
use App\Domain\Requisition\Actions\RequestMethodChange;
use App\Domain\Requisition\Actions\SubmitRequisition;
use App\Domain\Requisition\Enums\RequisitionStatus;
use App\Domain\Vendor\Actions\ProposeVendorBlacklist;
use App\Filament\Admin\Resources\ApprovalRules\Pages\CreateApprovalRule;
use App\Filament\Admin\Resources\ApprovalRules\Pages\EditApprovalRule;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Settings\UpdateSettings;
use App\Support\Templates\TemplateCode;
use App\Support\Templates\TemplatedNotification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

use function Pest\Livewire\livewire;

beforeEach(function () {
    $this->office = new Workplace;
    $this->budget = $this->office->budget('1000000000');
});

function ruleData(array $overrides = []): array
{
    return [
        'document_type' => 'purchase_requisition', 'name' => 'Aturan uji', 'division_id' => null, 'min_amount' => '0', 'max_amount' => null, 'is_active' => true,
        'steps' => [['approver_type' => 'division_head']], ...$overrides,
    ];
}

function notified(object $user, TemplateCode $code): void
{
    Notification::assertSentTo($user, TemplatedNotification::class, fn (TemplatedNotification $sent): bool => $sent->code === $code);
}

describe('matriks', function () {
    it('memilih tingkat menurut rentang nominal, batas atas ikut rentang bawah', function (string $price, array $approvers) {
        $request = $this->office->submitted($this->budget, $price)->approvalRequests()->sole();
        expect($request->steps->map->approverLabel()->all())->toBe($approvers);
    })->with([
        ['10000000', ['Kepala divisi']],
        ['10000000.01', ['Kepala divisi', 'Procurement Manager']],
        ['200000000', ['Kepala divisi', 'Procurement Manager']],
        ['200000000.01', ['Kepala divisi', 'Procurement Manager', 'Management']],
    ]);

    it('mendahulukan aturan khusus divisi', function () {
        app(SaveApprovalRule::class)->execute(superAdmin(), ruleData(['division_id' => $this->office->division->id, 'steps' => [['approver_type' => 'user', 'user_id' => $this->office->management->id]]]));
        expect($this->office->submitted($this->budget)->approvalRequests()->sole()->steps->map->approverLabel()->all())->toBe([$this->office->management->name]);
    });

    it('tidak mengubah dokumen berjalan saat matriks diganti', function () {
        $running = $this->office->submitted($this->budget);
        $rule = ApprovalRule::query()->where('document_type', 'purchase_requisition')->orderBy('min_amount')->firstOrFail();
        app(SaveApprovalRule::class)->execute(superAdmin(), ruleData(['max_amount' => '10000000', 'steps' => [
            ['approver_type' => 'role', 'role_id' => Role::query()->where('name', RoleName::Finance->value)->value('id')], ['approver_type' => 'division_head'],
        ]]), $rule);

        expect($running->approvalRequests()->sole()->steps->map->approverLabel()->all())->toBe(['Kepala divisi'])
            ->and($this->office->submitted($this->budget)->approvalRequests()->sole()->steps->map->approverLabel()->all())->toBe(['Finance', 'Kepala divisi']);
        decide($this->office->head, $running);
        expect($running->refresh()->status)->toBe(RequisitionStatus::Approved);
    });

    it('menolak rentang bertumpuk, tanpa tingkat, dan penyetuju yang tidak lengkap', function (array $overrides) {
        expect(fn () => app(SaveApprovalRule::class)->execute(superAdmin(), ruleData($overrides)))->toThrow(ValidationException::class);
    })->with([
        'bertumpuk' => [['min_amount' => '5000000']],
        'terbalik' => [['min_amount' => '100', 'max_amount' => '50']],
        'tanpa tingkat' => [['division_id' => null, 'steps' => []]],
        'peran kosong' => [['steps' => [['approver_type' => 'role']]]],
        'kepala divisi untuk vendor' => [['document_type' => 'vendor_blacklist']],
    ]);

    it('hanya diubah pengelola konfigurasi', function () {
        expect(fn () => app(SaveApprovalRule::class)->execute($this->office->manager, ruleData()))->toThrow(AuthorizationException::class);
        actingInAdmin($this->office->manager);
        $this->get('/admin/approval-rules')->assertForbidden();
    });

    it('diatur lewat layar', function () {
        actingInAdmin(superAdmin());
        $manager = Role::query()->where('name', RoleName::ProcurementManager->value)->value('id');
        livewire(CreateApprovalRule::class)->fillForm(['document_type' => 'purchase_requisition', 'name' => 'Khusus', 'division_id' => $this->office->division->id, 'min_amount' => '0', 'max_amount' => '5.000.000'])
            ->set('data.steps', ['a' => ['approver_type' => 'role', 'role_id' => $manager, 'sla_days' => 3]])
            ->call('create')->assertHasNoFormErrors();

        $rule = ApprovalRule::query()->where('name', 'Khusus')->sole();
        expect($rule->max_amount)->toBe('5000000.00')->and($rule->steps->sole()->only(['role_id', 'sla_days']))->toBe(['role_id' => $manager, 'sla_days' => 3]);

        livewire(EditApprovalRule::class, ['record' => $rule->id])->assertFormSet(['max_amount' => '5.000.000'])->fillForm(['max_amount' => '6.000.000'])->call('save')->assertHasNoFormErrors();
        expect($rule->refresh()->max_amount)->toBe('6000000.00')->and($rule->steps()->count())->toBe(1);
        $this->get('/admin/approval-rules')->assertOk()->assertSee('Khusus');
    });

    it('tidak ditimpa sinkronisasi dan perannya tidak dapat dihapus', function () {
        ApprovalRule::query()->where('document_type', 'purchase_requisition')->where('min_amount', '>', 0)->delete();
        app(SyncReferenceData::class)->execute();
        expect(ApprovalRule::query()->where('document_type', 'purchase_requisition')->count())->toBe(1);

        $role = Role::query()->create(['name' => 'penyetuju-khusus', 'label' => 'Penyetuju khusus']);
        app(SaveApprovalRule::class)->execute(superAdmin(), ruleData(['division_id' => $this->office->division->id, 'steps' => [['approver_type' => 'role', 'role_id' => $role->id]]]));
        expect(fn () => app(DeleteRole::class)->execute(superAdmin(), $role))->toThrow(BusinessRuleException::class);
    });
});

describe('keputusan', function () {
    it('berjalan berurutan dan memberi tahu penyetuju berikutnya', function () {
        Notification::fake();
        $requisition = $this->office->submitted($this->budget, '50000000');
        notified($this->office->head, TemplateCode::ApprovalRequested);
        Notification::assertNotSentTo($this->office->manager, TemplatedNotification::class);

        expect(fn () => decide($this->office->manager, $requisition))->toThrow(AuthorizationException::class);
        decide($this->office->head, $requisition);
        notified($this->office->manager, TemplateCode::ApprovalRequested);
        expect($requisition->refresh()->status)->toBe(RequisitionStatus::Submitted);

        decide($this->office->manager, $requisition);
        expect($requisition->refresh()->status)->toBe(RequisitionStatus::Approved);
        notified($this->office->requester, TemplateCode::ApprovalDecided);
    });

    it('mewajibkan alasan untuk tolak dan revisi', function (ApprovalDecision $decision) {
        $requisition = $this->office->submitted($this->budget);
        expect(fn () => app(DecideApproval::class)->execute($this->office->head, currentStep($requisition), $decision, ' '))->toThrow(ValidationException::class);
        expect(currentStep($requisition)->sequence)->toBe(1);
    })->with([ApprovalDecision::Reject, ApprovalDecision::Revise]);

    it('mengulang dari tingkat pertama setelah revisi dan menyimpan putaran lama', function () {
        $requisition = $this->office->submitted($this->budget, '50000000');
        decide($this->office->head, $requisition);
        decide($this->office->manager, $requisition, ApprovalDecision::Revise, 'Kurangi jumlah');
        expect($requisition->refresh()->status)->toBe(RequisitionStatus::Revision);

        app(SubmitRequisition::class)->execute($this->office->requester, $requisition);
        [$first, $second] = $requisition->approvalRequests()->with('steps')->orderBy('cycle')->get()->all();
        expect($first->status)->toBe(ApprovalStatus::Revision)->and($first->steps->pluck('status')->all())->toBe([ApprovalStepStatus::Approved, ApprovalStepStatus::Revision])
            ->and($second->cycle)->toBe(2)->and($second->steps->pluck('status')->all())->toBe([ApprovalStepStatus::Pending, ApprovalStepStatus::Waiting]);
    });

    it('menolak klik ganda tanpa memutuskan tingkat berikutnya', function () {
        app(UpdateSettings::class)->execute(superAdmin(), ['approval.allow_same_approver' => true]);
        $this->office->head->assignRole(RoleName::ProcurementManager->value);
        $requisition = $this->office->submitted($this->budget, '50000000');
        $step = currentStep($requisition);
        app(DecideApproval::class)->execute($this->office->head, $step, ApprovalDecision::Approve);

        expect(fn () => app(DecideApproval::class)->execute($this->office->head, $step, ApprovalDecision::Approve))->toThrow(BusinessRuleException::class, 'sudah diputuskan')
            ->and(currentStep($requisition)->sequence)->toBe(2);
    });

    it('tidak membolehkan satu orang memutuskan dua tingkat, kecuali diizinkan pengaturan', function () {
        $this->office->head->assignRole(RoleName::ProcurementManager->value);
        $requisition = $this->office->submitted($this->budget, '50000000');
        decide($this->office->head, $requisition);
        expect(fn () => decide($this->office->head, $requisition))->toThrow(AuthorizationException::class);

        app(UpdateSettings::class)->execute(superAdmin(), ['approval.allow_same_approver' => true]);
        decide($this->office->head, $requisition);
        expect($requisition->refresh()->status)->toBe(RequisitionStatus::Approved);
    });
});

describe('penyetuju tidak tersedia', function () {
    it('menolak pengajuan dengan pesan jelas dan tidak pernah menyetujui otomatis', function (Closure $break, string $price) {
        $break($this->office);
        $requisition = $this->office->requisition($this->budget, $price);
        expect(fn () => app(SubmitRequisition::class)->execute($this->office->requester->refresh(), $requisition))->toThrow(BusinessRuleException::class);
        expect($requisition->refresh()->status)->toBe(RequisitionStatus::Draft)->and($requisition->approvalRequests()->count())->toBe(0)->and(ApprovalStep::query()->count())->toBe(0);
    })->with([
        'tanpa kepala divisi' => [fn (Workplace $office) => $office->division->forceFill(['head_user_id' => null])->save(), '1000000'],
        'kepala divisi nonaktif' => [fn (Workplace $office) => $office->head->forceFill(['is_active' => false])->save(), '1000000'],
        'pemohon adalah kepala divisi' => [fn (Workplace $office) => $office->division->forceFill(['head_user_id' => $office->requester->id])->save(), '1000000'],
        'manajer kosong di tingkat dua' => [fn (Workplace $office) => $office->manager->forceFill(['is_active' => false])->save(), '50000000'],
        'satu orang untuk dua tingkat' => [function (Workplace $office): void {
            $office->manager->syncRoles([]);
            $office->head->assignRole(RoleName::ProcurementManager->value);
        }, '50000000'],
        'aturan dihapus' => [fn () => ApprovalRule::query()->update(['is_active' => false]), '1000000'],
    ]);

    it('memindahkan orang yang sama ke tingkat lain bila masih ada pilihan', function () {
        $this->office->head->assignRole(RoleName::ProcurementManager->value);
        expect($this->office->submitted($this->budget, '50000000')->status)->toBe(RequisitionStatus::Submitted);
    });
});

it('mengenali semua jenis dokumen di aturan bawaan', function () {
    expect(ApprovalRule::query()->distinct()->pluck('document_type')->sort()->values()->all())->toEqualCanonicalizing(ApprovalDocumentType::cases());
});

it('memuat kotak masuk berisi berbagai jenis dokumen dengan jumlah query tetap', function () {
    $manager = $this->office->manager;
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/admin/approvals')->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };
    $change = fn () => app(RequestMethodChange::class)->execute($this->office->officer, $this->office->approved($this->budget, '50000000'), ['method' => 'direct', 'reason' => 'Penyedia tunggal']);
    $change();
    app(ProposeVendorBlacklist::class)->execute($this->office->officer, activeVendor(), ['reason' => 'x', 'starts_at' => now('Asia/Jakarta')->toDateString()]);
    actingInAdmin($manager);
    $few = $count();

    foreach (range(1, 4) as $ignored) {
        $change();
    }

    expect($count())->toBeLessThanOrEqual($few + 1);
});
