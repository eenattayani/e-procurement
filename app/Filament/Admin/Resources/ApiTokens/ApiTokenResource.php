<?php

namespace App\Filament\Admin\Resources\ApiTokens;

use App\Domain\Administration\Enums\Permission;
use App\Domain\Integration\Actions\RevokeApiToken;
use App\Domain\Integration\Enums\ApiScope;
use App\Domain\Integration\Models\ApiToken;
use App\Filament\Admin\NavigationGroup;
use App\Filament\Admin\Resources\ApiTokens\Pages\ManageApiTokens;
use App\Filament\Concerns\RunsActions;
use App\Support\Modules\BelongsToModule;
use App\Support\Modules\Module;
use App\Support\Settings\Settings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use UnitEnum;

/** Pemilik melihat tokennya sendiri. Pemegang izin kelola melihat dan mencabut semuanya. */
class ApiTokenResource extends Resource
{
    use BelongsToModule, RunsActions;

    protected static ?string $model = ApiToken::class;

    protected static ?string $slug = 'api-tokens';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedKey;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Configuration;

    protected static ?int $navigationSort = 20;

    public static function getModule(): Module
    {
        return Module::RestApi;
    }

    public static function getModelLabel(): string
    {
        return __('token API');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Token API');
    }

    /** @return Builder<ApiToken> */
    public static function getEloquentQuery(): Builder
    {
        $user = auth()->user();

        return ApiToken::query()->unless($user?->checkPermissionTo(Permission::ApiTokensManage->value, 'web'), fn (Builder $query) => $query
            ->where('tokenable_type', $user?->getMorphClass())->where('tokenable_id', $user?->getKey()));
    }

    public static function form(Schema $schema): Schema
    {
        $settings = app(Settings::class);
        $today = now($settings->timezone());

        return $schema->columns(1)->components([
            TextInput::make('name')->label(__('Nama'))->required()->maxLength(100)->placeholder(__('Misalnya: Sinkronisasi akuntansi')),
            CheckboxList::make('scopes')->label(__('Cakupan'))->required()->columns(['default' => 1, 'sm' => 2])->options(fn (): array => ApiScope::optionsFor(auth()->user()))
                ->helperText(__('Pilih seperlunya. Hanya cakupan yang sesuai dengan izin akun Anda yang tersedia.')),
            DatePicker::make('expires_at')->label(__('Berlaku sampai'))->required()->default($today->copy()->addDays(min(90, $settings->integer('api.token_max_days')))->toDateString())
                ->minDate($today->copy()->addDay()->toDateString())->maxDate($today->copy()->addDays($settings->integer('api.token_max_days'))->toDateString()),
            TextInput::make('current_password')->label(__('Kata sandi Anda'))->password()->revealable()->required()->autocomplete('current-password'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('tokenable'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('name')->label(__('Nama'))->searchable()->wrap(),
                TextColumn::make('tokenable.name')->label(__('Pemilik')),
                TextColumn::make('scopes')->label(__('Cakupan'))->state(fn (ApiToken $record): array => $record->scopeLabels())->badge()->color('gray')->limitList(3)->expandableLimitedList(),
                TextColumn::make('last_used_at')->label(__('Terakhir dipakai'))->dateTime('d/m/Y H:i')->placeholder(__('Belum pernah'))->sortable(),
                TextColumn::make('expires_at')->label(__('Berlaku sampai'))->date('d/m/Y')->sortable(),
                TextColumn::make('state')->label(__('Status'))->badge()
                    ->state(fn (ApiToken $record): string => $record->isExpired() ? __('Kedaluwarsa') : __('Aktif'))->color(fn (ApiToken $record): string => $record->isExpired() ? 'gray' : 'success'),
            ])
            ->recordActions([
                Action::make('revoke')->label(__('Cabut'))->color('danger')->requiresConfirmation()
                    ->modalHeading(fn (ApiToken $record): string => __('Cabut token :name?', ['name' => $record->name]))
                    ->modalDescription(__('Sistem yang memakai token ini langsung kehilangan akses. Token yang dicabut tidak dapat dikembalikan.'))
                    ->visible(fn (ApiToken $record): bool => Gate::allows('delete', $record))
                    ->action(function (ApiToken $record): void {
                        self::runInModal(fn () => app(RevokeApiToken::class)->execute(auth()->user(), $record));
                        Notification::make()->success()->title(__('Token dicabut'))->send();
                    }),
            ])
            ->emptyStateHeading(__('Belum ada token'))
            ->emptyStateDescription(__('Buat token agar sistem lain dapat membaca atau mengirim data atas nama akun Anda.'));
    }

    public static function getPages(): array
    {
        return ['index' => ManageApiTokens::route('/')];
    }
}
