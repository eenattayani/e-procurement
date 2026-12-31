<?php

namespace App\Domain\Installation\Profile;

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Administration\Models\Division;
use App\Domain\Administration\Models\Role;
use App\Domain\Approval\Models\ApprovalRule;
use App\Domain\Approval\Models\ApprovalRuleStep;
use App\Domain\Installation\Enums\ProfileSection;
use App\Domain\Master\Models\Category;
use App\Domain\Master\Models\Holiday;
use App\Domain\Master\Models\PaymentTerm;
use App\Domain\Master\Models\Tax;
use App\Domain\Master\Models\Unit;
use App\Domain\Performance\Models\PerformanceCriterion;
use App\Domain\Vendor\Models\VendorDocumentType;
use App\Support\CustomFields\CustomFieldDefinition;
use App\Support\Modules\Module;
use App\Support\Modules\Modules;
use App\Support\Numbering\DocumentNumberFormat;
use App\Support\Settings\SettingDefinition;
use App\Support\Settings\SettingGroup;
use App\Support\Settings\Settings;
use App\Support\Settings\SettingsRegistry;
use App\Support\Settings\SettingType;
use App\Support\Templates\DocumentTemplate;
use Illuminate\Support\Collection;

/**
 * Isi konfigurasi yang sedang berlaku. Setiap baris memakai kode, nama, atau email sebagai rujukan, bukan ID,
 * karena ID berbeda di setiap instalasi.
 */
class ProfileReader
{
    public function __construct(private readonly SettingsRegistry $registry, private readonly Settings $settings, private readonly Modules $modules) {}

    /** @return array<string, array{label: string, data: mixed}> Berindeks kunci alami yang sama di semua instalasi */
    public function rows(ProfileSection $section): array
    {
        return match ($section) {
            ProfileSection::Roles => $this->index(Role::query()->with('permissions')->where('name', '!=', RoleName::SuperAdmin->value)->orderBy('id')->get(), fn (Role $role): array => [
                $role->name, $role->label, ['name' => $role->name, 'label' => $role->label, 'permissions' => $role->permissions->pluck('name')->sort()->values()->all()],
            ]),
            ProfileSection::Divisions => $this->index(Division::query()->orderBy('code')->get(), fn (Division $division): array => [$division->code, $division->name, $division->only(['code', 'name', 'is_active'])]),
            ProfileSection::Identity, ProfileSection::Settings, ProfileSection::Mail => $this->settingRows($section),
            ProfileSection::Modules => $this->index(collect(Module::cases()), fn (Module $module): array => [$module->value, $module->label(), $this->modules->isEnabled($module)]),
            ProfileSection::ApprovalRules => $this->index(ApprovalRule::query()->with(['division', 'steps'])->where('is_active', true)->orderBy('document_type')->orderBy('division_id')->orderBy('min_amount')->get(), $this->approvalRule(...)),
            ProfileSection::NumberFormats => $this->index(DocumentNumberFormat::query()->orderBy('id')->get(), fn (DocumentNumberFormat $format): array => [
                $format->document_type->value, $format->document_type->label(), ['document_type' => $format->document_type->value, 'pattern' => $format->pattern, 'reset_period' => $format->reset_period->value, 'padding' => $format->padding],
            ]),
            ProfileSection::Templates => $this->index(DocumentTemplate::query()->where('is_active', true)->orderBy('code')->get(), fn (DocumentTemplate $template): array => [
                $template->code->value, $template->code->label(), ['code' => $template->code->value, 'subject' => $template->subject, 'body' => $template->body],
            ]),
            ProfileSection::CustomFields => $this->index(CustomFieldDefinition::query()->orderBy('entity')->orderBy('sort')->orderBy('id')->get(), fn (CustomFieldDefinition $field): array => [
                "{$field->entity->value}.{$field->key}", $field->label, [...$field->only(['key', 'label', 'options', 'is_required', 'show_in_export', 'sort', 'is_active']), 'entity' => $field->entity->value, 'type' => $field->type->value],
            ]),
            ProfileSection::Categories => $this->index(Category::query()->with('parent')->orderBy('code')->get(), fn (Category $category): array => [
                $category->code, $category->name, [...$category->only(['code', 'name', 'is_active']), 'type' => $category->type->value, 'parent' => $category->parent?->code],
            ]),
            ProfileSection::Units => $this->index(Unit::query()->orderBy('code')->get(), fn (Unit $unit): array => [$unit->code, $unit->name, $unit->only(['code', 'name', 'decimal_places', 'is_active'])]),
            ProfileSection::Taxes => $this->index(Tax::query()->orderBy('code')->orderBy('valid_from')->get(), fn (Tax $tax): array => [
                "{$tax->code}|{$tax->valid_from->toDateString()}", $tax->name, [
                    ...$tax->only(['code', 'name', 'rate', 'base_numerator', 'base_denominator', 'is_active']), 'kind' => $tax->kind->value,
                    'valid_from' => $tax->valid_from->toDateString(), 'valid_until' => $tax->valid_until?->toDateString(),
                ],
            ]),
            ProfileSection::PaymentTerms => $this->index(PaymentTerm::query()->orderBy('code')->get(), fn (PaymentTerm $term): array => [$term->code, $term->name, $term->only(['code', 'name', 'due_days', 'is_active'])]),
            ProfileSection::VendorDocumentTypes => $this->index(VendorDocumentType::query()->orderBy('code')->get(), fn (VendorDocumentType $type): array => [$type->code, $type->name, $type->only(['code', 'name', 'is_required', 'has_expiry', 'is_active'])]),
            ProfileSection::PerformanceCriteria => $this->index(PerformanceCriterion::query()->active()->get(), fn (PerformanceCriterion $criterion): array => [
                mb_strtolower($criterion->name), $criterion->name, ['name' => $criterion->name, 'weight' => bcadd($criterion->weight, '0', 2), 'source' => $criterion->source->value],
            ]),
            ProfileSection::Holidays => $this->index(Holiday::query()->orderBy('date')->get(), fn (Holiday $holiday): array => [
                $holiday->date->toDateString(), $holiday->name, ['date' => $holiday->date->toDateString(), 'name' => $holiday->name],
            ]),
        };
    }

