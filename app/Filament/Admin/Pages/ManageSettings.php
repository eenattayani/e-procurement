<?php

namespace App\Filament\Admin\Pages;

use App\Filament\Admin\NavigationGroup;
use App\Filament\Concerns\RunsActions;
use App\Filament\Shared\Fields\MoneyInput;
use App\Http\Controllers\BrandingController;
use App\Support\Settings\Setting;
use App\Support\Settings\SettingDefinition;
use App\Support\Settings\SettingGroup;
use App\Support\Settings\Settings;
use App\Support\Settings\SettingsRegistry;
use App\Support\Settings\SettingType;
use App\Support\Settings\UpdateSettings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\HtmlString;
use UnitEnum;

/**
 * Formulir dibentuk dari SettingsRegistry, sehingga definisi baru langsung tampil.
 *
 * @property-read Schema $form
 */
class ManageSettings extends Page
{
    use RunsActions;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Configuration;

    protected static ?string $slug = 'settings';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return Gate::allows('viewAny', Setting::class);
    }

    public static function getNavigationLabel(): string
    {
        return __('Pengaturan');
    }

    public function getTitle(): string|Htmlable
    {
        return __('Pengaturan');
    }

    public function mount(): void
    {
        $this->fillForm();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->disabled(! $this->canUpdate())
            ->components([
                Tabs::make()->persistTabInQueryString()->tabs(array_map(
                    fn (SettingGroup $group): Tab => Tab::make($group->label())->columns(2)->schema(array_values(array_map(
                        $this->component(...),
                        app(SettingsRegistry::class)->inGroup($group),
                    ))),
                    SettingGroup::cases(),
                )),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')->label(__('Simpan'))->submit('save')->visible($this->canUpdate()),
                    ]),
                ]),
        ]);
    }

    /** @return array<Action> */
    protected function getHeaderActions(): array
    {
        return array_map(fn (string $asset, string $label): Action => Action::make('remove_'.$asset)
            ->label($label)
            ->color('danger')->outlined()
            ->visible(fn (): bool => $this->canUpdate() && BrandingController::url($asset) !== null)
            ->requiresConfirmation()
            ->action(function () use ($asset): void {
                $this->runAction(fn () => app(UpdateSettings::class)->execute(auth()->user(), ["identity.{$asset}" => null]));
                Notification::make()->success()->title(__('Gambar dihapus'))->send();
            }), ['logo', 'favicon'], [__('Hapus logo'), __('Hapus favicon')]);
    }

    public function save(): void
    {
        $state = $this->form->getState();
        $values = [];

        foreach (app(SettingsRegistry::class)->all() as $definition) {
            $value = $state[$definition->field()] ?? null;

            // Gambar yang tidak diganti tidak dikirim, sehingga nilai lama tetap dipakai.
            if ($definition->type === SettingType::Image && ! $value instanceof UploadedFile) {
                continue;
            }

            $values[$definition->key] = $value;
        }

        $this->runAction(fn () => app(UpdateSettings::class)->execute(auth()->user(), $values));

        $this->fillForm();
        Notification::make()->success()->title(__('Pengaturan disimpan'))->send();
    }

    private function canUpdate(): bool
    {
        return Gate::allows('update', Setting::class);
    }

    private function fillForm(): void
    {
        $settings = app(Settings::class);
        $state = [];

        foreach (app(SettingsRegistry::class)->all() as $definition) {
            if (! in_array($definition->type, [SettingType::Secret, SettingType::Image], true)) {
                $state[$definition->field()] = $settings->get($definition->key);
            }
        }

        $this->form->fill($state);
    }

    private function component(SettingDefinition $definition): Field
    {
        $name = $definition->field();

        $component = match ($definition->type) {
            SettingType::String => TextInput::make($name),
            SettingType::Text => Textarea::make($name)->rows(3),
            SettingType::Integer => TextInput::make($name)->integer(),
            SettingType::Money => MoneyInput::make($name),
            SettingType::Boolean => Toggle::make($name),
            SettingType::Color => ColorPicker::make($name),
            SettingType::Select => Select::make($name)->options($definition->optionList())->searchable()->selectablePlaceholder(false),
            SettingType::MultiSelect => Select::make($name)->multiple()->options($definition->optionList()),
            SettingType::Secret => TextInput::make($name)->password()->autocomplete('new-password'),
            SettingType::Image => FileUpload::make($name)->storeFiles(false)->acceptedFileTypes(['image/png', 'image/jpeg'])->maxSize(2048),
        };

        return $component
            ->label($definition->label)
            ->helperText($definition->type === SettingType::Image ? $this->imageHelp($definition) : $definition->help)
            ->required($definition->isRequired());
    }

    private function imageHelp(SettingDefinition $definition): string|Htmlable|null
    {
        $url = BrandingController::url(str_replace('identity.', '', $definition->key));

        return $url === null ? $definition->help : new HtmlString(
            '<img src="'.e($url).'" alt="'.e($definition->label).'" style="max-height:3rem">'.e(__('Terpasang saat ini. Unggah gambar baru untuk mengganti.')),
        );
    }
}
