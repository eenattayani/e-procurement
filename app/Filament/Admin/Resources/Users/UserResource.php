<?php

namespace App\Filament\Admin\Resources\Users;

use App\Domain\Administration\Actions\ResetUserMfa;
use App\Domain\Administration\Models\Role;
use App\Domain\Administration\Models\User;
use App\Filament\Admin\NavigationGroup;
use App\Filament\Admin\Resources\Users\Pages\CreateUser;
use App\Filament\Admin\Resources\Users\Pages\EditUser;
use App\Filament\Admin\Resources\Users\Pages\ListUsers;
use App\Support\Exceptions\BusinessRuleException;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Organization;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getModelLabel(): string
    {
        return __('pengguna');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Pengguna');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make()->columns(2)->schema([
                TextInput::make('name')->label(__('Nama'))->required()->maxLength(150),
                TextInput::make('email')->label(__('Email'))->email()->required()->maxLength(255),
                Select::make('division_id')->label(__('Divisi'))
                    ->relationship('division', 'name', fn (Builder $query) => $query->where('is_active', true))
                    ->searchable()->preload(),
                Select::make('roles')->label(__('Peran'))->multiple()
                    ->options(fn (): array => Role::query()->orderBy('label')->pluck('label', 'name')->all())
                    ->afterStateHydrated(fn (Select $component, ?User $record) => $component->state($record?->getRoleNames()->all() ?? [])),
                Toggle::make('is_active')->label(__('Aktif'))->default(true)
                    ->helperText(__('Pengguna nonaktif langsung kehilangan akses.')),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['division', 'roles']))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label(__('Nama'))->searchable()->sortable(),
                TextColumn::make('email')->label(__('Email'))->searchable(),
                TextColumn::make('division.name')->label(__('Divisi'))->placeholder('-'),
                TextColumn::make('roles.label')->label(__('Peran'))->badge()->placeholder(__('Tanpa peran')),
                IconColumn::make('has_mfa')->label('2FA')->boolean()->state(fn (User $record): bool => $record->hasMfaEnabled()),
                TextColumn::make('is_active')->label(__('Status'))->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? __('Aktif') : __('Nonaktif'))
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
                TextColumn::make('last_login_at')->label(__('Login terakhir'))->dateTime('d/m/Y H:i')->placeholder('-')->sortable(),
            ])
            ->filters([
                SelectFilter::make('division')->label(__('Divisi'))->relationship('division', 'name'),
                SelectFilter::make('roles')->label(__('Peran'))->relationship('roles', 'label'),
                TernaryFilter::make('is_active')->label(__('Aktif')),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('resetMfa')->label(__('Reset 2FA'))->icon(Heroicon::OutlinedKey)->color('danger')
                    ->visible(fn (User $record): bool => $record->hasMfaEnabled() && ! $record->is(auth()->user()))
                    ->authorize('update')
                    ->requiresConfirmation()
                    ->modalDescription(__('Pengguna harus mengaktifkan ulang 2FA saat masuk. Pastikan identitas pemohon sudah diperiksa.'))
                    ->action(function (User $record): void {
                        try {
                            app(ResetUserMfa::class)->execute(auth()->user(), $record);
                            Notification::make()->success()->title(__('2FA direset'))->send();
                        } catch (BusinessRuleException $exception) {
                            Notification::make()->danger()->title(e($exception->getMessage()))->send();
                        }
                    }),
            ])
            ->emptyStateHeading(__('Belum ada pengguna'));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}
