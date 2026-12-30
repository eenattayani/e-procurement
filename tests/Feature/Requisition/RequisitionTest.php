<?php

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Approval\Enums\ApprovalDecision;
use App\Domain\Budget\Actions\AllocateBudget;
use App\Domain\Budget\Models\Budget;
use App\Domain\Master\Enums\TaxKind;
use App\Domain\Master\Models\Category;
use App\Domain\Master\Models\Tax;
use App\Domain\Master\Models\Unit;
use App\Domain\Planning\Actions\AllocatePlanBudgets;
use App\Domain\Requisition\Actions\AttachRequisitionFile;
use App\Domain\Requisition\Actions\CancelRequisition;
use App\Domain\Requisition\Actions\CopyRequisition;
use App\Domain\Requisition\Actions\RemoveRequisitionFile;
use App\Domain\Requisition\Actions\RequestMethodChange;
use App\Domain\Requisition\Actions\SaveRequisition;
use App\Domain\Requisition\Actions\SubmitRequisition;
use App\Domain\Requisition\Enums\RequisitionStatus;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Filament\Admin\Resources\Budgets\Pages\ViewBudget;
use App\Filament\Admin\Resources\Budgets\RelationManagers\EntriesRelationManager;
use App\Filament\Admin\Resources\Requisitions\Pages\CreateRequisition;
use App\Filament\Admin\Resources\Requisitions\Pages\EditRequisition;
use App\Filament\Admin\Resources\Requisitions\Pages\ListRequisitions;
use App\Filament\Admin\Resources\Requisitions\Pages\ViewRequisition;
use App\Filament\Admin\Resources\Requisitions\RelationManagers\AttachmentsRelationManager;
use App\Filament\Admin\Resources\Requisitions\RelationManagers\MethodChangesRelationManager;
use App\Support\Audit\DocumentTimeline;
use App\Support\CustomFields\SaveCustomFieldDefinition;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Settings\UpdateSettings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

use function Pest\Livewire\livewire;

beforeEach(function () {
    Storage::fake('private');
    $this->office = new Workplace;
    $this->budget = $this->office->budget('100000000');
    $this->submit = fn (PurchaseRequisition $requisition) => app(SubmitRequisition::class)->execute($this->office->requester, $requisition);
    $this->save = fn (PurchaseRequisition $requisition, array $overrides = []) => app(SaveRequisition::class)->execute($this->office->requester, [
        'title' => 'Diubah', 'priority' => 'high', 'needed_at' => now()->addMonth()->toDateString(), 'unplanned_reason' => 'Mendadak', 'items' => [$this->office->line($this->budget)], ...$overrides,
    ], $requisition);
});

function vat(): Tax
{
    return Tax::query()->create(['code' => 'PPN-UJI', 'name' => 'PPN uji', 'kind' => TaxKind::Addition, 'rate' => '12', 'base_numerator' => 11, 'base_denominator' => 12, 'valid_from' => '2020-01-01', 'is_active' => true]);
}

