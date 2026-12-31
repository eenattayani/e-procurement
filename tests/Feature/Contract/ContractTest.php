<?php

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Approval\Enums\ApprovalDecision;
use App\Domain\Contract\Actions\AttachContractFile;
use App\Domain\Contract\Actions\CancelContract;
use App\Domain\Contract\Actions\CompleteContract;
use App\Domain\Contract\Actions\CompleteObligation;
use App\Domain\Contract\Actions\ExpireContracts;
use App\Domain\Contract\Actions\RecordContractGuarantee;
use App\Domain\Contract\Actions\RemoveContractFile;
use App\Domain\Contract\Actions\SaveContract;
use App\Domain\Contract\Actions\SendContractReminders;
use App\Domain\Contract\Actions\SettleContractGuarantee;
use App\Domain\Contract\Actions\SubmitContract;
use App\Domain\Contract\Actions\TerminateContract;
use App\Domain\Contract\Enums\AmendmentStatus;
use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Models\Contract;
use App\Domain\Ordering\Actions\SubmitPurchaseOrder;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Tendering\Actions\RecordGuarantee;
use App\Domain\Vendor\Enums\VendorStatus;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Exceptions\ModuleDisabledException;
use App\Support\Modules\Module;
use App\Support\Modules\SetModuleState;
use App\Support\Templates\TemplateCode;
use App\Support\Templates\TemplatedNotification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Agreement;
use Tests\Market;

beforeEach(function () {
    Storage::fake('private');
    $this->market = new Market;
    $this->deal = new Agreement($this->market);
});

it('membagi nilai ke termin tanpa selisih dan melewati Legal lalu Management', function () {
    $contract = $this->deal->draft(['value' => '100000000.01', 'terms' => [['name' => 'A', 'percentage' => '33.3333'], ['name' => 'B', 'percentage' => '33.3333'], ['name' => 'C', 'percentage' => '33.3334']]]);
    expect($contract->number)->toStartWith('KTR')
        ->and($contract->terms()->pluck('amount')->all())->toBe(['33333300.00', '33333300.00', '33333400.01']);

    app(SubmitContract::class)->execute($this->deal->legal, $contract);
    expect($contract->refresh()->status)->toBe(ContractStatus::PendingApproval)
        ->and(fn () => decide($this->deal->legal, $contract))->toThrow(AuthorizationException::class);
    decide($this->deal->reviewer, $contract);
    expect($contract->refresh()->status)->toBe(ContractStatus::PendingApproval);

    Notification::fake();
    decide($this->market->office->management, $contract);
    expect($contract->refresh()->status)->toBe(ContractStatus::Active)->and($contract->activated_at)->not->toBeNull();
    Notification::assertSentTo($this->market->vendors[1], TemplatedNotification::class, fn ($sent): bool => $sent->code === TemplateCode::ContractActivated);
    Notification::assertNotSentTo($this->market->vendors[0], TemplatedNotification::class);
});

it('menolak pengajuan bila termin tidak 100%, dokumen kosong, atau masa berlakunya lewat', function () {
    $contract = app(SaveContract::class)->execute($this->deal->legal, $this->deal->data(['terms' => [['name' => 'A', 'percentage' => '99.9999']], 'starts_at' => now()->subYear()->toDateString(), 'ends_at' => now()->subDays(2)->toDateString()]));
    $submit = fn () => app(SubmitContract::class)->execute($this->deal->legal, $contract->refresh());

    expect($submit)->toThrow(BusinessRuleException::class, 'Total termin harus 100%. Saat ini 99,9999%.')
        ->and($submit)->toThrow(BusinessRuleException::class, 'Unggah dokumen kontrak.')
        ->and($submit)->toThrow(BusinessRuleException::class, 'Masa berlaku kontrak sudah lewat.');

    app(SaveContract::class)->execute($this->deal->legal, $this->deal->data(), $contract);
    app(AttachContractFile::class)->execute($this->deal->legal, $contract, pdfUpload());
    expect($submit()->status)->toBe(ContractStatus::PendingApproval);
});

it('mengembalikan kontrak ke draft saat direvisi, lalu dapat diajukan ulang atau dibatalkan', function () {
    $contract = app(SubmitContract::class)->execute($this->deal->legal, $this->deal->draft());
    expect(fn () => app(SaveContract::class)->execute($this->deal->legal, $this->deal->data(), $contract->refresh()))->toThrow(AuthorizationException::class)
        ->and(fn () => app(AttachContractFile::class)->execute($this->deal->legal, $contract, pdfUpload()))->toThrow(BusinessRuleException::class);

    decide($this->deal->reviewer, $contract, ApprovalDecision::Revise);
    expect($contract->refresh()->status)->toBe(ContractStatus::Draft);
    app(SubmitContract::class)->execute($this->deal->legal, $contract);
    decide($this->deal->reviewer, $contract, ApprovalDecision::Reject);
    expect(app(CancelContract::class)->execute($this->deal->legal, $contract->refresh(), 'Batal')->status)->toBe(ContractStatus::Cancelled);
});

