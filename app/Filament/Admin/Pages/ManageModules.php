<?php

namespace App\Filament\Admin\Pages;

use App\Domain\Contract\RunningContracts;
use App\Domain\Tendering\RunningTenders;
use App\Filament\Admin\NavigationGroup;
use App\Support\Modules\Module;
use App\Support\Modules\Modules;
use App\Support\Modules\ModuleState;
use App\Support\Modules\SetModuleState;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Gate;
use UnitEnum;

class ManageModules extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Configuration;

    protected static ?string $slug = 'modules';

    public static function canAccess(): bool
    {
        return Gate::allows('viewAny', ModuleState::class);
    }

    public static function getNavigationLabel(): string
    {
        return __('Modul');
    }

    public function getTitle(): string|Htmlable
    {
        return __('Modul opsional');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components(array_map(function (Module $module): Section {
            $enabled = app(Modules::class)->isEnabled($module);

            return Section::make($module->label())
                ->description(__('Bila dimatikan:').' '.$module->whenDisabled())
                ->headerActions([$this->toggleAction()->arguments(['module' => $module->value])
                    ->label($enabled ? __('Matikan') : __('Aktifkan'))
                    ->color($enabled ? 'danger' : 'success')])
                ->schema([Text::make($enabled ? __('Aktif') : __('Nonaktif'))->badge()->color($enabled ? 'success' : 'gray')]);
        }, Module::cases()));
    }

    public function toggleAction(): Action
    {
        return Action::make('toggle')
            ->visible(fn (): bool => Gate::allows('update', ModuleState::class))
            ->requiresConfirmation()
            ->modalHeading(fn (array $arguments): string => Module::from($arguments['module'])->label())
            ->modalDescription(fn (array $arguments): string => trim(__('Menu, halaman, API, dan proses terjadwal modul ini ikut berubah. Datanya tetap tersimpan.').' '.$this->runningWarning(Module::from($arguments['module']))))
            ->action(function (array $arguments): void {
                $module = Module::from($arguments['module']);
                $enable = ! app(Modules::class)->isEnabled($module);

                app(SetModuleState::class)->execute(auth()->user(), $module, $enable);

                Notification::make()->success()
                    ->title($enable ? __('Modul diaktifkan') : __('Modul dimatikan'))->send();
            });
    }

    private function runningWarning(Module $module): string
    {
        if (! app(Modules::class)->isEnabled($module)) {
            return '';
        }

        $running = match ($module) {
            Module::Tendering => app(RunningTenders::class)->numbers(),
            Module::Contract => app(RunningContracts::class)->numbers(),
            default => [],
        };

        return $running === [] ? '' : __(':count :type masih berjalan dan akan terhenti: :numbers.', [
            'count' => count($running), 'type' => $module === Module::Contract ? __('kontrak') : __('tender'), 'numbers' => implode(', ', $running),
        ]);
    }
}
