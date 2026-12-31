<?php

use App\Domain\Administration\Actions\SaveRole;
use App\Domain\Administration\Enums\Permission;
use App\Domain\Administration\Models\Role;
use App\Domain\Approval\Actions\ReplaceApprovalRules;
use App\Domain\Installation\Enums\ProfileSection;
use App\Domain\Installation\Models\Installation;
use App\Domain\Installation\Profile\ProfileReader;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Support\Audit\AuditEntry;
use App\Support\Version;
use Tests\ClientSetup;

function installedVersion(string $version): Installation
{
    $installation = (new Installation)->forceFill(['version' => $version, 'completed_at' => now()]);
    $installation->save();

    return $installation;
}

it('mempertahankan data dan pengaturan klien saat versi diperbarui', function () {
    $installation = installedVersion('0.6.0');
    ClientSetup::apply($admin = superAdmin());
    $office = new Workplace;
    $requisition = $office->submitted($office->budget());
    // Pencabutan izin dan matriks milik klien tidak boleh dikembalikan ke bawaan.
    app(SaveRole::class)->execute($admin, ['label' => 'Pemohon', 'permissions' => [Permission::RequisitionsView->value]], Role::query()->where('name', 'requester')->sole());
    app(ReplaceApprovalRules::class)->execute($admin, [['document_type' => 'invoice', 'name' => 'Invoice klien', 'steps' => [['approver_type' => 'user', 'user_id' => $office->finance->id]]]]);
    $configuration = fn (): array => array_map(fn (ProfileSection $section): array => app(ProfileReader::class)->rows($section), array_filter(ProfileSection::cases(), fn (ProfileSection $section): bool => $section !== ProfileSection::ApprovalRules));
    $before = $configuration();
    $rows = PurchaseRequisition::query()->get()->toArray();

    $this->artisan('app:update')->expectsOutputToContain('Diperbarui dari versi 0.6.0 ke '.Version::CURRENT)->assertSuccessful();

    expect($configuration())->toBe($before)->and(PurchaseRequisition::query()->get()->toArray())->toBe($rows)
        ->and(array_column(app(ProfileReader::class)->rows(ProfileSection::ApprovalRules), 'label'))->toContain('Invoice klien')->not->toContain('Invoice')
        ->and($requisition->refresh()->approvalRequests()->count())->toBe(1)
        ->and($installation->refresh()->version)->toBe(Version::CURRENT)
        ->and(AuditEntry::query()->where('event', 'installation.updated')->count())->toBe(1);
});

it('aman dijalankan ulang', function () {
    installedVersion(Version::CURRENT);
    $this->artisan('app:update')->expectsOutputToContain('sudah terpasang')->assertSuccessful();
    expect(AuditEntry::query()->where('event', 'installation.updated')->exists())->toBeFalse();
});

it('menolak kode yang lebih lama daripada databasenya', function () {
    $installation = installedVersion('99.0.0');
    $this->artisan('app:update')->expectsOutputToContain('lebih baru')->assertFailed();
    expect($installation->refresh()->version)->toBe('99.0.0');
});

it('tidak menganggap database kosong sebagai terpasang', function () {
    $this->artisan('app:update')->expectsOutputToContain('/install')->assertSuccessful();
    expect(Installation::query()->exists())->toBeFalse();
});