describe('isi PR', function () {
    it('menyimpan banyak item, menghitung total di server, dan menerbitkan nomor', function () {
        $requisition = $this->office->requisition($this->budget, overrides: ['tax_id' => vat()->id, 'items' => [
            $this->office->line($this->budget, '333333.33', ['quantity' => '3', 'estimated_total' => '1']), $this->office->line($this->budget, '100001'), $this->office->line($this->budget, '99'),
        ]]);

        expect($requisition->number)->toStartWith('PR/')->and($requisition->status)->toBe(RequisitionStatus::Draft)
            ->and($requisition->only(['estimated_subtotal', 'estimated_tax', 'estimated_total']))->toBe(['estimated_subtotal' => '1100099.99', 'estimated_tax' => '121011.00', 'estimated_total' => '1221110.99'])
            ->and((string) $requisition->items()->sum('estimated_total'))->toBe('1221110.99');
    });

    it('menolak isi yang tidak sah', function (Closure $line) {
        $requisition = $this->office->requisition($this->budget);
        $total = $requisition->refresh()->estimated_total;
        expect(fn () => ($this->save)($requisition, ['items' => [$line($this->office, $this->budget)]]))->toThrow(ValidationException::class);
        expect($requisition->refresh()->estimated_total)->toBe($total)->and($requisition->title)->not->toBe('Diubah');
    })->with([
        'jumlah nol' => [fn (Workplace $o, Budget $b) => $o->line($b, overrides: ['quantity' => '0'])],
        'pecahan untuk satuan bulat' => [fn (Workplace $o, Budget $b) => $o->line($b, overrides: ['quantity' => '1.5'])],
        'harga nol' => [fn (Workplace $o, Budget $b) => $o->line($b, '0')],
        'kategori nonaktif' => [fn (Workplace $o, Budget $b) => $o->line($b, overrides: ['category_id' => Category::factory()->create(['is_active' => false])->id])],
        'anggaran divisi lain' => [fn (Workplace $o, Budget $b) => $o->line((new Workplace)->budget('1000'))],
        'anggaran kategori lain' => [fn (Workplace $o, Budget $b) => $o->line($o->budget('1000', ['category_id' => Category::factory()->create()->id]), overrides: ['category_id' => Category::factory()->create()->id])],
        'rencana divisi lain' => [fn (Workplace $o, Budget $b) => $o->line($b, overrides: ['plan_item_id' => (new Workplace)->activePlan()->items()->sole()->id])],
    ]);

    it('menerima pecahan sesuai satuan', function () {
        $kg = Unit::query()->create(['code' => 'KG', 'name' => 'Kilogram', 'decimal_places' => 2]);
        expect($this->office->requisition($this->budget, overrides: ['items' => [$this->office->line($this->budget, '10000', ['unit_id' => $kg->id, 'quantity' => '2.25'])]])->estimated_total)->toBe('22500.00');
    });

    it('menolak simpan dari jendela yang sudah usang', function () {
        $requisition = $this->office->requisition($this->budget)->refresh();
        ($this->save)($requisition, ['lock_version' => $requisition->lock_version]);
        expect(fn () => ($this->save)($requisition, ['lock_version' => $requisition->lock_version]))->toThrow(BusinessRuleException::class, 'jendela lain');
    });

    it('memperbarui, menghapus, dan tidak mengambil item PR lain', function () {
        $other = $this->office->requisition($this->budget)->items()->sole();
        $requisition = $this->office->requisition($this->budget, overrides: ['items' => [$this->office->line($this->budget), $this->office->line($this->budget)]]);
        [$first] = $requisition->items()->get()->all();
        ($this->save)($requisition, ['items' => [$this->office->line($this->budget, '5000', ['id' => $first->id]), $this->office->line($this->budget, '7000', ['id' => $other->id])]]);

        expect($requisition->items()->count())->toBe(2)->and($first->refresh()->estimated_price)->toBe('5000.00')
            ->and($other->refresh()->requisition_id)->not->toBe($requisition->id)->and($other->estimated_price)->toBe('1000000.00');
    });
});

