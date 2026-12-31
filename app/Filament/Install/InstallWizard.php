<?php

namespace App\Filament\Install;

use App\Domain\Approval\Enums\ApprovalDocumentType;
use App\Domain\Approval\Models\ApprovalRule;
use App\Domain\Approval\Models\ApprovalRuleStep;
use App\Domain\Installation\Actions\CompleteInstallation;
use App\Domain\Installation\InstallationState;
use App\Filament\Admin\Resources\ApprovalRules\ApprovalStepsField;
use App\Filament\Concerns\RunsActions;
use App\Filament\Shared\Fields\MoneyInput;
use App\Filament\Shared\Fields\SettingField;
use App\Support\Modules\Module;
use App\Support\Settings\SettingDefinition;
use App\Support\Settings\SettingGroup;
use App\Support\Settings\Settings;
use App\Support\Settings\SettingsRegistry;
use App\Support\Settings\SettingType;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\SimplePage;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Wizard;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Wizard instalasi sekali pakai (PRD 9.2). Halaman ini terbuka tanpa login, sehingga dijaga kode instalasi
 * dari server dan hilang untuk selamanya setelah selesai.
 *
 * @property-read Schema $form
 */
class InstallWizard extends SimplePage
{
    use RunsActions;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /** Diperiksa di setiap permintaan, bukan hanya saat halaman dibuka. */
    public function boot(InstallationState $state): void
    {
        abort_if($state->isInstalled(), 404);
        abort_unless($state->hasReferenceData(), 503, __('Data referensi belum ada. Jalankan "php artisan migrate --seed" di server, lalu muat ulang halaman ini.'));
    }

    public function mount(): void
    {
        $settings = app(Settings::class);

        $this->form->fill([
            'settings' => collect($this->definitions())
                ->reject(fn (SettingDefinition $definition): bool => in_array($definition->type, [SettingType::Secret, SettingType::Image], true))
                ->mapWithKeys(fn (SettingDefinition $definition): array => [$definition->field() => $settings->get($definition->key)])->all(),
            'divisions' => [['code' => null, 'name' => null]],
            'modules' => array_fill_keys(array_column(Module::cases(), 'value'), true),
            'rules' => $this->defaultRules(),
        ]);
    }

    public function getTitle(): string|Htmlable
    {
        return __('Instalasi aplikasi');
    }

    public function getSubheading(): string|Htmlable|null
    {
        return __('Halaman ini hanya dapat dipakai sekali. Semua isian selain kode instalasi dan admin dapat diubah lagi dari panel.');
    }

    public function getMaxWidth(): Width
    {
        return Width::SixExtraLarge;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Wizard::make([
                $this->identityStep(), $this->adminStep(), $this->divisionStep(), $this->moduleStep(), $this->ruleStep(), $this->mailStep(),
            ])->submitAction(Action::make('install')->label(__('Selesaikan instalasi'))->submit('install')->toHtmlString()),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([Form::make([EmbeddedSchema::make('form')])->livewireSubmitHandler('install')]);
    }

    public function install(): void
    {
        $state = $this->form->getState();
        $settings = [];

        foreach ($this->definitions() as $definition) {
            $value = $state['settings'][$definition->field()] ?? null;

            if ($definition->type !== SettingType::Image || $value !== null) {
                $settings[$definition->key] = $value;
            }
        }

        try {
            self::runAction(fn () => app(CompleteInstallation::class)->execute([
                'settings' => $settings, 'admin' => $state['admin'], 'divisions' => array_values($state['divisions']),
                'modules' => $state['modules'], 'rules' => array_values($state['rules']),
            ], $state['code'], request()->ip()));
        } catch (ValidationException $exception) {
            // Isian yang salah dapat berada di langkah lain, sehingga alasannya juga ditampilkan di sini.
            Notification::make()->danger()->title(__('Periksa kembali isian'))->body(e(implode(' ', array_unique($exception->validator->errors()->all()))))->persistent()->send();

            throw $exception;
        }

        // Hanya rahasia yang dibuang. Mengosongkan semua isian membuat kolom gambar meminta data lagi ke halaman yang sudah terkunci.
        $this->data = [...$this->data ?? [], 'code' => null, 'admin' => [], 'settings' => [...$this->data['settings'] ?? [], 'mail__password' => null]];
        Notification::make()->success()->title(__('Instalasi selesai'))
            ->body(__('Masuk dengan akun admin. Setelah itu impor pengguna, lalu tetapkan kepala setiap divisi agar PR dapat diajukan.'))->persistent()->send();
        $this->redirect((string) Filament::getPanel('admin')->getLoginUrl());
    }

    private function identityStep(): Step
    {
        return Step::make(__('Identitas'))->columns(2)->schema([
            TextInput::make('code')->label(__('Kode instalasi'))->password()->revealable()->required()->autocomplete('off')->columnSpanFull()
                ->helperText(app(InstallationState::class)->hasCode()
                    ? __('Nilai INSTALL_TOKEN di berkas .env server.')
                    : __('INSTALL_TOKEN di berkas .env server masih kosong atau kurang dari :min karakter. Isi lebih dulu, lalu muat ulang halaman ini.', ['min' => InstallationState::MIN_CODE_LENGTH])),
            ...$this->fields(SettingGroup::Identity),
        ])->afterValidation(function (Get $get): void {
            self::runAction(fn () => app(InstallationState::class)->verifyCode($get('code'), request()->ip()));
        });
    }