    /** @return array<mixed> Bentuk yang ditulis ke berkas */
    public function data(ProfileSection $section): array
    {
        $rows = array_map(fn (array $row): mixed => $row['data'], $this->rows($section));

        return $section->isMap() ? $rows : array_values($rows);
    }

    /**
     * Rahasia dan gambar tidak pernah ikut, termasuk bila berkas profil memuatnya.
     *
     * @return array<string, SettingDefinition>
     */
    public function definitions(ProfileSection $section): array
    {
        return array_filter($this->registry->all(), fn (SettingDefinition $definition): bool => ! in_array($definition->type, [SettingType::Secret, SettingType::Image], true)
            && $section === match ($definition->group) {
                SettingGroup::Identity => ProfileSection::Identity,
                SettingGroup::Mail => ProfileSection::Mail,
                default => ProfileSection::Settings,
            });
    }

    /** @return array<string, array{label: string, data: mixed}> */
    private function settingRows(ProfileSection $section): array
    {
        return array_map(fn (SettingDefinition $definition): array => ['label' => $definition->label, 'data' => $this->settings->get($definition->key)], $this->definitions($section));
    }

    /** @return array{string, string, array<string, mixed>} */
    private function approvalRule(ApprovalRule $rule): array
    {
        $division = $rule->division?->code;

        return [implode('|', [$rule->document_type->value, $division, $rule->min_amount, $rule->max_amount]), $rule->name, [
            'document_type' => $rule->document_type->value, 'name' => $rule->name, 'division' => $division, 'min_amount' => $rule->min_amount, 'max_amount' => $rule->max_amount,
            'steps' => $rule->steps->map(fn (ApprovalRuleStep $step): array => [
                'approver_type' => $step->approver_type->value, 'role' => $step->role?->name, 'role_label' => $step->role?->label, 'user' => $step->user?->email, 'sla_days' => $step->sla_days,
            ])->values()->all(),
        ]];
    }

    /**
     * @template T
     *
     * @param  Collection<array-key, T>  $records
     * @param  callable(T): array{string, string, mixed}  $describe
     * @return array<string, array{label: string, data: mixed}>
     */
    private function index(Collection $records, callable $describe): array
    {
        $rows = [];

        foreach ($records as $record) {
            [$key, $label, $data] = $describe($record);
            $rows[$key] = ['label' => $label, 'data' => $data];
        }

        return $rows;
    }
}
