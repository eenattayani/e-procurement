<?php

namespace App\Domain\Administration\Actions;

use App\Domain\Administration\Enums\Permission;
use App\Domain\Administration\Enums\RoleName;
use App\Domain\Administration\Models\Role;
use App\Domain\Approval\Enums\ApprovalDocumentType;
use App\Domain\Approval\Enums\ApproverType;
use App\Domain\Approval\Models\ApprovalRule;
use App\Domain\Performance\Enums\CriterionSource;
use App\Domain\Performance\Models\PerformanceCriterion;
use App\Domain\Vendor\Models\VendorDocumentType;
use App\Support\Actions\Action;
use App\Support\Numbering\DocumentNumberFormat;
use App\Support\Numbering\DocumentType;
use App\Support\Numbering\ResetPeriod;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\PermissionRegistrar;

/**
 * Data wajib aplikasi. Aman dijalankan ulang saat pembaruan: hanya menambah yang belum ada,
 * dan tidak menimpa izin atau format yang sudah diubah klien. Tidak pernah membuat akun.
 */
class SyncReferenceData extends Action
{
    public function execute(): void
    {
        $this->transact(null, function (): void {
            app(PermissionRegistrar::class)->forgetCachedPermissions();

            $roles = [];

            foreach (RoleName::cases() as $name) {
                $role = Role::query()->where(['name' => $name->value, 'guard_name' => 'web'])->first() ?? new Role(['name' => $name->value]);

                if (! $role->exists) {
                    $role->forceFill(['label' => $name->label(), 'is_system' => true])->save();
                }

                $roles[$name->value] = $role;
            }

            foreach (Permission::cases() as $permission) {
                $model = PermissionModel::query()->firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);

                // Izin baru diberikan ke peran bawaan sekali saja, sehingga pencabutan oleh klien tetap berlaku.
                if ($model->wasRecentlyCreated) {
                    $model->roles()->syncWithoutDetaching(array_map(fn (RoleName $name): int => $roles[$name->value]->id, $permission->defaultRoles()));
                }
            }

            app(PermissionRegistrar::class)->forgetCachedPermissions();

            foreach (DocumentType::cases() as $type) {
                DocumentNumberFormat::query()->firstOrCreate(['document_type' => $type], [
                    'pattern' => $type->defaultPattern(),
                    'reset_period' => ResetPeriod::Yearly,
                    'padding' => 4,
                ]);
            }

            $this->defaultApprovalRules($roles);

            // Contoh awal. Klien yang sudah mengatur jenisnya sendiri tidak ditimpa.
            if (VendorDocumentType::query()->doesntExist()) {
                foreach (['NPWP' => 'NPWP perusahaan', 'NIB' => 'Nomor Induk Berusaha (NIB)', 'AKTA' => 'Akta pendirian perusahaan'] as $code => $name) {
                    VendorDocumentType::query()->create(['code' => $code, 'name' => $name, 'is_required' => true]);
                }
            }

            // Bobot awal sesuai PRD M14.
            if (PerformanceCriterion::query()->doesntExist()) {
                foreach ([
                    ['Kualitas', '30', CriterionSource::Quality], ['Ketepatan waktu', '25', CriterionSource::Timeliness], ['Harga', '15', CriterionSource::Manual],
                    ['Kepatuhan', '15', CriterionSource::Manual], ['Pelayanan', '15', CriterionSource::Manual],
                ] as $index => [$name, $weight, $source]) {
                    PerformanceCriterion::query()->create(['name' => $name, 'weight' => $weight, 'source' => $source, 'sequence' => $index + 1]);
                }
            }
        });
    }

    /**
     * Matriks awal sesuai PRD 3. Jenis dokumen yang sudah memiliki aturan tidak disentuh.
     *
     * @param  array<string, Role>  $roles
     */
    private function defaultApprovalRules(array $roles): void
    {
        $head = ['approver_type' => ApproverType::DivisionHead];
        $role = fn (RoleName $name): array => ['approver_type' => ApproverType::Role, 'role_id' => $roles[$name->value]->id];
        $manager = $role(RoleName::ProcurementManager);

        $defaults = [
            [ApprovalDocumentType::PurchaseRequisition, 'PR sampai Rp10 juta', '0', '10000000', [$head]],
            [ApprovalDocumentType::PurchaseRequisition, 'PR di atas Rp10 juta sampai Rp200 juta', '10000000', '200000000', [$head, $manager]],
            [ApprovalDocumentType::PurchaseRequisition, 'PR di atas Rp200 juta', '200000000', null, [$head, $manager, $role(RoleName::Management)]],
            [ApprovalDocumentType::ProcurementPlan, 'Rencana pengadaan', '0', null, [$head]],
            [ApprovalDocumentType::MethodChange, 'Penggantian metode pengadaan', '0', null, [$manager]],
            [ApprovalDocumentType::VendorBlacklist, 'Blacklist vendor', '0', null, [$manager]],
            [ApprovalDocumentType::Award, 'Pemenang sampai Rp200 juta', '0', '200000000', [$manager]],
            [ApprovalDocumentType::Award, 'Pemenang di atas Rp200 juta', '200000000', null, [$manager, $role(RoleName::Management)]],
            [ApprovalDocumentType::PurchaseOrder, 'PO sampai Rp200 juta', '0', '200000000', [$manager]],
            [ApprovalDocumentType::PurchaseOrder, 'PO di atas Rp200 juta', '200000000', null, [$manager, $role(RoleName::Management)]],
            [ApprovalDocumentType::Contract, 'Kontrak', '0', null, [$role(RoleName::Legal), $role(RoleName::Management)]],
            [ApprovalDocumentType::ContractAmendment, 'Addendum kontrak', '0', null, [$role(RoleName::Legal), $role(RoleName::Management)]],
            [ApprovalDocumentType::Invoice, 'Invoice', '0', null, [$role(RoleName::Finance)]],
            [ApprovalDocumentType::VendorEvaluation, 'Penilaian kinerja vendor', '0', null, [$manager]],
        ];
        $configured = ApprovalRule::query()->distinct()->pluck('document_type')->all();

        foreach ($defaults as [$type, $name, $min, $max, $steps]) {
            if (in_array($type, $configured, true)) {
                continue;
            }

            $rule = ApprovalRule::query()->create(['document_type' => $type, 'name' => $name, 'min_amount' => $min, 'max_amount' => $max]);

            foreach ($steps as $index => $step) {
                $rule->steps()->create([...$step, 'sequence' => $index + 1]);
            }
        }
    }
}