describe('pengajuan', function () {
    it('menolak PR yang belum lengkap', function (array $overrides, string $message) {
        $requisition = $this->office->requisition($this->budget, overrides: $overrides);
        expect(fn () => ($this->submit)($requisition))->toThrow(BusinessRuleException::class, $message);
        expect($requisition->refresh()->status)->toBe(RequisitionStatus::Draft);
    })->with([
        'tanpa item' => [['items' => []], 'minimal satu item'],
        'tanpa tanggal' => [['needed_at' => null], 'tanggal dibutuhkan'],
        'tanggal lampau' => [['needed_at' => '2020-01-01'], 'sudah lewat'],
        'di luar rencana tanpa alasan' => [['unplanned_reason' => null], 'di luar rencana'],
        'tahun anggaran lain' => [['needed_at' => '2031-01-01'], 'tahun 2031'],
    ]);

    it('menolak tanpa anggaran, anggaran ditutup, atau field tambahan wajib kosong', function () {
        expect(fn () => ($this->submit)($this->office->requisition(null)))->toThrow(BusinessRuleException::class, 'Pilih anggaran');
        $requisition = $this->office->requisition($this->budget);
        app(SaveCustomFieldDefinition::class)->execute(superAdmin(), ['entity' => 'purchase_requisition', 'key' => 'proyek', 'label' => 'Proyek', 'type' => 'text', 'is_required' => true, 'is_active' => true]);
        expect(fn () => ($this->submit)($requisition))->toThrow(BusinessRuleException::class, 'Proyek');
        ($this->save)($requisition, ['custom_fields' => ['proyek' => 'Kantor baru']]);
        $this->budget->forceFill(['is_active' => false])->save();
        expect(fn () => ($this->submit)($requisition))->toThrow(BusinessRuleException::class, 'ditutup');
    });

    it('mengunci PR setelah diajukan, kecuali diminta revisi', function () {
        $requisition = $this->office->submitted($this->budget);
        expect(fn () => ($this->save)($requisition))->toThrow(AuthorizationException::class)
            ->and(fn () => ($this->submit)($requisition))->toThrow(AuthorizationException::class)
            ->and(fn () => app(AttachRequisitionFile::class)->execute($this->office->requester, $requisition, pdfUpload()))->toThrow(AuthorizationException::class)
            ->and(fn () => app(CancelRequisition::class)->execute($this->office->requester, $requisition, 'x'))->toThrow(AuthorizationException::class);
        actingInAdmin($this->office->requester);
        $this->get("/admin/requisitions/{$requisition->id}/edit")->assertForbidden();

        decide($this->office->head, $requisition, ApprovalDecision::Revise, 'Kurangi');
        $requisition->refresh();
        $this->get("/admin/requisitions/{$requisition->id}")->assertOk()->assertSee('Kurangi');
        ($this->save)($requisition);
        expect(($this->submit)($requisition->refresh())->status)->toBe(RequisitionStatus::Submitted)->and($requisition->refresh()->title)->toBe('Diubah');
    });

    it('berakhir saat ditolak dan tidak membebani anggaran', function () {
        $requisition = $this->office->submitted($this->budget);
        decide($this->office->head, $requisition, ApprovalDecision::Reject, 'Tidak perlu');
        expect($requisition->refresh()->status)->toBe(RequisitionStatus::Rejected)->and($this->budget->refresh()->reserved)->toBe('0.00')
            ->and(fn () => ($this->save)($requisition))->toThrow(AuthorizationException::class);
    });

    it('hanya dibuat peran berizin dan diubah pemohonnya', function () {
        $requisition = $this->office->requisition($this->budget);
        foreach ([$this->office->finance, $this->office->officer, $this->office->management] as $user) {
            expect(fn () => app(SaveRequisition::class)->execute($user, []))->toThrow(AuthorizationException::class);
        }
        foreach ([$this->office->head, $this->office->member(RoleName::Requester), (new Workplace)->requester] as $user) {
            expect(fn () => app(SaveRequisition::class)->execute($user, [], $requisition))->toThrow(AuthorizationException::class)
                ->and(fn () => app(SubmitRequisition::class)->execute($user, $requisition))->toThrow(AuthorizationException::class);
        }
    });
});

