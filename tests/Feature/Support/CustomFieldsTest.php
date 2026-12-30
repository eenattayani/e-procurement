<?php

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Vendor\Enums\VendorUserRole;
use App\Domain\Vendor\Models\Vendor;
use App\Domain\Vendor\Models\VendorUser;
use App\Filament\Admin\Resources\CustomFields\Pages\CreateCustomField;
use App\Support\Audit\AuditEntry;
use App\Support\CustomFields\CustomFieldDefinition;
use App\Support\CustomFields\CustomFieldEntity;
use App\Support\CustomFields\CustomFieldForm;
use App\Support\CustomFields\SaveCustomFieldDefinition;
use App\Support\CustomFields\SaveCustomFieldValues;
use App\Support\Exceptions\BusinessRuleException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

use function Pest\Livewire\livewire;

function defineField(string $key, string $type, bool $required = false, ?array $options = null): CustomFieldDefinition
{
    return app(SaveCustomFieldDefinition::class)->execute(superAdmin(), [
        'entity' => 'vendor', 'key' => $key, 'label' => ucfirst($key), 'type' => $type, 'is_required' => $required, 'options' => $options,
    ]);
}

it('menyimpan semua jenis nilai sesuai tipenya', function () {
    defineField('catatan', 'text');
    defineField('luas', 'number');
    defineField('berdiri', 'date');
    defineField('kelas', 'select', options: ['A', 'B']);
    defineField('lokal', 'checkbox');
    $vendor = Vendor::factory()->create();
    $input = ['catatan' => 'Baik', 'luas' => '12.5', 'berdiri' => '2020-01-31', 'kelas' => 'B', 'lokal' => true];

    app(SaveCustomFieldValues::class)->execute(internalUser(RoleName::ProcurementOfficer), $vendor, $input);

    expect($vendor->customFields())->toBe([...$input, 'luas' => '12.5000'])
        ->and(AuditEntry::query()->where('event', 'custom_fields.updated')->count())->toBe(1)
        ->and(CustomFieldForm::components(CustomFieldEntity::Vendor))->toHaveCount(5);
});

it('menolak nilai yang salah atau field wajib yang kosong', function (array $input) {
    defineField('kelas', 'select', true, ['A', 'B']);
    defineField('luas', 'number');
    app(SaveCustomFieldValues::class)->execute(internalUser(RoleName::ProcurementOfficer), Vendor::factory()->create(), $input);
})->with(['kosong' => [[]], 'pilihan asing' => [['kelas' => 'Z']], 'bukan angka' => [['kelas' => 'A', 'luas' => 'luas sekali']]])->throws(ValidationException::class);

it('mengabaikan field nonaktif tetapi mempertahankan datanya', function () {
    $field = defineField('catatan', 'text', true);
    $vendor = Vendor::factory()->create();
    $officer = internalUser(RoleName::ProcurementOfficer);
    app(SaveCustomFieldValues::class)->execute($officer, $vendor, ['catatan' => 'Tetap']);

    app(SaveCustomFieldDefinition::class)->execute(superAdmin(), ['is_active' => false], $field);
    app(SaveCustomFieldValues::class)->execute($officer, $vendor, []);
    expect($vendor->customFields())->toBe(['catatan' => 'Tetap']);
});

it('mengunci jenis field yang sudah berisi data', function () {
    $field = defineField('catatan', 'text');
    app(SaveCustomFieldValues::class)->execute(internalUser(RoleName::ProcurementOfficer), Vendor::factory()->create(), ['catatan' => 'x']);

    app(SaveCustomFieldDefinition::class)->execute(superAdmin(), ['type' => 'number'], $field);
})->throws(BusinessRuleException::class);

it('mewajibkan pilihan untuk jenis pilihan dan kode unik per dokumen', function () {
    defineField('kelas', 'text');
    expect(fn () => defineField('lain', 'select'))->toThrow(ValidationException::class)
        ->and(fn () => defineField('kelas', 'text'))->toThrow(ValidationException::class);
});

it('mengikuti hak ubah dokumen pemilik', function () {
    defineField('catatan', 'text');
    $vendor = Vendor::factory()->create();
    $save = fn ($actor) => fn () => app(SaveCustomFieldValues::class)->execute($actor, $vendor, ['catatan' => 'x']);

    expect($save(internalUser(RoleName::Finance)))->toThrow(AuthorizationException::class)
        ->and($save(VendorUser::factory()->create()))->toThrow(AuthorizationException::class)
        ->and($save(VendorUser::factory()->create(['vendor_id' => $vendor->id, 'role' => VendorUserRole::Staff])))->toThrow(AuthorizationException::class);

    $save(VendorUser::factory()->create(['vendor_id' => $vendor->id]))();
    expect($vendor->customFields())->toBe(['catatan' => 'x']);
});

it('didefinisikan lewat layar', function () {
    actingInAdmin(superAdmin());
    livewire(CreateCustomField::class)
        ->fillForm(['entity' => 'purchase_order', 'type' => 'select', 'label' => 'Prioritas', 'key' => 'prioritas'])
        ->fillForm(['options' => ['Tinggi', 'Rendah']])
        ->call('create')->assertHasNoFormErrors();
    expect(CustomFieldDefinition::query()->sole()->options)->toBe(['Tinggi', 'Rendah']);
});