it('hanya menerima pemenang yang disetujui, satu kontrak per pemenang, dan vendor yang layak', function () {
    $award = $this->market->awarded();
    $contract = $this->deal->draft(['award_id' => $award->id, 'vendor_id' => null]);
    expect($contract->vendor_id)->toBe($award->vendor_id)
        ->and(fn () => $this->deal->draft(['award_id' => $award->id]))->toThrow(ValidationException::class, 'Pemenang ini sudah memiliki kontrak.');

    $pending = $this->market->propose($this->market->evaluated())->awards()->sole();
    expect(fn () => $this->deal->draft(['award_id' => $pending->id]))->toThrow(ValidationException::class);

    $tender = $this->market->tenderAnnounced()->awards()->sole();
    expect(fn () => $this->deal->draft(['award_id' => $tender->id]))->toThrow(ValidationException::class, 'tendernya selesai');

    $this->market->vendors[0]->vendor->forceFill(['status' => VendorStatus::Blacklisted])->save();
    expect(fn () => $this->deal->draft(['vendor_id' => $this->market->vendors[0]->vendor_id]))->toThrow(BusinessRuleException::class, 'tidak dapat diundang');
});

it('menjaga total PO dalam nilai kontrak, termasuk draft dan addendum', function () {
    // PO penuh bernilai Rp52.600.000.
    $award = $this->market->awarded();
    $contract = $this->deal->active(['award_id' => $award->id, 'value' => '50000000']);
    $order = fn (?array $quantities = null) => $this->market->order($award, $quantities, ['contract_id' => $contract->id]);

    expect(fn () => $order())->toThrow(BusinessRuleException::class, 'melebihi sisa nilai kontrak');
    $first = $order(['10', '0']);
    expect($first->contract_id)->toBe($contract->id)
        ->and(fn () => $order(['0', '4']))->toThrow(BusinessRuleException::class, 'sebesar Rp5.000.000');

    // Kontrak tidak dapat diturunkan di bawah total PO.
    expect(fn () => $this->deal->amend($contract, ['value_change' => '-6000000']))->toThrow(ValidationException::class, 'tidak boleh di bawah total PO');

    $contract = $this->deal->amended($contract, ['value_change' => '2600000']);
    expect($contract->current_value)->toBe('52600000.00')->and($contract->value)->toBe('50000000.00')
        ->and($contract->terms()->pluck('amount')->all())->toBe(['15780000.00', '36820000.00']);
    $second = $order(['0', '4']);
    expect($this->market->approvedOrder($second)->status)->toBe(OrderStatus::Approved);
});

it('menolak PO pada kontrak vendor lain, pemenang lain, kontrak belum aktif, atau lewat masa berlaku', function () {
    $award = $this->market->awarded();
    $other = $this->deal->active(['vendor_id' => $this->market->vendors[0]->vendor_id]);
    $draft = $this->deal->draft();
    $order = fn (Contract $contract) => $this->market->order($award, null, ['contract_id' => $contract->id]);

    expect(fn () => $order($other))->toThrow(BusinessRuleException::class, 'milik vendor lain')
        ->and(fn () => $order($draft))->toThrow(BusinessRuleException::class, 'tidak aktif');

    $short = $this->deal->active(['ends_at' => now()->addDays(3)->toDateString()]);
    $saved = $order($short);
    test()->travel(4)->days();
    // Jadwal harian belum berjalan, tetapi tanggalnya tetap diperiksa.
    expect($short->refresh()->status)->toBe(ContractStatus::Active)
        ->and(fn () => $this->market->approvedOrder($saved))->toThrow(BusinessRuleException::class, 'lewat masa berlakunya');
});

it('memeriksa kontrak lagi saat PO disetujui', function () {
    $contract = $this->deal->active();
    $order = $this->market->order($this->market->awarded(), null, ['contract_id' => $contract->id]);
    app(SubmitPurchaseOrder::class)->execute($this->market->office->officer, $order);
    app(TerminateContract::class)->execute($this->deal->legal, $contract, 'Wanprestasi');
    expect(fn () => decide($this->market->office->manager, $order->refresh()))->toThrow(BusinessRuleException::class, 'tidak aktif')
        ->and($order->refresh()->status)->toBe(OrderStatus::PendingApproval);
});

