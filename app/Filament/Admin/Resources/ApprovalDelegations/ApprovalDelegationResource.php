<?php

namespace App\Filament\Admin\Resources\ApprovalDelegations;

use App\Domain\Administration\Enums\Permission;
use App\Domain\Administration\Models\User;
use App\Domain\Approval\Actions\CreateApprovalDelegation;
use App\Domain\Approval\Actions\RevokeApprovalDelegation;
use App\Domain\Approval\Enums\ApprovalDocumentType;
use App\Domain\Approval\Models\ApprovalDelegation;
use App\Filament\Admin\NavigationGroup;
use App\Filament\Admin\Resources\ApprovalDelegations\Pages\ManageApprovalDelegations;
use App\Filament\Concerns\RunsActions;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use UnitEnum;

class ApprovalDelegationResource extends Resource
{
    use RunsActions;

    protected static ?string $model = ApprovalDelegation::class;

    protected static ?string $slug = 'approval-delegations';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Procurement;

    protected static ?int $navigationSort = 9;

    public static function getModelLabel(): string
    {
        return __('delegasi');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Delegasi persetujuan');
    }

    public static function getEloquentQuery(): Builder
    {
        $user = auth()->user();

        return parent::getEloquentQuery()->unless($user->checkPermissionTo(Permission::ApprovalsViewAll->value, 'web'), fn (Builder $query) => $query
            ->where(fn (Builder $own) => $own->where('delegator_id', $user->id)->orWhere('delegate_id', $user->id)));
    }

    public static function form(Schema $schema): Schema
    {
        $today = ApprovalDelegation::today();

        return $schema->columns(2)->components([
            Select::make('delegate_id')->label(__('Penerima delegasi'))->required()->searchable()->columnSpanFull()
                ->options(fn (): array => User::query()->where('is_active', true)->whereKeyNot(auth()->id())->orderBy('name')->pluck('name', 'id')->all()),
            DatePicker::make('starts_at')->label(__('Mulai'))->default($today)->minDate($today)->required(),
            DatePicker::make('ends_at')->label(__('Sampai'))->afterOrEqual('starts_at')->required(),
            Select::make('document_type')->label(__('Jenis dokumen'))->options(ApprovalDocumentType::options())->placeholder(__('Semua dokumen')),
            TextInput::make('reason')->label(__('Alasan'))->required()->maxLength(500),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['delegator', 'delegate']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('delegator.name')->label(__('Dari')),
                TextColumn::make('delegate.name')->label(__('Kepada')),
                TextColumn::make('starts_at')->label(__('Mulai'))->date('d/m/Y', 'UTC'),
                TextColumn::make('ends_at')->label(__('Sampai'))->date('d/m/Y', 'UTC'),
                TextColumn::make('document_type')->label(__('Jenis dokumen'))->placeholder(__('Semua dokumen'))
                    ->formatStateUsing(fn (ApprovalDocumentType $state): string => $state->label()),
                TextColumn::make('reason')->label(__('Alasan'))->wrap(),
                TextColumn::make('state')->label(__('Status'))->badge()
                    ->state(fn (ApprovalDelegation $record): string => $record->state()['label'])->color(fn (ApprovalDelegation $record): string => $record->state()['color']),
            ])
            ->recordActions([
                Action::make('revoke')->label(__('Cabut'))->color('danger')->requiresConfirmation()
                    ->modalDescription(__('Penerima langsung kehilangan wewenang. Keputusan yang sudah dibuat tetap berlaku.'))
                    ->visible(fn (ApprovalDelegation $record): bool => $record->isRevocable() && Gate::allows('update', $record))
                    ->action(function (ApprovalDelegation $record): void {
                        self::runInModal(fn () => app(RevokeApprovalDelegation::class)->execute(auth()->user(), $record));
                        Notification::make()->success()->title(__('Delegasi dicabut'))->send();
                    }),
            ])
            ->emptyStateHeading(__('Belum ada delegasi'))
            ->emptyStateDescription(__('Buat delegasi bila Anda tidak dapat memutuskan persetujuan untuk sementara.'));
    }

    public static function createAction(): CreateAction
    {
        return CreateAction::make()->createAnother(false)
            ->using(fn (array $data): Model => self::runInModal(fn (): Model => app(CreateApprovalDelegation::class)->execute(auth()->user(), $data)));
    }

    public static function getPages(): array
    {
        return ['index' => ManageApprovalDelegations::route('/')];
    }
}
