<?php

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Master\Actions\DeleteHoliday;
use App\Domain\Master\Actions\SaveCategory;
use App\Domain\Master\Actions\SaveHoliday;
use App\Domain\Master\Actions\SaveItem;
use App\Domain\Master\Actions\SavePaymentTerm;
use App\Domain\Master\Actions\SaveTax;
use App\Domain\Master\Actions\SaveUnit;
use App\Domain\Master\Enums\ItemType;
use App\Domain\Master\Models\Category;
use App\Domain\Master\Models\Holiday;
use App\Domain\Master\Models\Item;
use App\Domain\Master\Models\Tax;
use App\Domain\Vendor\Actions\SaveVendorDocumentType;
use App\Domain\Vendor\Models\VendorDocumentType;
use App\Filament\Admin\Resources\Master\Categories\Pages\ManageCategories;
use App\Filament\Admin\Resources\Master\Holidays\Pages\ManageHolidays;
use App\Filament\Admin\Resources\Master\Items\ItemResource;
use App\Filament\Admin\Resources\Master\Items\Pages\ManageItems;
use App\Filament\Admin\Resources\Master\PaymentTerms\Pages\ManagePaymentTerms;
use App\Filament\Admin\Resources\Master\Taxes\Pages\ManageTaxes;
use App\Filament\Admin\Resources\Master\Units\Pages\ManageUnits;
use App\Filament\Admin\Resources\Master\VendorDocumentTypes\Pages\ManageVendorDocumentTypes;
use App\Support\Audit\AuditEntry;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Money\Money;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

use function Pest\Livewire\livewire;

function category(array $data = [], ?Category $category = null): Category
{
    return app(SaveCategory::class)->execute(superAdmin(), ['code' => fake()->unique()->bothify('K####'), 'name' => 'Kategori', 'type' => 'goods', 'is_active' => true, ...$data], $category);
}

function item(array $data = [], ?Item $item = null): Item
{
    $unit = app(SaveUnit::class)->execute(superAdmin(), ['code' => fake()->unique()->bothify('U####'), 'name' => 'Unit', 'decimal_places' => 0, 'is_active' => true]);

    return app(SaveItem::class)->execute(superAdmin(), ['code' => fake()->unique()->bothify('B####'), 'name' => 'Kertas', 'category_id' => category()->id, 'unit_id' => $unit->id, 'is_active' => true, ...$data], $item);
}

function tax(array $data = [], ?Tax $tax = null): Tax
{
    return app(SaveTax::class)->execute(superAdmin(), [
        'code' => 'PPN', 'name' => 'PPN', 'kind' => 'addition', 'rate' => '12', 'base_numerator' => 11, 'base_denominator' => 12,
        'valid_from' => '2026-01-01', 'valid_until' => null, 'is_active' => true, ...$data,
    ], $tax);
}

describe('kategori', function () {
    it('menolak lingkaran induk', function () {
        $a = category();
        $b = category(['parent_id' => $a->id]);
        $c = category(['parent_id' => $b->id]);

        expect(fn () => category(['parent_id' => $c->id], $a))->toThrow(BusinessRuleException::class, 'dirinya sendiri')
            ->and(fn () => category(['parent_id' => $a->id], $a))->toThrow(BusinessRuleException::class);
    });

    it('menjaga jenis yang sama dengan induk dan isi kategori', function () {
        $parent = category();
        expect(fn () => category(['type' => 'service', 'parent_id' => $parent->id]))->toThrow(BusinessRuleException::class, 'sama dengan induknya');

        category(['parent_id' => $parent->id]);
        expect(fn () => category(['type' => 'service'], $parent))->toThrow(BusinessRuleException::class, 'sudah dipakai');
    });

    it('tidak dapat dinonaktifkan selama masih dipakai', function () {
        $item = item();
        expect(fn () => category(['is_active' => false], $item->category))->toThrow(BusinessRuleException::class);

        app(SaveItem::class)->execute(superAdmin(), [...$item->only($item->getFillable()), 'is_active' => false], $item);
        expect(category(['is_active' => false], $item->category)->is_active)->toBeFalse();
    });
});