it('memperpanjang kontrak yang sudah berakhir lewat addendum yang disetujui', function () {
    $contract = $this->deal->active(['ends_at' => now()->addDays(3)->toDateString()]);
    test()->travel(4)->days();
    $this->artisan('contracts:expire')->assertSuccessful();
    expect($contract->refresh()->status)->toBe(ContractStatus::Expired)->and(app(ExpireContracts::class)->execute())->toBe(0)
        ->and(fn () => $this->deal->amend($contract, ['value_change' => '1000000']))->toThrow(ValidationException::class, 'sudah berakhir')
        ->and(fn () => $this->deal->amend($contract, ['new_ends_at' => now()->subDay()->toDateString()]))->toThrow(ValidationException::class)
        ->and(fn () => $this->deal->amend($contract, []))->toThrow(ValidationException::class);

    $end = now()->addMonths(6)->toDateString();
    $amendment = $this->deal->amend($contract, ['new_ends_at' => $end]);
    expect(fn () => $this->deal->amend($contract, ['new_ends_at' => $end]))->toThrow(BusinessRuleException::class, 'Masih ada addendum')
        ->and(fn () => decide($this->deal->legal, $amendment))->toThrow(AuthorizationException::class);

    decide($this->deal->reviewer, $amendment, ApprovalDecision::Reject);
    expect($amendment->refresh()->status)->toBe(AmendmentStatus::Rejected)->and($contract->refresh()->status)->toBe(ContractStatus::Expired);

    $contract = $this->deal->amended($contract, ['new_ends_at' => $end]);
    expect($contract->status)->toBe(ContractStatus::Active)->and($contract->ends_at->toDateString())->toBe($end)->and($contract->amendments()->count())->toBe(2);
});

it('menghentikan kontrak hanya oleh Legal, dengan alasan, dan membatalkan addendum yang menunggu', function () {
    $contract = $this->deal->active();
    $amendment = $this->deal->amend($contract, ['value_change' => '1000000']);
    $terminate = fn ($actor, $reason = 'Wanprestasi') => app(TerminateContract::class)->execute($actor, $contract, $reason);

    expect(fn () => $terminate($this->market->office->officer))->toThrow(AuthorizationException::class)
        ->and(fn () => $terminate($this->deal->legal, ''))->toThrow(ValidationException::class);
    Notification::fake();
    expect($terminate($this->deal->legal)->status)->toBe(ContractStatus::Terminated)
        ->and($amendment->refresh()->status)->toBe(AmendmentStatus::Cancelled)->and($amendment->approvalRequests()->sole()->status->value)->toBe('cancelled')
        ->and(fn () => $terminate($this->deal->legal))->toThrow(BusinessRuleException::class);
    Notification::assertSentTo($this->market->vendors[1], TemplatedNotification::class, fn ($sent): bool => $sent->code === TemplateCode::ContractTerminated && $sent->data['alasan'] === 'Wanprestasi');
});

it('menyelesaikan kontrak hanya bila PO ditutup dan kewajiban terpenuhi', function () {
    $contract = $this->deal->active(['obligations' => [['description' => 'Pelatihan pengguna', 'due_at' => now()->addMonth()->toDateString()]]]);
    $order = $this->market->order($this->market->awarded(), null, ['contract_id' => $contract->id]);
    $complete = fn () => app(CompleteContract::class)->execute($this->deal->legal, $contract->refresh());

    expect($complete)->toThrow(BusinessRuleException::class, 'PO belum ditutup')->and($complete)->toThrow(BusinessRuleException::class, 'kewajiban vendor');
    $obligation = $contract->obligations()->sole();
    app(CompleteObligation::class)->execute($this->deal->legal, $obligation, 'Selesai');
    expect(fn () => app(CompleteObligation::class)->execute($this->deal->legal, $obligation))->toThrow(BusinessRuleException::class)
        ->and(fn () => app(CompleteObligation::class)->execute($this->market->office->finance, $obligation))->toThrow(AuthorizationException::class);
    $order->forceFill(['status' => OrderStatus::Closed])->save();
    expect($complete()->status)->toBe(ContractStatus::Completed);
});

it('mengingatkan sekali pada 90, 30, dan 7 hari, dan mulai lagi setelah diperpanjang', function () {
    $contract = $this->deal->active(['ends_at' => now('Asia/Jakarta')->addDays(100)->toDateString()]);
    $remind = fn (): int => app(SendContractReminders::class)->execute();
    expect($remind())->toBe(0);

    Notification::fake();
    foreach ([10 => 1, 11 => 0, 70 => 1, 93 => 1, 99 => 0] as $day => $expected) {
        test()->travelTo($contract->activated_at->addDays($day));
        expect($remind())->toBe($expected, "hari ke-{$day}")->and($remind())->toBe(0);
    }
    Notification::assertSentTo($this->deal->legal, TemplatedNotification::class, fn ($sent): bool => $sent->code === TemplateCode::ContractExpiring && $sent->data['sisa_hari'] === '90');
    Notification::assertSentTo($this->market->office->officer, TemplatedNotification::class, fn ($sent): bool => $sent->data['sisa_hari'] === '7');
    Notification::assertNotSentTo($this->market->office->requester, TemplatedNotification::class);

    $contract = $this->deal->amended($contract, ['new_ends_at' => now('Asia/Jakarta')->addDays(30)->toDateString()]);
    expect($remind())->toBe(1);
});

