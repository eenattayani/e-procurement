<?php

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Budget\Actions\AllocateBudget;
use App\Domain\Budget\Actions\SaveBudget;
use App\Domain\Budget\BudgetLedger;
use App\Domain\Budget\Enums\BudgetEntryType;
use App\Domain\Budget\Models\Budget;
use App\Domain\Budget\Models\BudgetEntry;
use App\Filament\Admin\Resources\Budgets\Pages\CreateBudget;
use App\Filament\Admin\Resources\Budgets\Pages\ListBudgets;
use App\Filament\Admin\Resources\Budgets\Pages\ViewBudget;
use App\Filament\Admin\Resources\Budgets\RelationManagers\EntriesRelationManager;
use App\Support\Audit\AuditEntry;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Money\Money;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

use function Pest\Livewire\livewire;

beforeEach(function () {
    $this->office = new Workplace;
    $this->ledger = app(BudgetLedger::class);
});

/** @param array<string, string> $deltas */
function post(Budget $budget, BudgetEntryType $type, array $deltas, string $key, bool $allowOverrun = false): BudgetEntry
{
    return DB::transaction(fn () => app(BudgetLedger::class)->post($budget->id, $type, array_map(Money::of(...), $deltas), $budget, $key, allowOverrun: $allowOverrun));
}

describe('ledger', function () {
    it('mengikuti contoh PR, PO, dan invoice di ARCHITECTURE bagian 7', function () {
        $budget = $this->office->budget('100000000');
        $available = fn (): string => $budget->refresh()->available()->amount;

        expect($available())->toBe('100000000.00');
        post($budget, BudgetEntryType::Reserve, ['reserved' => '40000000'], 'pr');
        expect($available())->toBe('60000000.00');
        post($budget, BudgetEntryType::Commit, ['reserved' => '-40000000', 'committed' => '36000000'], 'po');
        expect($available())->toBe('64000000.00');
        post($budget, BudgetEntryType::Realize, ['committed' => '-20000000', 'realized' => '20000000'], 'invoice');
        expect($available())->toBe('64000000.00');
        post($budget, BudgetEntryType::CommitRelease, ['committed' => '-16000000'], 'tutup');
        expect($available())->toBe('80000000.00')
            ->and($budget->only(['allocated', 'reserved', 'committed', 'realized']))->toBe(['allocated' => '100000000.00', 'reserved' => '0.00', 'committed' => '0.00', 'realized' => '20000000.00'])
            ->and($this->ledger->discrepancies())->toBe([]);
    });

    it('memakai seluruh sisa, tetapi menolak satu sen lebih', function () {
        $budget = $this->office->budget('1000');
        expect(fn () => post($budget, BudgetEntryType::Reserve, ['reserved' => '1000.01'], 'lebih'))->toThrow(BusinessRuleException::class, 'tidak cukup');
        expect($budget->refresh()->reserved)->toBe('0.00')->and($budget->entries()->count())->toBe(1);

        post($budget, BudgetEntryType::Reserve, ['reserved' => '1000'], 'pas');
        expect($budget->refresh()->available()->amount)->toBe('0.00');
    });

    it('hanya membukukan sekali untuk kunci yang sama', function () {
        $budget = $this->office->budget('1000');
        $first = post($budget, BudgetEntryType::Reserve, ['reserved' => '600'], 'pr:1');
        $second = post($budget, BudgetEntryType::Reserve, ['reserved' => '600'], 'pr:1');

        expect($second->id)->toBe($first->id)->and($budget->refresh()->reserved)->toBe('600.00');
    });

    it('membolehkan kelebihan yang disetujui dan pelepasan saat saldo masih negatif', function () {
        $budget = $this->office->budget('1000');
        post($budget, BudgetEntryType::Reserve, ['reserved' => '1500'], 'a', allowOverrun: true);
        post($budget, BudgetEntryType::ReserveRelease, ['reserved' => '-100'], 'b');
        expect($budget->refresh()->available()->amount)->toBe('-400.00');
    });

    it('menolak pelepasan melebihi saldo tercatat dan pembukuan di luar transaksi', function () {
        $budget = $this->office->budget('1000');
        expect(fn () => post($budget, BudgetEntryType::ReserveRelease, ['reserved' => '-1'], 'x'))->toThrow(BusinessRuleException::class, 'melebihi saldo');
    });

    it('menolak perubahan dan penghapusan mutasi di aplikasi maupun database', function () {
        $entry = $this->office->budget('1000')->entries()->sole();
        expect(fn () => $entry->forceFill(['reason' => 'x'])->save())->toThrow(LogicException::class)
            ->and(fn () => $entry->delete())->toThrow(LogicException::class)
            ->and(fn () => DB::table('budget_entries')->where('id', $entry->id)->update(['reason' => 'x']))->toThrow(QueryException::class)
            ->and(fn () => DB::table('budget_entries')->where('id', $entry->id)->delete())->toThrow(QueryException::class);
    });

    it('melaporkan ringkasan yang berbeda dari mutasi tanpa memperbaikinya', function () {
        $budget = $this->office->budget('1000');
        $this->artisan('budget:reconcile')->assertSuccessful();

        DB::table('budgets')->where('id', $budget->id)->update(['reserved' => '5.00']);
        expect($this->ledger->discrepancies())->toBe([['budget_id' => $budget->id, 'code' => $budget->code, 'balance' => 'reserved', 'recorded' => '5.00', 'entries' => '0.00']]);
        $this->artisan('budget:reconcile')->assertFailed();
        expect($budget->refresh()->reserved)->toBe('5.00');
    });
});