    private function adminStep(): Step
    {
        return Step::make(__('Admin'))->statePath('admin')->columns(2)->schema([
            TextInput::make('name')->label(__('Nama'))->required()->maxLength(150),
            TextInput::make('email')->label(__('Email'))->email()->required()->maxLength(255),
            TextInput::make('password')->label(__('Kata sandi'))->password()->revealable()->required()->rule(Password::defaults())->autocomplete('new-password')
                ->helperText(__('Minimal 12 karakter dengan huruf besar, huruf kecil, dan angka.')),
            TextInput::make('password_confirmation')->label(__('Ulangi kata sandi'))->password()->revealable()->required()->same('password')->dehydrated(false)->autocomplete('new-password'),
            Text::make(__('Akun ini menjadi Super Administrator dan diminta mengaktifkan 2FA saat pertama masuk.'))->columnSpanFull(),
        ]);
    }

    private function divisionStep(): Step
    {
        return Step::make(__('Divisi'))->schema([
            Repeater::make('divisions')->label(__('Divisi'))->hiddenLabel()->minItems(1)->required()->columns(2)->reorderable(false)->addActionLabel(__('Tambah divisi'))
                ->helperText(__('Divisi dapat ditambah lagi atau diimpor dari Excel setelah instalasi. Kepala divisi ditetapkan setelah akunnya dibuat.'))
                ->schema([
                    TextInput::make('code')->label(__('Kode'))->required()->maxLength(20)->regex('/^[A-Za-z0-9\-]+$/')->distinct()->placeholder(__('Contoh: OPS')),
                    TextInput::make('name')->label(__('Nama'))->required()->maxLength(150),
                ]),
        ]);
    }

    private function moduleStep(): Step
    {
        return Step::make(__('Modul'))->statePath('modules')->schema(array_map(
            fn (Module $module): Toggle => Toggle::make($module->value)->label($module->label())->helperText(__('Bila dimatikan:').' '.$module->whenDisabled()),
            Module::cases(),
        ));
    }

    private function ruleStep(): Step
    {
        $type = fn (Get $get): ?ApprovalDocumentType => ApprovalStepsField::type($get('document_type'));

        return Step::make(__('Persetujuan'))->schema([
            Repeater::make('rules')->label(__('Matriks persetujuan'))->hiddenLabel()->minItems(1)->required()->collapsed()->reorderable(false)->columns(2)
                ->addActionLabel(__('Tambah aturan'))
                ->helperText(__('Nilai awal mengikuti praktik umum. Buka aturan untuk mengubahnya. Jenis dokumen tanpa aturan tidak dapat diajukan.'))
                ->itemLabel(fn (array $state): string => trim((ApprovalStepsField::type($state['document_type'] ?? null)?->label() ?? '').': '.($state['name'] ?? ''), ': '))
                ->schema([
                    Select::make('document_type')->label(__('Jenis dokumen'))->options(ApprovalDocumentType::options())->required()->live(),
                    TextInput::make('name')->label(__('Nama aturan'))->required()->maxLength(150),
                    MoneyInput::make('min_amount')->label(__('Di atas nominal'))->visible(fn (Get $get): bool => $type($get)?->hasAmount() ?? true)->helperText(__('Nominal ini sendiri tidak termasuk.')),
                    MoneyInput::make('max_amount')->label(__('Sampai nominal'))->placeholder(__('Tanpa batas'))->visible(fn (Get $get): bool => $type($get)?->hasAmount() ?? true)->helperText(__('Nominal ini termasuk. Kosongkan bila tanpa batas.')),
                    ApprovalStepsField::make(allowsUsers: false)->columnSpanFull(),
                ]),
        ]);
    }

    private function mailStep(): Step
    {
        return Step::make(__('Email'))->columns(2)->schema([
            Text::make(__('Undangan akun, pengingat, dan pemberitahuan vendor dikirim lewat server ini.'))->columnSpanFull(),
            ...$this->fields(SettingGroup::Mail),
        ]);
    }

    /** @return list<Field> */
    private function fields(SettingGroup $group): array
    {
        return array_values(array_map(
            fn (SettingDefinition $definition) => SettingField::make($definition)->statePath('settings.'.$definition->field()),
            app(SettingsRegistry::class)->inGroup($group),
        ));
    }

    /** @return list<SettingDefinition> */
    private function definitions(): array
    {
        $registry = app(SettingsRegistry::class);

        return array_values([...$registry->inGroup(SettingGroup::Identity), ...$registry->inGroup(SettingGroup::Mail)]);
    }

    /** @return list<array<string, mixed>> */
    private function defaultRules(): array
    {
        return array_values(ApprovalRule::query()->with('steps')->orderBy('id')->get()->map(fn (ApprovalRule $rule): array => [
            'document_type' => $rule->document_type->value, 'name' => $rule->name, 'min_amount' => $rule->min_amount, 'max_amount' => $rule->max_amount,
            'steps' => $rule->steps->map(fn (ApprovalRuleStep $step): array => ['approver_type' => $step->approver_type->value, 'role_id' => $step->role_id, 'sla_days' => $step->sla_days])->all(),
        ])->all());
    }
}