describe('anggaran', function () {
    it('dicadangkan sebesar estimasi termasuk pajak setelah persetujuan terakhir', function () {
        $requisition = $this->office->requisition($this->budget, overrides: ['tax_id' => vat()->id, 'items' => [$this->office->line($this->budget, '40000000')]]);
        ($this->submit)($requisition);
        decide($this->office->head, $requisition);
        expect($this->budget->refresh()->reserved)->toBe('0.00');
        decide($this->office->manager, $requisition);
        expect($this->budget->refresh()->reserved)->toBe('44400000.00')->and($requisition->refresh()->status)->toBe(RequisitionStatus::Approved);
        $this->artisan('budget:reconcile')->assertSuccessful();
    });

    it('membebani setiap anggaran sesuai barisnya', function () {
        $second = $this->office->budget('5000000');
        $requisition = $this->office->requisition($this->budget, overrides: ['items' => [$this->office->line($this->budget, '3000000'), $this->office->line($second, '5000000'), $this->office->line($this->budget, '1000000')]]);
        ($this->submit)($requisition);
        decide($this->office->head, $requisition);
        expect($this->budget->refresh()->reserved)->toBe('4000000.00')->and($second->refresh()->available()->amount)->toBe('0.00');
    });

    it('memblokir pengajuan yang melebihi sisa, menghitung semua baris bersama', function () {
        $requisition = $this->office->requisition($this->budget, overrides: ['items' => [$this->office->line($this->budget, '60000000'), $this->office->line($this->budget, '40000001')]]);
        expect(fn () => ($this->submit)($requisition))->toThrow(BusinessRuleException::class, 'tidak cukup');
    });

    it('membatalkan persetujuan bila sisa habis dipakai PR lain', function () {
        $first = $this->office->submitted($this->budget, '9000000');
        $budget = $this->budget;
        app(AllocateBudget::class)->execute($this->office->finance, $budget, '8000000', 'Dipotong');
        expect(fn () => decide($this->office->head, $first))->toThrow(BusinessRuleException::class, 'tidak cukup');
        expect($first->refresh()->status)->toBe(RequisitionStatus::Submitted)->and(currentStep($first)->acted_by)->toBeNull()->and($budget->refresh()->reserved)->toBe('0.00');
    });

    it('menjadi peringatan dengan persetujuan Finance bila diatur', function () {
        app(UpdateSettings::class)->execute(superAdmin(), ['budget.overrun_policy' => 'warn']);
        $budget = $this->office->budget('1000000');
        $requisition = $this->office->submitted($budget, '3000000');
        expect($requisition->is_over_budget)->toBeTrue()->and($requisition->approvalRequests()->sole()->steps->map->approverLabel()->all())->toBe(['Kepala divisi', 'Finance']);
        decide($this->office->head, $requisition);
        expect($budget->refresh()->reserved)->toBe('0.00');
        decide($this->office->finance, $requisition);
        expect($budget->refresh()->available()->amount)->toBe('-2000000.00');

        expect($this->office->submitted($this->budget, '3000000')->approvalRequests()->sole()->steps)->toHaveCount(1);
    });

    it('dilepas saat PR yang disetujui dibatalkan', function () {
        $requisition = $this->office->approved($this->budget, '9000000');
        expect($this->budget->refresh()->reserved)->toBe('9000000.00')
            ->and(fn () => app(CancelRequisition::class)->execute($this->office->officer, $requisition, ''))->toThrow(ValidationException::class)
            ->and(fn () => app(CancelRequisition::class)->execute($this->office->finance, $requisition, 'x'))->toThrow(AuthorizationException::class);
        app(CancelRequisition::class)->execute($this->office->officer, $requisition, 'Tidak jadi');
        expect($this->budget->refresh()->reserved)->toBe('0.00')->and($requisition->refresh()->status)->toBe(RequisitionStatus::Cancelled)
            ->and($this->budget->entries()->pluck('type')->map->value->all())->toBe(['allocation', 'reserve', 'reserve_release']);
        $this->artisan('budget:reconcile')->assertSuccessful();
    });

    it('membolehkan pemohon membatalkan draft, tetapi petugas pengadaan tidak', function () {
        $requisition = $this->office->requisition($this->budget);
        expect(fn () => app(CancelRequisition::class)->execute($this->office->officer, $requisition, 'x'))->toThrow(AuthorizationException::class);
        expect(app(CancelRequisition::class)->execute($this->office->requester, $requisition, 'Batal')->status)->toBe(RequisitionStatus::Cancelled);
    });
});