describe('barang dan jasa', function () {
    it('mengikuti jenis kategori dan kodenya unik tanpa membedakan huruf', function () {
        $item = item(['code' => ' jasa-01 ', 'category_id' => category(['type' => 'service'])->id, 'reference_price' => '1250000.50']);
        expect($item->type)->toBe(ItemType::Service)->and($item->code)->toBe('JASA-01')->and($item->refresh()->reference_price)->toBe('1250000.50');

        expect(fn () => item(['code' => 'Jasa-01']))->toThrow(ValidationException::class);
    });

    it('menolak harga dan kode yang tidak sah', function (array $data) {
        expect(fn () => item($data))->toThrow(ValidationException::class);
    })->with([
        'harga negatif' => [['reference_price' => '-1']],
        'tiga desimal' => [['reference_price' => '1.234']],
        'kode berspasi' => [['code' => 'A B']],
    ]);

    it('menolak kategori nonaktif', function () {
        item(['category_id' => category(['is_active' => false])->id]);
    })->throws(ValidationException::class, 'nonaktif');
});

describe('pajak', function () {
    it('menolak masa berlaku yang bertumpuk untuk kode yang sama', function () {
        $old = tax(['valid_from' => '2025-01-01', 'valid_until' => '2025-12-31']);
        tax(['valid_from' => '2026-01-01']);

        expect(fn () => tax(['valid_from' => '2026-06-01']))->toThrow(ValidationException::class, 'bertumpuk')
            ->and(fn () => tax(['valid_from' => '2024-01-01', 'valid_until' => '2025-01-01']))->toThrow(ValidationException::class)
            ->and(fn () => tax(['valid_from' => '2025-01-01', 'valid_until' => null], $old))->toThrow(ValidationException::class)
            ->and(tax(['code' => 'PPH23', 'kind' => 'withholding', 'valid_from' => '2026-06-01'])->exists)->toBeTrue();
    });

    it('memilih tarif yang berlaku pada tanggal, termasuk tepat di batasnya', function (string $date, ?string $rate) {
        tax(['rate' => '11', 'valid_from' => '2025-01-01', 'valid_until' => '2025-12-31']);
        tax(['rate' => '12', 'valid_from' => '2026-01-01']);

        expect(Tax::query()->validOn($date)->first()?->rate)->toBe($rate);
    })->with([['2024-12-31', null], ['2025-01-01', '11.0000'], ['2025-12-31', '11.0000'], ['2026-01-01', '12.0000'], ['2030-01-01', '12.0000']]);

    it('menghitung dengan faktor DPP pecahan dan membulatkan sekali ke rupiah', function (string $base, string $rate, int $num, int $den, string $expected) {
        expect(tax(['rate' => $rate, 'base_numerator' => $num, 'base_denominator' => $den])->amountFor(Money::of($base))->amount)->toBe($expected);
    })->with([
        'faktor 11/12 tanpa selisih' => ['100000000000', '12', 11, 12, '11000000000.00'],
        'faktor penuh' => ['1000000', '11', 1, 1, '110000.00'],
        'setengah dibulatkan ke atas' => ['50', '1', 1, 1, '1.00'],
        'tidak dibulatkan dua kali' => ['49.99', '0.9999', 1, 1, '0.00'],
        'nol' => ['0', '12', 11, 12, '0.00'],
    ]);

    it('menolak tarif dan periode yang tidak sah', function (array $data) {
        expect(fn () => tax($data))->toThrow(ValidationException::class);
    })->with([[['rate' => '101']], [['rate' => '-1']], [['base_denominator' => 0]], [['valid_until' => '2025-12-31']]]);
});

