<?php

namespace App\Filament\Admin\Resources\ApprovalRules;

use App\Domain\Approval\Enums\ApprovalDocumentType;
use App\Domain\Approval\Models\ApprovalRule;
use App\Domain\Approval\Models\ApprovalRuleStep;
use App\Filament\Admin\NavigationGroup;
use App\Filament\Admin\Resources\ApprovalRules\Pages\CreateApprovalRule;
use App\Filament\Admin\Resources\ApprovalRules\Pages\EditApprovalRule;
use App\Filament\Admin\Resources\ApprovalRules\Pages\ListApprovalRules;
use App\Filament\Shared\Fields\MoneyInput;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class ApprovalRuleResource extends Resource
{
    protected static ?string $model = ApprovalRule::class;

    protected static ?string $slug = 'approval-rules';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQueueList;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Configuration;

    public static function getModelLabel(): string
    {
        return __('aturan persetujuan');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Matriks persetujuan');
    }

    public static function form(Schema $schema): Schema
    {
        $type = fn (Get $get): ?ApprovalDocumentType => ApprovalStepsField::type($get('document_type'));

        return $schema->columns(1)->components([
            Section::make(__('Berlaku untuk'))->columns(2)
                ->description(__('Dokumen yang sudah diajukan tetap memakai aturan saat pengajuannya.'))
                ->schema([
                    Select::make('document_type')->label(__('Jenis dokumen'))->options(ApprovalDocumentType::options())->required()->live(),
                    TextInput::make('name')->label(__('Nama aturan'))->required()->maxLength(150),
                    Select::make('division_id')->label(__('Divisi'))->relationship('division', 'name')->searchable()->preload()->placeholder(__('Semua divisi'))
                        ->visible(fn (Get $get): bool => $type($get)?->hasDivision() ?? true)
                        ->helperText(__('Aturan khusus divisi didahulukan dari aturan semua divisi.')),
                    Toggle::make('is_active')->label(__('Aktif'))->default(true)->inline(false),
                    MoneyInput::make('min_amount')->label(__('Di atas nominal'))->default('0')
                        ->visible(fn (Get $get): bool => $type($get)?->hasAmount() ?? true)
                        ->helperText(__('Nominal ini sendiri tidak termasuk.')),
                    MoneyInput::make('max_amount')->label(__('Sampai nominal'))->placeholder(__('Tanpa batas'))
                        ->visible(fn (Get $get): bool => $type($get)?->hasAmount() ?? true)
                        ->helperText(__('Nominal ini termasuk. Kosongkan bila tanpa batas.')),
                ]),
            Section::make(__('Tingkat persetujuan'))->description(__('Diputuskan berurutan dari atas.'))->schema([
                ApprovalStepsField::make(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultPaginationPageOption(25)
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['division', 'steps.role', 'steps.user']))
            ->defaultSort(fn (Builder $query) => $query->orderBy('document_type')->orderBy('division_id')->orderBy('min_amount'))
            ->columns([
                TextColumn::make('name')->label(__('Nama aturan'))->searchable()->wrap()
                    ->description(fn (ApprovalRule $record): string => $record->document_type->label()),
                TextColumn::make('division.name')->label(__('Divisi'))->placeholder(__('Semua divisi')),
                TextColumn::make('range')->label(__('Nominal'))->state(fn (ApprovalRule $record): string => $record->rangeLabel())->wrap(),
                TextColumn::make('approvers')->label(__('Penyetuju'))->listWithLineBreaks()
                    ->state(fn (ApprovalRule $record): array => $record->steps->map(fn (ApprovalRuleStep $step): string => "{$step->sequence}. {$step->approverLabel()}")->all()),
                TextColumn::make('is_active')->label(__('Status'))->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? __('Aktif') : __('Nonaktif'))->color(fn (bool $state): string => $state ? 'success' : 'gray'),
            ])
            ->filters([
                SelectFilter::make('document_type')->label(__('Jenis dokumen'))->options(ApprovalDocumentType::options()),
                TernaryFilter::make('is_active')->label(__('Aktif')),
            ])
            ->recordActions([EditAction::make()])
            ->emptyStateHeading(__('Belum ada aturan'))
            ->emptyStateDescription(__('Tanpa aturan, dokumen tidak dapat diajukan.'));
    }

    public static function getPages(): array
    {
        return ['index' => ListApprovalRules::route('/'), 'create' => CreateApprovalRule::route('/create'), 'edit' => EditApprovalRule::route('/{record}/edit')];
    }
}
