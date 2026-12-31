<?php

namespace App\Domain\Installation\Profile;

use App\Domain\Administration\Actions\SaveDivision;
use App\Domain\Administration\Actions\SaveRole;
use App\Domain\Administration\Enums\Permission;
use App\Domain\Administration\Enums\RoleName;
use App\Domain\Administration\Models\Division;
use App\Domain\Administration\Models\Role;
use App\Domain\Administration\Models\User;
use App\Domain\Approval\Actions\ReplaceApprovalRules;
use App\Domain\Installation\Enums\ProfileSection;
use App\Domain\Master\Actions\SaveCategory;
use App\Domain\Master\Actions\SaveHoliday;
use App\Domain\Master\Actions\SavePaymentTerm;
use App\Domain\Master\Actions\SaveTax;
use App\Domain\Master\Actions\SaveUnit;
use App\Domain\Master\Models\Category;
use App\Domain\Master\Models\Holiday;
use App\Domain\Master\Models\PaymentTerm;
use App\Domain\Master\Models\Tax;
use App\Domain\Master\Models\Unit;
use App\Domain\Performance\Actions\SavePerformanceCriteria;
use App\Domain\Vendor\Actions\SaveVendorDocumentType;
use App\Domain\Vendor\Models\VendorDocumentType;
use App\Support\CustomFields\CustomFieldDefinition;
use App\Support\CustomFields\SaveCustomFieldDefinition;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Modules\Module;
use App\Support\Modules\Modules;
use App\Support\Modules\SetModuleState;
use App\Support\Numbering\DocumentNumberFormat;
use App\Support\Numbering\DocumentType;
use App\Support\Numbering\SaveNumberFormat;
use App\Support\Settings\Settings;
use App\Support\Settings\UpdateSettings;
use App\Support\Templates\SaveTemplate;
use App\Support\Templates\TemplateCode;
use Closure;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Menerapkan bagian profil lewat Action yang sama dengan layar, sehingga hak dan aturannya tetap berlaku.
 * Baris yang sudah ada diperbarui menurut kodenya. Yang tidak disebut dibiarkan, kecuali matriks persetujuan dan
 * kriteria kinerja yang selalu diganti seluruhnya.
 */
class ProfileWriter
{
    /** @var array<string, string> Nama peran di berkas dan nama peran di instalasi ini */
    private array $roles = [];

    public function __construct(private readonly ProfileReader $reader, private readonly Settings $settings, private readonly Modules $modules) {}

    /** @param array<mixed> $data */
    public function write(User $actor, ProfileSection $section, array $data, ProfileReport $report): void
    {
        match ($section) {
            ProfileSection::Roles => $this->each($section, $data, 'label', fn (array $row) => $this->role($actor, $row, $report)),
            ProfileSection::Divisions => $this->each($section, $data, 'code', function (array $row) use ($actor): void {
                $division = Division::query()->where('code', $this->code($row))->first();
                app(SaveDivision::class)->execute($actor, [...$this->only($row, ['code', 'name', 'is_active']), 'head_user_id' => $division?->head_user_id], $division);
            }),
            ProfileSection::Identity, ProfileSection::Settings, ProfileSection::Mail => $this->settings($actor, $section, $data, $report),
            ProfileSection::Modules => $this->modules($actor, $data, $report),
            ProfileSection::ApprovalRules => $this->approvalRules($actor, $data),
            ProfileSection::NumberFormats => $this->each($section, $data, 'document_type', function (array $row) use ($actor, $section, $report): void {
                $type = DocumentType::tryFrom($this->text($row, 'document_type'));
                $type === null
                    ? $report->note($section, __('":value" tidak dikenal dan dilewati.', ['value' => $this->text($row, 'document_type')]))
                    : app(SaveNumberFormat::class)->execute($actor, DocumentNumberFormat::query()->where('document_type', $type)->firstOrFail(), ['pattern' => $row['pattern'] ?? null, 'reset_period' => $row['reset_period'] ?? null, 'padding' => $row['padding'] ?? null]);
            }),
            ProfileSection::Templates => $this->templates($actor, $data, $report),
            ProfileSection::CustomFields => $this->each($section, $data, 'label', fn (array $row) => app(SaveCustomFieldDefinition::class)->execute(
                $actor, $this->only($row, ['entity', 'key', 'label', 'type', 'options', 'is_required', 'show_in_export', 'sort', 'is_active']),
                CustomFieldDefinition::query()->where(['entity' => $this->text($row, 'entity'), 'key' => $this->text($row, 'key')])->first(),
            )),
            ProfileSection::Categories => $this->categories($actor, $data),
            ProfileSection::Units => $this->each($section, $data, 'code', fn (array $row) => app(SaveUnit::class)->execute(
                $actor, $this->only($row, ['code', 'name', 'decimal_places', 'is_active']), Unit::query()->where('code', $this->code($row))->first(),
            )),
            ProfileSection::Taxes => $this->each($section, $data, 'code', fn (array $row) => app(SaveTax::class)->execute(
                $actor, $this->only($row, ['code', 'name', 'kind', 'rate', 'base_numerator', 'base_denominator', 'valid_from', 'valid_until', 'is_active']),
                Tax::query()->where(['code' => $this->code($row), 'valid_from' => $this->text($row, 'valid_from')])->first(),
            )),
            ProfileSection::PaymentTerms => $this->each($section, $data, 'code', fn (array $row) => app(SavePaymentTerm::class)->execute(
                $actor, $this->only($row, ['code', 'name', 'due_days', 'is_active']), PaymentTerm::query()->where('code', $this->code($row))->first(),
            )),
            ProfileSection::VendorDocumentTypes => $this->each($section, $data, 'code', fn (array $row) => app(SaveVendorDocumentType::class)->execute(
                $actor, $this->only($row, ['code', 'name', 'is_required', 'has_expiry', 'is_active']), VendorDocumentType::query()->where('code', $this->code($row))->first(),
            )),
            ProfileSection::PerformanceCriteria => $this->modules->isEnabled(Module::VendorPerformance)
                ? $this->guarded($section, null, fn () => app(SavePerformanceCriteria::class)->execute($actor, array_map(fn (array $row): array => $this->only($row, ['name', 'weight', 'source']), array_values($data))))
                : $report->note($section, __('dilewati karena modul Kinerja Vendor nonaktif.')),
            ProfileSection::Holidays => $this->each($section, $data, 'date', fn (array $row) => app(SaveHoliday::class)->execute(
                $actor, $this->only($row, ['date', 'name']), Holiday::query()->where('date', $this->text($row, 'date'))->first(),
            )),
        };
    }

