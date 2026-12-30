<?php

namespace App\Filament\Admin\Resources\LoginLogs;

use App\Domain\Administration\Enums\LoginResult;
use App\Domain\Administration\Models\LoginLog;
use App\Filament\Admin\NavigationGroup;
use App\Filament\Admin\Resources\LoginLogs\Pages\ListLoginLogs;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class LoginLogResource extends Resource
{
    protected static ?string $model = LoginLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFingerPrint;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Supervision;

    public static function getModelLabel(): string
    {
        return __('log login');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Log login');
    }

    public static function table(Table $table): Table
    {
        $guards = ['web' => __('Internal'), 'vendor' => __('Vendor')];

        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('occurred_at')->label(__('Waktu'))->dateTime('d/m/Y H:i:s'),
                TextColumn::make('email')->label(__('Email'))->searchable(),
                TextColumn::make('guard')->label(__('Portal'))->formatStateUsing(fn (string $state): string => $guards[$state] ?? $state),
                TextColumn::make('result')->label(__('Hasil'))->badge()
                    ->formatStateUsing(fn (LoginResult $state): string => $state->label())
                    ->color(fn (LoginResult $state): string => $state->color()),
                TextColumn::make('ip_address')->label('IP')->placeholder('-'),
                TextColumn::make('user_agent')->label(__('Perangkat'))->limit(50)->placeholder('-'),
            ])
            ->filters([
                SelectFilter::make('result')->label(__('Hasil'))
                    ->options(collect(LoginResult::cases())->mapWithKeys(fn (LoginResult $case): array => [$case->value => $case->label()])->all()),
                SelectFilter::make('guard')->label(__('Portal'))->options($guards),
            ])
            ->emptyStateHeading(__('Belum ada log login'));
    }

    public static function getPages(): array
    {
        return ['index' => ListLoginLogs::route('/')];
    }
}