describe('rencana', function () {
    beforeEach(function () {
        $plan = $this->office->activePlan([['name' => 'Laptop rencana', 'estimated_amount' => '50000000']]);
        $this->planItem = $plan->items()->sole();
        $this->allocate = function () use ($plan): Budget {
            app(AllocatePlanBudgets::class)->execute($this->office->finance, $plan, app(AllocatePlanBudgets::class)->proposals($plan));

            return $this->planItem->refresh()->budget()->firstOrFail();
        };
        $this->planned = fn (?Budget $budget) => $this->office->requisition($budget, overrides: ['unplanned_reason' => null, 'items' => [$this->office->line($budget, overrides: ['plan_item_id' => $this->planItem->id, 'category_id' => $this->planItem->category_id])]]);
    });

    it('dapat dirujuk tanpa alasan setelah dialokasikan', function () {
        expect(fn () => ($this->submit)(($this->planned)($this->budget)))->toThrow(BusinessRuleException::class, 'belum dialokasikan');
        $budget = ($this->allocate)();
        $requisition = ($this->planned)($budget);
        expect($requisition->is_unplanned)->toBeFalse()->and(($this->submit)($requisition)->status)->toBe(RequisitionStatus::Submitted);
        expect(fn () => ($this->submit)(($this->planned)($this->budget)))->toThrow(BusinessRuleException::class, 'berbeda dengan anggaran di rencana');
    });

    it('memperlihatkan sisa rencana dan sisa anggaran di formulir', function () {
        $budget = ($this->allocate)();
        actingInAdmin($this->office->requester);
        livewire(CreateRequisition::class)
            ->set('data.items', ['a' => ['plan_item_id' => null]])
            ->set('data.items.a.plan_item_id', $this->planItem->id)
            ->assertSet('data.items.a.budget_id', $budget->id)->assertSet('data.items.a.category_id', $this->planItem->category_id)->assertSet('data.items.a.description', 'Laptop rencana')
            ->assertSee('sisa Rp50.000.000')->assertSee('Sisa anggaran Rp50.000.000 dari alokasi Rp50.000.000');
    });
});

describe('salin', function () {
    it('membuat draft baru milik penyalin tanpa tanggal, lampiran, dan persetujuan', function () {
        $source = $this->office->requisition($this->budget);
        app(AttachRequisitionFile::class)->execute($this->office->requester, $source, pdfUpload());
        ($this->submit)($source);
        $colleague = $this->office->member(RoleName::Requester);
        $copy = app(CopyRequisition::class)->execute($colleague, $source->refresh());

        expect($copy->only(['requester_id', 'status', 'needed_at', 'copied_from_id']))->toBe(['requester_id' => $colleague->id, 'status' => RequisitionStatus::Draft, 'needed_at' => null, 'copied_from_id' => $source->id])
            ->and($copy->number)->not->toBe($source->number)->and($copy->estimated_total)->toBe($source->estimated_total)
            ->and($copy->items()->sole()->budget_id)->toBe($this->budget->id)->and($copy->attachments()->count())->toBe(0)->and($copy->approvalRequests()->count())->toBe(0);
    });

    it('ditolak untuk divisi lain dan item yang satuannya nonaktif', function () {
        $source = $this->office->requisition($this->budget);
        expect(fn () => app(CopyRequisition::class)->execute((new Workplace)->requester, $source))->toThrow(AuthorizationException::class);
        $this->office->unit()->forceFill(['is_active' => false])->save();
        expect(fn () => app(CopyRequisition::class)->execute($this->office->requester, $source))->toThrow(BusinessRuleException::class, 'nonaktif');
    });
});

it('menulis linimasa dari pembuatan sampai pembatalan', function () {
    $requisition = $this->office->approved($this->budget);
    app(CancelRequisition::class)->execute($this->office->requester, $requisition, 'Tidak jadi');
    $labels = array_column(app(DocumentTimeline::class)->entries($requisition, ['requisition', 'approval']), 'label');
    expect($labels)->toBe(['PR dibatalkan', 'PR disetujui penuh, anggaran dicadangkan', 'Disetujui (Kepala divisi)', 'PR diajukan', 'PR dibuat']);
});