    /** @param array<string, mixed> $row */
    private function role(User $actor, array $row, ProfileReport $report): void
    {
        $name = $this->text($row, 'name');

        if ($name === RoleName::SuperAdmin->value) {
            $report->note(ProfileSection::Roles, __('Super Administrator tidak dapat diubah dan dilewati.'));

            return;
        }

        // Nama peran buatan sendiri berbeda di setiap instalasi, jadi dicocokkan juga lewat labelnya.
        $role = Role::query()->where('name', $name)->first() ?? Role::query()->where('label', $this->text($row, 'label'))->where('is_system', false)->first();
        $permissions = array_values(array_filter((array) ($row['permissions'] ?? []), is_string(...)));
        $known = array_values(array_filter($permissions, fn (string $permission): bool => Permission::tryFrom($permission) !== null));

        foreach (array_diff($permissions, $known) as $unknown) {
            $report->note(ProfileSection::Roles, __('izin ":value" tidak dikenal dan dilewati.', ['value' => $unknown]));
        }

        $this->roles[$name] = app(SaveRole::class)->execute($actor, ['label' => $row['label'] ?? null, 'permissions' => $known], $role)->name;
    }

    /** @param array<mixed> $data */
    private function settings(User $actor, ProfileSection $section, array $data, ProfileReport $report): void
    {
        $values = array_intersect_key($data, $this->reader->definitions($section));

        foreach (array_keys(array_diff_key($data, $values)) as $unknown) {
            $report->note($section, __('":value" tidak dikenal atau tidak boleh diimpor, sehingga dilewati.', ['value' => $unknown]));
        }

        if (is_array($values['security.mfa_required_roles'] ?? null)) {
            $roles = array_map(fn (mixed $name): mixed => is_string($name) ? $this->roles[$name] ?? $name : $name, $values['security.mfa_required_roles']);
            $values['security.mfa_required_roles'] = array_values(array_intersect(array_filter($roles, is_string(...)), Role::query()->pluck('name')->all()));

            if (count($values['security.mfa_required_roles']) < count($roles)) {
                $report->note($section, __('kewajiban 2FA untuk peran yang tidak ada di instalasi ini dilewati.'));
            }
        }

        $this->guarded($section, null, fn () => app(UpdateSettings::class)->execute($actor, $values));
        $this->settings->reload();
    }

    /** @param array<mixed> $data */
    private function modules(User $actor, array $data, ProfileReport $report): void
    {
        foreach ($data as $code => $isEnabled) {
            $module = Module::tryFrom((string) $code);

            if ($module === null || ! is_bool($isEnabled)) {
                $report->note(ProfileSection::Modules, __('":value" tidak dikenal dan dilewati.', ['value' => $code]));
            } elseif ($this->modules->isEnabled($module) !== $isEnabled) {
                app(SetModuleState::class)->execute($actor, $module, $isEnabled);
            }
        }

        $this->modules->reload();
    }

    /** @param array<mixed> $data */
    private function approvalRules(User $actor, array $data): void
    {
        $rules = [];
        $this->each(ProfileSection::ApprovalRules, $data, 'name', function (array $row) use (&$rules): void {
            $division = $this->text($row, 'division');
            $rules[] = [
                ...$this->only($row, ['document_type', 'name', 'min_amount', 'max_amount']),
                'division_id' => $division === '' ? null : Division::query()->where('code', $division)->value('id') ?? throw new BusinessRuleException(__('Divisi :code tidak ada di instalasi ini.', ['code' => $division])),
                'steps' => array_map(fn (mixed $step): array => $this->step(is_array($step) ? $step : []), array_values((array) ($row['steps'] ?? []))),
            ];
        });
        $this->guarded(ProfileSection::ApprovalRules, null, fn () => app(ReplaceApprovalRules::class)->execute($actor, $rules));
    }

