<?php

namespace App\Filament\Admin\Resources\Approvals;

use App\Domain\Approval\ApprovalInbox;
use App\Domain\Approval\Enums\ApprovalDocumentType;
use App\Domain\Approval\Enums\ApprovalStatus;
use App\Domain\Approval\Models\Approvable;
use App\Domain\Approval\Models\ApprovalRequest;
use App\Domain\Approval\Models\ProvidesApprovalFiles;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Filament\Admin\Approvals\ApprovalSections;
use App\Filament\Admin\NavigationGroup;
use App\Filament\Admin\Resources\Approvals\Pages\ListApprovals;
use App\Filament\Admin\Resources\Approvals\Pages\ViewApproval;
use App\Filament\Shared\Display;
use App\Support\Files\PrivateFile;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Kotak masuk dan riwayat persetujuan. */
class ApprovalResource extends Resource
{
    protected static ?string $model = ApprovalRequest::class;

    protected static ?string $slug = 'approvals';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxArrowDown;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Procurement;

    protected static ?int $navigationSort = 1;

    public static function getModelLabel(): string
    {
        return __('persetujuan');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Persetujuan');
    }

    public static function getNavigationBadge(): ?string
    {
        $count = app(ApprovalInbox::class)->pendingFor(auth()->user())->count();

        return $count === 0 ? null : (string) $count;
    }

    /** Dokumen milik modul yang mati tidak dapat dibuka. Hak lihat per dokumen ada di Policy. */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereIn('document_type', ApprovalDocumentType::enabled());
    }

    public static function infolist(Schema $schema): Schema
    {
        /** @var ApprovalRequest $request */
        $request = $schema->getRecord();
        $document = $request->approvable;

        if (! $document instanceof Approvable) {
            return $schema->components([Callout::make(__('Dokumen tidak ditemukan'))->warning()]);
        }

        return $schema->columns(1)->components([
            Section::make(__('Ringkasan'))->columns(['default' => 1, 'sm' => 2, 'lg' => 3])->schema([
                TextEntry::make('document_type')->label(__('Jenis'))->formatStateUsing(fn (ApprovalDocumentType $state): string => $state->label()),
                TextEntry::make('subject')->label(__('Dokumen')),
                Display::badgeEntry('status'),
                Display::moneyEntry('amount', __('Nominal'))->visible($request->document_type->hasAmount()),
                TextEntry::make('submitter.name')->label(__('Diajukan oleh')),
                TextEntry::make('rule')->label(__('Aturan'))->state((string) ($request->rule_snapshot['name'] ?? '-')),
                ...self::details($document),
            ]),
            ...self::lines($document),
            ApprovalSections::steps($document),
            ApprovalSections::timeline($document, ['approval']),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->whereIn('id', app(ApprovalInbox::class)->requestsVisibleTo(auth()->user())->select('id'))
                ->with(['division', 'submitter', 'currentStep.role', 'currentStep.user']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('subject')->label(__('Dokumen'))->searchable()->wrap()->extraCellAttributes(['style' => 'min-width: 16rem'])
                    ->description(fn (ApprovalRequest $record): string => $record->document_type->label()),
                TextColumn::make('division.name')->label(__('Divisi'))->placeholder('-'),
                Display::moneyColumn('amount', __('Nominal'))->sortable()
                    ->state(fn (ApprovalRequest $record): ?string => $record->document_type->hasAmount() ? $record->amount : null),
                TextColumn::make('submitter.name')->label(__('Diajukan oleh')),
                Display::badgeColumn('status')
                    ->description(fn (ApprovalRequest $record): ?string => $record->currentStep === null ? null : __('Tingkat :step: :approver', ['step' => $record->currentStep->sequence, 'approver' => $record->currentStep->approverLabel()])),
                TextColumn::make('currentStep.due_at')->label(__('Batas waktu'))->dateTime('d/m/Y H:i')->placeholder('-')
                    ->color(fn (ApprovalRequest $record): ?string => $record->currentStep?->isOverdue() ? 'danger' : null)
                    ->description(fn (ApprovalRequest $record): ?string => $record->currentStep?->isOverdue() ? __('Lewat batas waktu') : null),
            ])
            ->filters([
                SelectFilter::make('document_type')->label(__('Jenis dokumen'))->options(ApprovalDocumentType::options()),
                SelectFilter::make('status')->label(__('Status'))->options(ApprovalStatus::options()),
            ])
            // Query di atas sudah membatasi baris, sehingga hak lihat tidak diperiksa ulang per baris. Halaman detail tetap memeriksanya.
            ->recordUrl(fn (ApprovalRequest $record): string => self::getUrl('view', ['record' => $record]))
            ->recordActions([
                Action::make('open')->label(__('Periksa'))->icon(Heroicon::OutlinedEye)->color('gray')->url(fn (ApprovalRequest $record): string => self::getUrl('view', ['record' => $record])),
            ])
            ->emptyStateHeading(__('Tidak ada persetujuan'))
            ->emptyStateDescription(__('Dokumen yang menunggu keputusan Anda akan muncul di sini.'));
    }

    public static function getPages(): array
    {
        return ['index' => ListApprovals::route('/'), 'view' => ViewApproval::route('/{record}')];
    }

    /** @return list<TextEntry> */
    private static function details(Approvable $document): array
    {
        $entries = [];

        foreach ($document->approvalDetails() as $label => $value) {
            $entries[] = TextEntry::make('detail_'.count($entries))->label($label)->state($value);
        }

        return $entries;
    }

    /** @return list<Component> Isi dokumen, agar penyetuju tanpa izin modul tetap dapat menilai. */
    private static function lines(Approvable $document): array
    {
        $lines = $document->approvalLines();
        $sections = [];

        if ($lines !== []) {
            $sections[] = Section::make(__('Isi dokumen'))->schema([
                RepeatableEntry::make('lines')->label(__('Rincian'))->hiddenLabel()->state($lines)
                    ->table([TableColumn::make(__('Uraian')), TableColumn::make(__('Jumlah atau jadwal')), TableColumn::make(__('Nominal'))])
                    ->schema([TextEntry::make('description')->label(__('Uraian')), TextEntry::make('quantity')->label(__('Jumlah atau jadwal')), Display::moneyEntry('amount', __('Nominal'))]),
            ]);
        }

        $files = match (true) {
            $document instanceof ProvidesApprovalFiles => $document->approvalFiles(),
            $document instanceof PurchaseRequisition => $document->attachments->toBase(),
            default => collect(),
        };

        if ($files->isNotEmpty()) {
            $sections[] = Section::make(__('Lampiran'))->schema($files->map(
                fn (PrivateFile $file): TextEntry => TextEntry::make("file_{$file->id}")->hiddenLabel()->state($file->original_name)->url($file->url())->openUrlInNewTab()->color('primary'),
            )->values()->all());
        }

        return $sections;
    }
}