describe('alokasi', function () {
    it('dibuat Finance dan setiap perubahan tercatat', function () {
        $budget = $this->office->budget('1000');
        app(AllocateBudget::class)->execute($this->office->finance, $budget, '2500', 'Tambahan');

        expect($budget->refresh()->allocated)->toBe('2500.00')
            ->and($budget->entries()->pluck('delta_allocated')->all())->toBe(['1000.00', '1500.00'])
            ->and(AuditEntry::query()->where('event', 'budget.allocated')->latest('id')->first()->properties->get('note'))->toBe('Tambahan');
    });

    it('tidak boleh turun di bawah pemakaian', function () {
        $budget = $this->office->budget('1000');
        post($budget, BudgetEntryType::Reserve, ['reserved' => '600'], 'pr');
        expect(fn () => app(AllocateBudget::class)->execute($this->office->finance, $budget, '599.99', 'Potong'))->toThrow(BusinessRuleException::class, 'sudah terpakai');
        expect(app(AllocateBudget::class)->execute($this->office->finance, $budget, '600', 'Potong')->available()->amount)->toBe('0.00');
    });

    it('menolak nilai tidak sah, tanpa alasan, dan kode ganda dalam setahun', function () {
        $budget = $this->office->budget('1000');
        $save = fn (array $data) => app(SaveBudget::class)->execute($this->office->finance, [...$budget->only(['fiscal_year', 'division_id', 'code', 'name', 'funding_source', 'is_active']), 'allocated' => '1', ...$data]);

        expect(fn () => app(AllocateBudget::class)->execute($this->office->finance, $budget, '-1', 'x'))->toThrow(ValidationException::class)
            ->and(fn () => app(AllocateBudget::class)->execute($this->office->finance, $budget, '10', ''))->toThrow(ValidationException::class)
            ->and(fn () => $save([]))->toThrow(ValidationException::class)
            ->and($save(['fiscal_year' => $budget->fiscal_year + 1])->code)->toBe($budget->code);
    });

    it('mengunci tahun, divisi, dan kategori setelah terpakai', function () {
        $budget = $this->office->budget('1000');
        post($budget, BudgetEntryType::Reserve, ['reserved' => '1'], 'pr');
        $data = $budget->only(['fiscal_year', 'division_id', 'code', 'name', 'funding_source', 'is_active']);

        expect(fn () => app(SaveBudget::class)->execute($this->office->finance, [...$data, 'fiscal_year' => 2030], $budget))->toThrow(BusinessRuleException::class)
            ->and(app(SaveBudget::class)->execute($this->office->finance, [...$data, 'name' => 'Nama baru'], $budget)->name)->toBe('Nama baru');
    });

    it('ditolak untuk peran selain Finance', function (RoleName $role) {
        $budget = $this->office->budget('1000');
        $user = $this->office->member($role);
        expect(fn () => app(AllocateBudget::class)->execute($user, $budget, '5', 'x'))->toThrow(AuthorizationException::class)
            ->and(fn () => app(SaveBudget::class)->execute($user, []))->toThrow(AuthorizationException::class);
    })->with([RoleName::Requester, RoleName::DivisionHead, RoleName::ProcurementManager, RoleName::Management, RoleName::Auditor, RoleName::SuperAdmin]);
});

describe('layar', function () {
    it('membuat anggaran, mengubah alokasi, dan menampilkan mutasi', function () {
        actingInAdmin($this->office->finance);
        livewire(CreateBudget::class)->fillForm([
            'fiscal_year' => now()->year, 'division_id' => $this->office->division->id, 'code' => 'ti-opex', 'name' => 'Opex TI', 'funding_source' => 'Opex', 'allocated' => '15.000.000,50',
        ])->call('create')->assertHasNoFormErrors();

        $budget = Budget::query()->sole();
        expect($budget->allocated)->toBe('15000000.50')->and($budget->code)->toBe('TI-OPEX');

        livewire(ViewBudget::class, ['record' => $budget->id])->assertSee('Rp15.000.000,50')
            ->callAction('allocate', ['allocated' => '20.000.000', 'reason' => 'Tambahan'])->assertHasNoErrors();
        expect($budget->refresh()->allocated)->toBe('20000000.00');

        livewire(EntriesRelationManager::class, ['ownerRecord' => $budget, 'pageClass' => ViewBudget::class])->assertCanSeeTableRecords($budget->entries)->assertSee('Tambahan');
    });

    it('membatasi pemohon ke divisinya, termasuk lewat URL', function () {
        $own = $this->office->budget('1000');
        $other = (new Workplace)->budget('1000');
        actingInAdmin($this->office->requester);

        livewire(ListBudgets::class)->assertCanSeeTableRecords([$own])->assertCanNotSeeTableRecords([$other])->assertActionHidden('create');
        $this->get("/admin/budgets/{$own->id}")->assertOk();
        $this->get("/admin/budgets/{$other->id}")->assertNotFound();
        $this->get('/admin/budgets/create')->assertForbidden();
        $this->get("/admin/budgets/{$own->id}/edit")->assertForbidden();
        livewire(ViewBudget::class, ['record' => $own->id])->assertActionHidden('allocate');
    });

    it('menampilkan semua divisi kepada auditor tanpa hak ubah', function () {
        $budgets = [$this->office->budget('1000'), (new Workplace)->budget('1000')];
        actingInAdmin(internalUser(RoleName::Auditor));
        livewire(ListBudgets::class)->assertCanSeeTableRecords($budgets);
        livewire(ViewBudget::class, ['record' => $budgets[0]->id])->assertActionHidden('allocate')->assertActionHidden('edit');
    });
});