    /**
     * @param  array<mixed>  $step
     * @return array<string, mixed>
     */
    private function step(array $step): array
    {
        $role = $this->text($step, 'role');
        $label = $this->text($step, 'role_label');
        $email = $this->text($step, 'user');

        return [
            ...$this->only($step, ['approver_type', 'sla_days']),
            'role_id' => $role === '' ? null : Role::query()->where('name', $this->roles[$role] ?? $role)->value('id') ?? Role::query()->where('label', $label)->value('id')
                ?? throw new BusinessRuleException(__('Peran ":role" tidak ada di instalasi ini. Sertakan bagian Peran dan izin.', ['role' => $label === '' ? $role : $label])),
            'user_id' => $email === '' ? null : User::query()->where(['email' => Str::lower($email), 'is_active' => true])->value('id')
                ?? throw new BusinessRuleException(__('Pengguna :email tidak ada di instalasi ini. Buat akunnya dulu, atau jangan sertakan matriks persetujuan.', ['email' => $email])),
        ];
    }

    /** @param array<mixed> $data */
    private function templates(User $actor, array $data, ProfileReport $report): void
    {
        $current = $this->reader->rows(ProfileSection::Templates);
        $this->each(ProfileSection::Templates, $data, 'code', function (array $row) use ($actor, $current, $report): void {
            $code = TemplateCode::tryFrom($this->text($row, 'code'));
            $content = $this->only($row, ['subject', 'body']);

            if ($code === null) {
                $report->note(ProfileSection::Templates, __('":value" tidak dikenal dan dilewati.', ['value' => $this->text($row, 'code')]));
            } elseif (($current[$code->value]['data'] ?? null) !== ['code' => $code->value, ...$content]) {
                // Isi yang sama tidak perlu membuat versi baru.
                app(SaveTemplate::class)->execute($actor, $code, ['subject' => $content['subject'] ?? null, 'body' => $content['body'] ?? null]);
            }
        });
    }

    /**
     * Induk disimpan sebelum anaknya.
     *
     * @param  array<mixed>  $data
     */
    private function categories(User $actor, array $data): void
    {
        /** @var array<string, array<string, mixed>> $pending */
        $pending = [];
        $this->each(ProfileSection::Categories, $data, 'code', function (array $row) use (&$pending): void {
            $pending[$this->code($row)] = $row;
        });

        while ($pending !== []) {
            $ready = array_filter($pending, fn (array $row): bool => ! isset($pending[$this->text($row, 'parent')]));

            if ($ready === []) {
                $this->fail(ProfileSection::Categories, null, [__('Susunan induk kategori melingkar.')]);
            }

            $this->each(ProfileSection::Categories, $ready, 'code', function (array $row) use ($actor): void {
                $parent = $this->text($row, 'parent');
                app(SaveCategory::class)->execute($actor, [
                    ...$this->only($row, ['code', 'name', 'type', 'is_active']),
                    'parent_id' => $parent === '' ? null : Category::query()->where('code', $parent)->value('id') ?? throw new BusinessRuleException(__('Kategori induk :code tidak ada.', ['code' => $parent])),
                ], Category::query()->where('code', $this->code($row))->first());
            });
            $pending = array_diff_key($pending, $ready);
        }
    }

    /**
     * @param  array<mixed>  $data
     * @param  Closure(array<string, mixed>): mixed  $callback
     */
    private function each(ProfileSection $section, array $data, string $label, Closure $callback): void
    {
        foreach ($data as $row) {
            $row = is_array($row) ? $row : [];
            $this->guarded($section, $this->text($row, $label), fn () => $callback($row));
        }
    }

    /** Penolakan Action disertai bagian dan barisnya, karena berkas tidak memiliki formulir. */
    private function guarded(ProfileSection $section, ?string $row, Closure $callback): void
    {
        try {
            $callback();
        } catch (ValidationException $exception) {
            $this->fail($section, $row, array_values(array_unique(array_merge(...array_values($exception->errors())))));
        } catch (BusinessRuleException $exception) {
            $this->fail($section, $row, [$exception->getMessage()]);
        }
    }

    /** @param list<string> $messages */
    private function fail(ProfileSection $section, ?string $row, array $messages): never
    {
        throw ValidationException::withMessages(['file' => $section->label().($row === null || $row === '' ? '' : " \"{$row}\"").': '.implode(' ', $messages)]);
    }

    /** @param array<mixed> $row */
    private function code(array $row): string
    {
        return Str::upper(trim($this->text($row, 'code')));
    }

    /** @param array<mixed> $row */
    private function text(array $row, string $key): string
    {
        return is_string($row[$key] ?? null) ? $row[$key] : '';
    }

    /**
     * @param  array<mixed>  $row
     * @param  list<string>  $keys
     * @return array<string, mixed>
     */
    private function only(array $row, array $keys): array
    {
        return array_intersect_key($row, array_flip($keys));
    }
}
