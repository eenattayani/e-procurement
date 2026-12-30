<?php

namespace App\Filament\Admin\Resources\Roles;

use App\Domain\Administration\Actions\DeleteRole;
use App\Domain\Administration\Enums\Permission;
use App\Domain\Administration\Models\Role;
use App\Filament\Admin\NavigationGroup;
use App\Filament\Admin\Resources\Roles\Pages\CreateRole;
use App\Filament\Admin\Resources\Roles\Pages\EditRole;
use App\Filament\Admin\Resources\Roles\Pages\ListRoles;
use App\Support\Exceptions\BusinessRuleException;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class RoleResource extends Resource
{
    protected static ?string $model = Role::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Organization;

    protected static ?string $recordTitleAttribute = 'label';

    public static function getModelLabel(): string
    {
        return __('peran');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Peran dan izin');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make()->schema([
                TextInput::make('label')->label(__('Nama peran'))->required()->maxLength(100),
                CheckboxList::make('permissions')->label(__('Izin'))->columns(2)->bulkToggleable()
                    ->options(fn (): array => collect(Permission::cases())->mapWithKeys(fn (Permission $permission): array => [$permission->value => $permission->label()])->all())
                    ->afterStateHydrated(fn (CheckboxList $component, ?Role $record) => $component->state($record?->permissions()->pluck('name')->all() ?? [])),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount(['permissions', 'users']))
            ->defaultSort('label')
            ->columns([
                TextColumn::make('label')->label(__('Nama peran'))->searchable()->sortable(),
                TextColumn::make('is_system')->label(__('Jenis'))->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? __('Bawaan') : __('Tambahan'))
                    ->color(fn (bool $state): string => $state ? 'primary' : 'gray'),
                TextColumn::make('permissions_count')->label(__('Jumlah izin')),
                TextColumn::make('users_count')->label(__('Pengguna')),
            ])
            ->recordActions([
                EditAction::make()->hidden(fn (Role $record): bool => $record->isSuperAdmin()),
                DeleteAction::make()->using(function (Role $record): bool {
                    try {
                        app(DeleteRole::class)->execute(auth()->user(), $record);

                        return true;
                    } catch (BusinessRuleException $exception) {
                        Notification::make()->danger()->title(e($exception->getMessage()))->send();

                        return false;
                    }
                }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRoles::route('/'),
            'create' => CreateRole::route('/create'),
            'edit' => EditRole::route('/{record}/edit'),
        ];
    }
}
