<?php

namespace App\Filament\Admin\Resources\Tenders\RelationManagers;

use App\Domain\Evaluation\Enums\AwardStatus;
use App\Domain\Evaluation\Models\Award;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\LatestOffers;
use App\Domain\Sourcing\Models\Bid;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Tendering\Actions\RecordGuarantee;
use App\Domain\Tendering\Actions\SettleGuarantee;
use App\Domain\Tendering\Enums\GuaranteeStatus;
use App\Domain\Tendering\Enums\GuaranteeType;
use App\Domain\Tendering\Models\Guarantee;
use App\Filament\Concerns\RunsActions;
use App\Filament\Shared\Display;
use App\Filament\Shared\Fields\MoneyInput;
use App\Filament\Shared\Vendors\VendorForm;
use App\Support\Files\PrivateFile;
use App\Support\Settings\Settings;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/** Jaminan penawaran dan pelaksanaan. Tampil setelah penawaran dibuka (K-14). */
class GuaranteesRelationManager extends RelationManager
{
    use RunsActions;

    protected static string $relationship = 'guarantees';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Jaminan');
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord instanceof SourcingPackage && $ownerRecord->rounds()->whereNotNull('opened_at')->exists() && Gate::allows('view', $ownerRecord);
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        $today = now()->timezone(app(Settings::class)->timezone())->toDateString();

        return $table
            ->modelLabel(__('jaminan'))
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['files', 'owner.vendor']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('type')->label(__('Jenis'))->formatStateUsing(fn (GuaranteeType $state): string => $state->label()),
                TextColumn::make('vendor_name')->label(__('Vendor'))->state(fn (Guarantee $record): ?string => $record->vendor()?->name),
                TextColumn::make('issuer')->label(__('Penerbit'))->description(fn (Guarantee $record): string => $record->number),
                Display::moneyColumn('amount', __('Nilai')),
                TextColumn::make('valid_until')->label(__('Berlaku sampai'))->date('d/m/Y', 'UTC')
                    ->description(fn (Guarantee $record): ?string => $record->isExpired($today) ? __('Sudah lewat') : null)->color(fn (Guarantee $record): ?string => $record->isExpired($today) ? 'danger' : null),
                TextColumn::make('file_links')->label(__('Berkas'))->html()->placeholder('-')
                    ->state(fn (Guarantee $record): array => $record->files->map(fn (PrivateFile $file): string => '<a class="text-primary-600 underline" target="_blank" href="'.e($file->url()).'">'.e($file->original_name).'</a>')->all()),
                Display::badgeColumn('status'),
                TextColumn::make('status_note')->label(__('Catatan'))->wrap()->placeholder('-'),
            ])
            ->headerActions([
                Action::make('record')->label(__('Catat jaminan'))->visible(fn (): bool => $this->types() !== [] && Gate::allows('manage', $this->package()))
                    ->schema([
                        Select::make('type')->label(__('Jenis jaminan'))->required()->live()->options(fn (): array => $this->types())->afterStateUpdated(fn (callable $set) => $set('vendor_id', null)),
                        Select::make('vendor_id')->label(__('Vendor'))->required()->options(fn (Get $get): array => $this->vendors($get('type'))),
                        TextInput::make('issuer')->label(__('Penerbit'))->helperText(__('Bank atau perusahaan penjaminan.'))->required()->maxLength(255),
                        TextInput::make('number')->label(__('Nomor jaminan'))->required()->maxLength(100),
                        MoneyInput::make('amount')->label(__('Nilai'))->required(),
                        DatePicker::make('valid_until')->label(__('Berlaku sampai'))->required(),
                        VendorForm::upload(__('Berkas'))->required(false),
                    ])
                    ->action(function (array $data): void {
                        self::runInModal(fn () => app(RecordGuarantee::class)->execute(auth()->user(), $this->package(), $data));
                        Notification::make()->success()->title(__('Jaminan dicatat'))->send();
                    }),
            ])
            ->recordActions([
                Action::make('settle')->label(__('Selesaikan'))->visible(fn (Guarantee $record): bool => $record->status === GuaranteeStatus::Active && Gate::allows('manage', $this->package()))
                    ->modalDescription(__('Pilihan ini tidak dapat diubah.'))
                    ->schema([
                        Select::make('status')->label(__('Status'))->required()->live()->options([GuaranteeStatus::Returned->value => __('Dikembalikan ke vendor'), GuaranteeStatus::Claimed->value => __('Dicairkan')]),
                        Textarea::make('note')->label(__('Catatan'))->required(fn (Get $get): bool => $get('status') === GuaranteeStatus::Claimed->value)->maxLength(1000),
                    ])
                    ->action(function (Guarantee $record, array $data): void {
                        self::runInModal(fn () => app(SettleGuarantee::class)->execute(auth()->user(), $record, $data));
                        Notification::make()->success()->title(__('Jaminan diperbarui'))->send();
                    }),
            ])
            ->emptyStateHeading(__('Belum ada jaminan'));
    }

    /** @return array<string, string> Jenis yang dapat dicatat pada tahap ini, sama dengan aturan RecordGuarantee */
    private function types(): array
    {
        $status = $this->package()->status;
        $isAwarded = in_array($status, [SourcingStatus::Awarded, SourcingStatus::Objection, SourcingStatus::Completed], true);

        return [
            ...(in_array($status, [SourcingStatus::Opened, SourcingStatus::Evaluation, SourcingStatus::AwardApproval, SourcingStatus::Awarded, SourcingStatus::Objection], true) ? [GuaranteeType::Bid->value => GuaranteeType::Bid->label()] : []),
            ...($isAwarded ? [GuaranteeType::Performance->value => GuaranteeType::Performance->label()] : []),
        ];
    }

    /** @return array<int, string> */
    private function vendors(mixed $type): array
    {
        return match ($type instanceof GuaranteeType ? $type : GuaranteeType::tryFrom((string) $type)) {
            GuaranteeType::Bid => app(LatestOffers::class)->openedBids($this->package())->mapWithKeys(fn (Bid $bid): array => [(int) $bid->participant?->vendor_id => (string) $bid->participant?->vendor?->name])->all(),
            GuaranteeType::Performance => $this->package()->awards()->with('vendor')->where('status', AwardStatus::Approved)->get()->mapWithKeys(fn (Award $award): array => [$award->vendor_id => (string) $award->vendor?->name])->all(),
            null => [],
        };
    }

    private function package(): SourcingPackage
    {
        /** @var SourcingPackage */
        return $this->getOwnerRecord();
    }
}
