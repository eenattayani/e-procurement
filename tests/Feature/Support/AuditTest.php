<?php

use App\Domain\Administration\Actions\SaveDivision;
use App\Domain\Administration\Enums\RoleName;
use App\Domain\Administration\Models\Division;
use App\Filament\Admin\Resources\AuditEntries\Pages\ListAuditEntries;
use App\Support\Audit\Audit;
use App\Support\Audit\AuditEntry;
use App\Support\Audit\RecordActivity;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

use function Pest\Livewire\livewire;

it('mencatat pelaku serta nilai sebelum dan sesudah', function () {
    $admin = superAdmin();
    $division = Division::factory()->create(['name' => 'Lama', 'code' => 'IT']);

    app(SaveDivision::class)->execute($admin, ['code' => 'IT', 'name' => 'Baru', 'is_active' => true], $division);

    $entry = AuditEntry::query()->where(['subject_type' => 'division', 'event' => 'updated'])->sole();
    expect($entry->causer->is($admin))->toBeTrue()
        ->and($entry->attribute_changes->toArray())->toEqual(['old' => ['name' => 'Lama'], 'attributes' => ['name' => 'Baru']]);
});

it('tidak dapat diubah atau dihapus lewat model maupun query langsung', function () {
    Audit::record('uji');
    $entry = AuditEntry::query()->where('event', 'uji')->sole();

    expect(fn () => $entry->update(['event' => 'palsu']))->toThrow(LogicException::class)
        ->and(fn () => $entry->delete())->toThrow(LogicException::class)
        ->and(fn () => DB::table('activity_log')->where('id', $entry->id)->update(['event' => 'palsu']))->toThrow(QueryException::class)
        ->and(fn () => DB::table('activity_log')->delete())->toThrow(QueryException::class);
});

it('menyensor data rahasia di semua tingkat', function () {
    Audit::record('uji', new: ['password' => 'rahasia1', 'api_token' => 'rahasia2', 'nama' => 'aman', 'dalam' => ['ciphertext' => 'rahasia3']]);

    $changes = AuditEntry::query()->where('event', 'uji')->sole()->attribute_changes['attributes'];
    expect($changes)->toEqual(['password' => RecordActivity::MASK, 'api_token' => RecordActivity::MASK, 'nama' => 'aman', 'dalam' => ['ciphertext' => RecordActivity::MASK]]);
});

it('ikut dibatalkan bila transaksi gagal', function () {
    try {
        DB::transaction(function () {
            Audit::record('uji');
            throw new RuntimeException;
        });
    } catch (RuntimeException) {
    }

    expect(AuditEntry::query()->where('event', 'uji')->exists())->toBeFalse();
});

it('tampil di layar beserta detailnya', function () {
    actingInAdmin(internalUser(RoleName::Auditor));
    Division::factory()->create();
    $entry = AuditEntry::query()->where('subject_type', 'division')->sole();

    livewire(ListAuditEntries::class)->assertCanSeeTableRecords([$entry])->assertSee('Dibuat')->assertSee("Divisi #{$entry->subject_id}")->callTableAction('view', $entry)->assertSuccessful();
});
