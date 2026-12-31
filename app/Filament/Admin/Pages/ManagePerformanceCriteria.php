<?php

namespace App\Filament\Admin\Pages;

use App\Domain\Performance\Actions\SavePerformanceCriteria;
use App\Domain\Performance\Enums\CriterionSource;
use App\Domain\Performance\Models\PerformanceCriterion;
use App\Filament\Admin\NavigationGroup;
use App\Filament\Concerns\RunsActions;
use App\Support\Modules\BelongsToModule;
use App\Support\Modules\Module;
use App\Support\Money\Quantity;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Gate;
use UnitEnum;

/** @property-read Schema $form */
class ManagePerformanceCriteria extends Page
{
    use BelongsToModule {
        canAccess as private moduleAllowsAccess;
    }
    use RunsActions;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Configuration;

    protected static ?string $slug = 'performance-criteria';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function getModule(): Module
    {
        return Module::VendorPerformance;
    }

    public static function canAccess(): bool
    {
        return self::moduleAllowsAccess() && Gate::allows('viewAny', PerformanceCriterion::class);
    }

    public static function getNavigationLabel(): string
    {
        return __('Kriteria kinerja');
    }

    public function getTitle(): string|Htmlable
    {
        return __('Kriteria kinerja vendor');
    }

    public function mount(): void
    {
        $this->fillForm();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->disabled(! $this->canUpdate())->components([
            Section::make(__('Kriteria dan bobot'))->description(__('Jumlah bobot harus 100%. Penilaian yang sudah dibuat tetap memakai bobot lamanya. Periode dan batas grade diatur di menu Pengaturan, tab Vendor.'))->schema([
                Repeater::make('criteria')->label(__('Kriteria'))->hiddenLabel()->columns(['default' => 1, 'md' => 3])->minItems(1)->maxItems(20)->reorderableWithButtons()
                    ->addActionLabel(__('Tambah kriteria'))
                    ->schema([
                        Hidden::make('id'),
                        TextInput::make('name')->label(__('Nama kriteria'))->required()->maxLength(100),
                        TextInput::make('weight')->label(__('Bobot (%)'))->required()->inputMode('decimal')->rules(['numeric', 'decimal:0,2', 'gt:0', 'max:100']),
                        Select::make('source')->label(__('Asal nilai'))->required()->options(CriterionSource::options())->default(CriterionSource::Manual->value)->selectablePlaceholder(false),
                    ]),
            ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])->livewireSubmitHandler('save')
                ->footer([Actions::make([Action::make('save')->label(__('Simpan'))->submit('save')->visible($this->canUpdate())])]),
        ]);
    }

    public function save(): void
    {
        $state = $this->form->getState();
        $this->runAction(fn () => app(SavePerformanceCriteria::class)->execute(auth()->user(), array_values($state['criteria'] ?? [])));
        $this->fillForm();
        Notification::make()->success()->title(__('Kriteria disimpan'))->send();
    }

    private function canUpdate(): bool
    {
        return Gate::allows('update', PerformanceCriterion::class);
    }

    private function fillForm(): void
    {
        $this->form->fill(['criteria' => PerformanceCriterion::query()->scopes('active')->get()->map(fn (PerformanceCriterion $row): array => [
            'id' => $row->id, 'name' => $row->name, 'weight' => Quantity::trim($row->weight), 'source' => $row->source->value,
        ])->all()]);
    }
}
