<?php

namespace Tests;

use App\Domain\Administration\Actions\SaveDivision;
use App\Domain\Administration\Actions\SaveRole;
use App\Domain\Administration\Enums\Permission;
use App\Domain\Administration\Models\Division;
use App\Domain\Administration\Models\User;
use App\Domain\Approval\Actions\SaveApprovalRule;
use App\Domain\Master\Actions\SaveCategory;
use App\Domain\Master\Actions\SaveHoliday;
use App\Domain\Master\Actions\SavePaymentTerm;
use App\Domain\Master\Actions\SaveTax;
use App\Domain\Master\Actions\SaveUnit;
use App\Domain\Performance\Actions\SavePerformanceCriteria;
use App\Support\CustomFields\SaveCustomFieldDefinition;
use App\Support\Modules\Module;
use App\Support\Modules\SetModuleState;
use App\Support\Numbering\DocumentNumberFormat;
use App\Support\Numbering\DocumentType;
use App\Support\Numbering\SaveNumberFormat;
use App\Support\Settings\UpdateSettings;
use App\Support\Templates\SaveTemplate;
use App\Support\Templates\TemplateCode;

/** Konfigurasi klien yang berbeda dari bawaan di setiap bagian profil, dibuat lewat Action yang sama dengan layar. */
final class ClientSetup
{
    public static function apply(User $admin): void
    {
        app(UpdateSettings::class)->execute($admin, [
            'identity.company_name' => 'PT Sumber', 'mail.host' => 'smtp.sumber.test', 'mail.password' => 'RahasiaSmtp99', 'procurement.direct_max' => '25000000', 'approval.sla_days' => 5,
        ]);
        $role = app(SaveRole::class)->execute($admin, ['label' => 'Manajer Cabang', 'permissions' => [Permission::RequisitionsView->value]]);
        app(UpdateSettings::class)->execute($admin, ['security.mfa_required_roles' => ['super_admin', $role->name]]);
        app(SaveDivision::class)->execute($admin, ['code' => 'CAB', 'name' => 'Cabang', 'is_active' => true]);
        app(SaveApprovalRule::class)->execute($admin, [
            'document_type' => 'purchase_requisition', 'name' => 'PR cabang', 'division_id' => Division::query()->where('code', 'CAB')->value('id'), 'min_amount' => '0', 'max_amount' => null, 'is_active' => true,
            'steps' => [['approver_type' => 'division_head'], ['approver_type' => 'role', 'role_id' => $role->id, 'sla_days' => 3]],
        ]);
        app(SaveNumberFormat::class)->execute($admin, DocumentNumberFormat::query()->where('document_type', DocumentType::PurchaseOrder)->sole(), ['pattern' => 'SPK/{YYYY}/{MM}/{SEQ}', 'reset_period' => 'monthly', 'padding' => 5]);
        app(SaveTemplate::class)->execute($admin, TemplateCode::AccountCreated, ['subject' => 'Akun {{ nama_perusahaan }}', 'body' => 'Halo {{ nama }}']);
        app(SaveCustomFieldDefinition::class)->execute($admin, ['entity' => 'purchase_requisition', 'key' => 'proyek', 'label' => 'Proyek', 'type' => 'select', 'options' => ['A', 'B']]);
        $parent = app(SaveCategory::class)->execute($admin, ['code' => 'ZZ-INDUK', 'name' => 'Induk', 'type' => 'goods', 'is_active' => true]);
        app(SaveCategory::class)->execute($admin, ['code' => 'AA-ANAK', 'name' => 'Anak', 'type' => 'goods', 'parent_id' => $parent->id, 'is_active' => true]);
        app(SaveUnit::class)->execute($admin, ['code' => 'KG', 'name' => 'Kilogram', 'decimal_places' => 2, 'is_active' => true]);
        app(SaveTax::class)->execute($admin, ['code' => 'PPN', 'name' => 'PPN', 'kind' => 'addition', 'rate' => '12', 'base_numerator' => 11, 'base_denominator' => 12, 'valid_from' => '2025-01-01', 'valid_until' => null, 'is_active' => true]);
        app(SavePaymentTerm::class)->execute($admin, ['code' => 'NET30', 'name' => '30 hari', 'due_days' => 30, 'is_active' => true]);
        app(SaveHoliday::class)->execute($admin, ['date' => '2027-08-17', 'name' => 'Hari Kemerdekaan']);
        app(SavePerformanceCriteria::class)->execute($admin, [['name' => 'Kualitas', 'weight' => '60', 'source' => 'quality'], ['name' => 'Kesigapan', 'weight' => '40', 'source' => 'manual']]);
        app(SetModuleState::class)->execute($admin, Module::VendorPerformance, false);
    }
}