it('mencatat jaminan kontrak dan menampilkan jaminan tender asalnya', function () {
    $contract = $this->deal->active();
    $data = ['issuer' => 'Bank Contoh', 'number' => 'JP-1', 'amount' => '5000000', 'valid_until' => now()->addYear()->toDateString(), 'file' => pdfUpload('jaminan.pdf')];
    $guarantee = app(RecordContractGuarantee::class)->execute($this->deal->legal, $contract, $data);
    expect($guarantee->vendor()?->id)->toBe($contract->vendor_id)
        ->and(fn () => app(RecordContractGuarantee::class)->execute($this->deal->legal, $contract, $data))->toThrow(ValidationException::class)
        ->and(fn () => app(RecordContractGuarantee::class)->execute($this->market->office->finance, $contract, $data))->toThrow(AuthorizationException::class)
        ->and($this->deal->legal->can('view', $guarantee))->toBeTrue()->and($this->market->office->requester->can('view', $guarantee))->toBeFalse()->and($this->market->vendors[1]->can('view', $guarantee))->toBeFalse();

    $settle = fn (array $input) => app(SettleContractGuarantee::class)->execute($this->deal->legal, $contract, $guarantee, $input);
    expect(fn () => $settle(['status' => 'claimed']))->toThrow(ValidationException::class);
    expect($settle(['status' => 'claimed', 'note' => 'Wanprestasi'])->status->value)->toBe('claimed')->and(fn () => $settle(['status' => 'returned']))->toThrow(BusinessRuleException::class);

    $award = $this->market->tenderCompleted()->awards()->sole();
    $fromTender = app(RecordGuarantee::class)->execute($this->market->office->officer, $award->package, [...$data, 'number' => 'JP-2', 'type' => 'performance', 'vendor_id' => $award->vendor_id, 'file' => null]);
    expect($this->deal->legal->can('view', $fromTender))->toBeFalse();
    $linked = $this->deal->draft(['award_id' => $award->id]);
    expect($linked->guarantees()->pluck('id')->all())->toBe([$fromTender->id])->and($this->deal->legal->can('view', $fromTender->refresh()))->toBeTrue();
});

it('membatasi pengelolaan dan berkas kepada yang berwenang', function () {
    $contract = $this->deal->draft();
    $file = $contract->attachments()->sole();

    foreach ([superAdmin(), $this->market->office->manager, $this->market->office->finance, $this->market->office->requester, internalUser(RoleName::Auditor)] as $user) {
        expect(fn () => app(SaveContract::class)->execute($user, $this->deal->data()))->toThrow(AuthorizationException::class)
            ->and(fn () => app(SubmitContract::class)->execute($user, $contract))->toThrow(AuthorizationException::class)
            ->and(fn () => app(RemoveContractFile::class)->execute($user, $contract, $file))->toThrow(AuthorizationException::class);
    }

    expect($this->market->office->finance->can('view', $contract))->toBeTrue()->and($this->market->office->requester->can('view', $contract))->toBeFalse()
        ->and($this->market->vendors[1]->can('view', $contract))->toBeFalse();
    app(RemoveContractFile::class)->execute($this->deal->legal, $contract, $file);
    Storage::disk('private')->assertMissing($file->path);

    $active = $this->deal->active();
    expect($this->market->vendors[1]->can('view', $active))->toBeTrue()->and($this->market->vendors[0]->can('view', $active))->toBeFalse()
        ->and(fn () => app(RemoveContractFile::class)->execute($this->deal->legal, $active, $active->attachments()->sole()))->toThrow(AuthorizationException::class);
});

it('berhenti saat modul dimatikan, sementara PO tetap berjalan', function () {
    $contract = $this->deal->active(['value' => '1000000']);
    $award = $this->market->awarded();
    app(SetModuleState::class)->execute(superAdmin(), Module::Contract, false);

    expect(fn () => app(SaveContract::class)->execute($this->deal->legal, $this->deal->data()))->toThrow(ModuleDisabledException::class)
        ->and(fn () => app(TerminateContract::class)->execute($this->deal->legal, $contract, 'x'))->toThrow(ModuleDisabledException::class);
    $order = $this->market->sentOrder($this->market->order($award, null, ['contract_id' => $contract->id]));
    expect($order->contract_id)->toBeNull()->and($order->status)->toBe(OrderStatus::Sent);
});