describe('layar', function () {
    it('membuat, mengubah, melampirkan, mengajukan, menyetujui, menyalin, dan membatalkan', function () {
        actingInAdmin($this->office->requester);
        livewire(CreateRequisition::class)->fillForm(['title' => 'Laptop staf', 'priority' => 'normal', 'needed_at' => now()->addMonth()->toDateString(), 'unplanned_reason' => 'Rusak'])
            ->set('data.items', ['a' => [...$this->office->line($this->budget), 'estimated_price' => '1.500.000,50', 'quantity' => '2']])
            ->assertSee('Rp3.000.001')->call('create')->assertHasNoFormErrors();
        $requisition = PurchaseRequisition::query()->sole();
        expect($requisition->estimated_total)->toBe('3000001.00');

        livewire(EditRequisition::class, ['record' => $requisition->id])->fillForm(['title' => 'Laptop staf baru'])->call('save')->assertHasNoFormErrors();
        expect($requisition->refresh()->title)->toBe('Laptop staf baru')->and($requisition->items()->sole()->estimated_price)->toBe('1500000.50');

        $files = ['ownerRecord' => $requisition, 'pageClass' => ViewRequisition::class];
        livewire(AttachmentsRelationManager::class, $files)->callTableAction('upload', data: ['file' => pdfUpload('spek.pdf')])->assertHasNoErrors();
        livewire(ViewRequisition::class, ['record' => $requisition->id])->assertSee('Siap diajukan')->assertSee($this->budget->code)->callAction('submit')->assertHasNoErrors();
        $files['ownerRecord'] = $requisition->refresh();
        livewire(AttachmentsRelationManager::class, $files)->assertTableActionHidden('upload')->assertTableActionHidden('remove', $requisition->attachments()->sole());

        actingInAdmin($this->office->head);
        livewire(ViewRequisition::class, ['record' => $requisition->id])->assertActionVisible('approve')->assertActionHidden('edit')->callAction('approve', ['note' => 'Oke'])->assertHasNoErrors();
        expect($requisition->refresh()->status)->toBe(RequisitionStatus::Approved);

        actingInAdmin($this->office->requester);
        livewire(ViewRequisition::class, ['record' => $requisition->id])->assertActionHidden('submit')->callAction('copy')->assertHasNoErrors();
        expect(PurchaseRequisition::query()->count())->toBe(2);
        livewire(ViewRequisition::class, ['record' => $requisition->id])->callAction('cancel', ['reason' => 'Batal'])->assertHasNoErrors();
        expect($requisition->refresh()->status)->toBe(RequisitionStatus::Cancelled);
    });

    it('menampilkan alasan penolakan sebagai pesan, bukan galat', function () {
        $requisition = $this->office->requisition($this->budget, '200000000');
        actingInAdmin($this->office->requester);
        livewire(ViewRequisition::class, ['record' => $requisition->id])->callAction('submit')->assertNotified('Tidak dapat diproses');
        expect($requisition->refresh()->status)->toBe(RequisitionStatus::Draft);
    });

    it('membatasi daftar, detail, dan lampiran ke yang berhak', function () {
        $requisition = $this->office->requisition($this->budget);
        $url = app(AttachRequisitionFile::class)->execute($this->office->requester, $requisition, pdfUpload())->url();
        $other = new Workplace;

        foreach ([[$other->requester, false], [internalUser(RoleName::Warehouse), null], [$this->office->officer, true], [internalUser(RoleName::Auditor), true], [$this->office->head, true]] as [$user, $allowed]) {
            $this->flushSession();
            actingInAdmin($user);
            $this->get("/admin/requisitions/{$requisition->id}")->assertStatus($allowed === true ? 200 : 403);
            $this->get($url)->assertStatus($allowed === true ? 200 : 404);
            if ($allowed !== null) {
                $list = livewire(ListRequisitions::class);
                $allowed ? $list->assertCanSeeTableRecords([$requisition]) : $list->assertCanNotSeeTableRecords([$requisition]);
            }
        }
    });

    it('memberi akses lampiran kepada penyetuju tanpa izin modul', function () {
        $deputy = internalUser(RoleName::Warehouse);
        $requisition = $this->office->requisition($this->budget);
        $url = app(AttachRequisitionFile::class)->execute($this->office->requester, $requisition, pdfUpload())->url();
        ($this->submit)($requisition);
        actingInAdmin($deputy);
        $approval = "/admin/approvals/{$requisition->approvalRequests()->sole()->id}";
        $this->get($approval)->assertForbidden();
        delegate($this->office->head, $deputy);
        $this->get($approval)->assertOk()->assertSee('Laptop kerja')->assertSee('berkas.pdf');
        $this->get($url)->assertOk();
    });

    it('memuat daftar dan formulir dengan jumlah query tetap', function () {
        actingInAdmin($this->office->requester);
        $count = function (string $url): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get($url)->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $first = $this->office->requisition($this->budget);
        [$list, $view, $edit] = [$count('/admin/requisitions'), $count("/admin/requisitions/{$first->id}"), $count("/admin/requisitions/{$first->id}/edit")];
        $many = $this->office->requisition($this->budget, overrides: ['items' => array_fill(0, 8, $this->office->line($this->budget))]);
        foreach (range(1, 5) as $ignored) {
            $this->office->requisition($this->budget);
        }
        expect($count('/admin/requisitions'))->toBeLessThanOrEqual($list + 1)->and($count("/admin/requisitions/{$many->id}"))->toBeLessThanOrEqual($view + 1)->and($count("/admin/requisitions/{$many->id}/edit"))->toBeLessThanOrEqual($edit + 1);
    });
});