describe('syarat bayar, hari libur, dan jenis dokumen', function () {
    it('memeriksa batas dan keunikan', function () {
        $admin = superAdmin();
        $term = ['code' => 'NET30', 'name' => 'Net 30', 'due_days' => 30, 'is_active' => true];
        app(SavePaymentTerm::class)->execute($admin, $term);
        app(SaveHoliday::class)->execute($admin, ['date' => '2027-01-01', 'name' => 'Tahun baru']);

        expect(fn () => app(SavePaymentTerm::class)->execute($admin, $term))->toThrow(ValidationException::class)
            ->and(fn () => app(SavePaymentTerm::class)->execute($admin, [...$term, 'code' => 'X', 'due_days' => -1]))->toThrow(ValidationException::class)
            ->and(fn () => app(SaveHoliday::class)->execute($admin, ['date' => '2027-01-01', 'name' => 'Ganda']))->toThrow(ValidationException::class);
    });

    it('menghapus hari libur dengan audit', function () {
        $holiday = app(SaveHoliday::class)->execute(superAdmin(), ['date' => '2027-01-01', 'name' => 'Tahun baru']);
        expect(fn () => app(DeleteHoliday::class)->execute(internalUser(RoleName::Finance), $holiday))->toThrow(AuthorizationException::class);

        app(DeleteHoliday::class)->execute(superAdmin(), $holiday);
        expect(Holiday::query()->count())->toBe(0)
            ->and(AuditEntry::query()->where(['subject_type' => 'holiday', 'event' => 'deleted'])->count())->toBe(1);
    });

    it('instalasi baru memiliki jenis dokumen wajib yang dapat diubah klien', function () {
        $type = VendorDocumentType::query()->where('code', 'AKTA')->sole();
        app(SaveVendorDocumentType::class)->execute(superAdmin(), ['code' => 'AKTA-BARU', 'name' => 'Akta', 'is_required' => false, 'has_expiry' => false, 'is_active' => true], $type);

        $this->seed();
        expect(VendorDocumentType::query()->pluck('code')->all())->toEqualCanonicalizing(['NPWP', 'NIB', 'AKTA-BARU']);
    });
});

it('menolak semua penyimpanan tanpa izin', function (string $action, array $data) {
    expect(fn () => app($action)->execute(internalUser(RoleName::ProcurementManager), $data))->toThrow(AuthorizationException::class);
})->with([
    [SaveCategory::class, []], [SaveUnit::class, []], [SaveItem::class, []], [SaveTax::class, []],
    [SavePaymentTerm::class, []], [SaveHoliday::class, []], [SaveVendorDocumentType::class, []],
]);

describe('layar', function () {
    $pages = [
        'barang' => ManageItems::class, 'kategori' => ManageCategories::class, 'satuan' => ManageUnits::class, 'pajak' => ManageTaxes::class,
        'syarat bayar' => ManagePaymentTerms::class, 'hari libur' => ManageHolidays::class, 'jenis dokumen' => ManageVendorDocumentTypes::class,
    ];

    it('hanya dapat diubah oleh pengelola master data', function (string $page) {
        actingInAdmin(internalUser(RoleName::Requester));
        livewire($page)->assertOk()->assertActionHidden('create');

        actingInAdmin(superAdmin());
        livewire($page)->assertOk()->assertActionVisible('create');
    })->with($pages);

    it('membuat, mengubah, dan menampilkan galat pada field', function () {
        actingInAdmin(superAdmin());
        $item = item();
        item();

        livewire(ManageItems::class)
            ->assertCanSeeTableRecords(Item::query()->get())
            ->callAction('create', ['code' => $item->code, 'name' => 'Ganda', 'category_id' => $item->category_id, 'unit_id' => $item->unit_id, 'is_active' => true])
            ->assertHasErrors(['mountedActions.0.data.code']);

        livewire(ManageItems::class)->callTableAction('edit', $item, ['name' => 'Kertas A4'])->assertHasNoErrors();
        expect($item->refresh()->name)->toBe('Kertas A4');

        livewire(ManageTaxes::class)->callAction('create', [
            'code' => 'ppn', 'name' => 'PPN', 'kind' => 'addition', 'rate' => '12', 'base_numerator' => 11, 'base_denominator' => 12, 'valid_from' => '2026-01-01', 'is_active' => true,
        ])->assertHasNoErrors();
        livewire(ManageTaxes::class)->assertSee('12%')->assertSee('11/12')->filterTable('current', true)->assertCanSeeTableRecords(Tax::query()->get());
    });

    it('menampilkan penolakan aturan bisnis', function () {
        actingInAdmin(superAdmin());
        $item = item();
        livewire(ManageCategories::class)->callTableAction('edit', $item->category, ['is_active' => false])->assertNotified('Tidak dapat diproses');
        expect($item->category->refresh()->is_active)->toBeTrue();
    });

    it('menghapus hari libur', function () {
        actingInAdmin(superAdmin());
        $holiday = app(SaveHoliday::class)->execute(superAdmin(), ['date' => '2027-01-01', 'name' => 'Tahun baru']);
        livewire(ManageHolidays::class)->callTableAction('delete', $holiday);
        expect(Holiday::query()->count())->toBe(0);
    });

    it('mengarahkan tamu ke halaman masuk', fn () => $this->get(ItemResource::getUrl(panel: 'admin'))->assertRedirect('/admin/login'));
});
