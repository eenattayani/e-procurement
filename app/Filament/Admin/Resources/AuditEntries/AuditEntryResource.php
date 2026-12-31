<?php

namespace App\Filament\Admin\Resources\AuditEntries;

use App\Filament\Admin\NavigationGroup;
use App\Filament\Admin\Resources\AuditEntries\Pages\ListAuditEntries;
use App\Support\Audit\AuditEntry;
use App\Support\Settings\Settings;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Lang;
use UnitEnum;

class AuditEntryResource extends Resource
{
    protected static ?string $model = AuditEntry::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Supervision;

    protected static ?string $slug = 'audit-trail';

    public static function getModelLabel(): string
    {
        return __('audit trail');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Audit trail');
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make()->columns(2)->schema([
                TextEntry::make('created_at')->label(__('Waktu'))->dateTime('d/m/Y H:i:s'),
                TextEntry::make('causer.name')->label(__('Pelaku'))->placeholder(__('Sistem')),
                TextEntry::make('onBehalfOf.name')->label(__('Atas nama'))->placeholder('-'),
                TextEntry::make('event')->label(__('Aksi'))->formatStateUsing(self::eventLabel(...)),
                TextEntry::make('subject_type')->label(__('Objek'))->state(fn (AuditEntry $record): string => self::subject($record)),
                TextEntry::make('ip_address')->label('IP')->placeholder('-'),
                TextEntry::make('user_agent')->label(__('Perangkat'))->placeholder('-'),
                TextEntry::make('via_api')->label(__('Lewat token API'))->state(fn (AuditEntry $record): ?string => $record->properties?->get('via_api'))
                    ->visible(fn (AuditEntry $record): bool => $record->properties?->has('via_api') ?? false),
            ]),
            KeyValueEntry::make('old')->label(__('Nilai sebelum'))->state(fn (AuditEntry $record): array => self::flatten($record->attribute_changes?->get('old'))),
            KeyValueEntry::make('new')->label(__('Nilai sesudah'))->state(fn (AuditEntry $record): array => self::flatten($record->attribute_changes?->get('attributes'))),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['causer', 'onBehalfOf']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label(__('Waktu'))->dateTime('d/m/Y H:i:s'),
                TextColumn::make('causer.name')->label(__('Pelaku'))->placeholder(__('Sistem'))
                    ->description(fn (AuditEntry $record): ?string => $record->onBehalfOf === null ? null : __('atas nama :name', ['name' => $record->onBehalfOf->name])),
                TextColumn::make('event')->label(__('Aksi'))->badge()->formatStateUsing(self::eventLabel(...)),
                TextColumn::make('subject_type')->label(__('Objek'))->state(fn (AuditEntry $record): string => self::subject($record)),
                TextColumn::make('ip_address')->label('IP')->placeholder('-'),
            ])
            ->filters([
                SelectFilter::make('subject_type')->label(__('Objek'))
                    ->options(fn (): array => AuditEntry::query()->whereNotNull('subject_type')->distinct()->orderBy('subject_type')->pluck('subject_type')
                        ->mapWithKeys(fn (string $type): array => [$type => self::subjectLabel($type)])->all()),
                SelectFilter::make('event')->label(__('Aksi'))->searchable()
                    ->options(fn (): array => AuditEntry::query()->whereNotNull('event')->distinct()->orderBy('event')->pluck('event')
                        ->mapWithKeys(fn (string $event): array => [$event => self::eventLabel($event)])->all()),
                Filter::make('period')->schema([
                    DatePicker::make('from')->label(__('Dari tanggal')),
                    DatePicker::make('until')->label(__('Sampai tanggal')),
                ])->query(fn (Builder $query, array $data): Builder => $query
                    ->when($data['from'] ?? null, fn (Builder $q, string $date) => $q->where('created_at', '>=', Date::parse($date, app(Settings::class)->timezone())->startOfDay()->utc()))
                    ->when($data['until'] ?? null, fn (Builder $q, string $date) => $q->where('created_at', '<=', Date::parse($date, app(Settings::class)->timezone())->endOfDay()->utc()))),
            ])
            ->recordActions([ViewAction::make()])
            ->emptyStateHeading(__('Belum ada catatan audit'));
    }

    public static function getPages(): array
    {
        return ['index' => ListAuditEntries::route('/')];
    }

    private static function subject(AuditEntry $record): string
    {
        return $record->subject_type === null ? '-' : self::subjectLabel($record->subject_type)." #{$record->subject_id}";
    }

    /** Label dari lang/id/audit.php. Kode asli dipakai bila belum diterjemahkan. */
    private static function eventLabel(string $state): string
    {
        return Lang::has("audit.events.{$state}") ? (string) __("audit.events.{$state}") : $state;
    }

    private static function subjectLabel(string $type): string
    {
        return Lang::has("audit.subjects.{$type}") ? (string) __("audit.subjects.{$type}") : $type;
    }

    /** @return array<string, string> */
    private static function flatten(mixed $values): array
    {
        return array_map(
            fn (mixed $value): string => match (true) {
                $value === null => '-',
                is_bool($value) => $value ? __('Ya') : __('Tidak'),
                default => (string) $value,
            },
            Arr::dot((array) $values),
        );
    }
}