it('menghapus lampiran hanya selama draft', function () {
    $requisition = $this->office->requisition($this->budget);
    $file = app(AttachRequisitionFile::class)->execute($this->office->requester, $requisition, pdfUpload());
    $foreign = app(AttachRequisitionFile::class)->execute($this->office->requester, $this->office->requisition($this->budget), pdfUpload());
    expect(fn () => app(RemoveRequisitionFile::class)->execute($this->office->requester, $requisition, $foreign))->toThrow(Exception::class);
    app(RemoveRequisitionFile::class)->execute($this->office->requester, $requisition, $file);
    expect($requisition->attachments()->count())->toBe(0);
});

it('menampilkan beberapa lampiran, usulan metode, dan mutasi anggaran sekaligus', function () {
    $requisition = $this->office->requisition($this->budget, '50000000');
    foreach ([1, 2, 3] as $ignored) {
        app(AttachRequisitionFile::class)->execute($this->office->requester, $requisition, pdfUpload());
    }
    ($this->submit)($requisition);
    decide($this->office->head, $requisition);
    decide($this->office->manager, $requisition);
    foreach ([1, 2] as $ignored) {
        decide($this->office->manager, app(RequestMethodChange::class)->execute($this->office->officer, $requisition->refresh(), ['method' => 'direct', 'reason' => 'x']), ApprovalDecision::Reject);
    }

    actingInAdmin($this->office->finance);
    livewire(EntriesRelationManager::class, ['ownerRecord' => $this->budget->fresh(), 'pageClass' => ViewBudget::class])->assertCanSeeTableRecords($this->budget->entries()->get());
    actingInAdmin($this->office->officer);
    $params = ['ownerRecord' => $requisition->fresh(), 'pageClass' => ViewRequisition::class];
    livewire(AttachmentsRelationManager::class, $params)->assertCanSeeTableRecords($requisition->attachments()->get());
    livewire(MethodChangesRelationManager::class, $params)->assertCanSeeTableRecords($requisition->methodChanges()->get());
});
