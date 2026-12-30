<?php

namespace App\Filament\Admin\Resources\Sourcing;

use App\Domain\Evaluation\Enums\AwardMode;
use App\Domain\Evaluation\Enums\EvaluationMethod;
use App\Domain\Evaluation\EvaluationProgress;
use App\Domain\Evaluation\Models\Award;
use App\Domain\Evaluation\Models\CommitteeMember;
use App\Domain\Evaluation\Models\EvaluationCriterion;
use App\Domain\Evaluation\Models\EvaluationScore;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Models\DeadlineExtension;
use App\Domain\Sourcing\Models\SourcingItem;
use App\Domain\Sourcing\Models\SourcingItemSource;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Sourcing\OfferComparison;
use App\Domain\Sourcing\PackageReadiness;
use App\Filament\Admin\Approvals\ApprovalSections;
use App\Filament\Admin\Resources\PurchaseOrders\PurchaseOrderResource;
use App\Filament\Admin\Resources\Tenders\TenderResource;
use App\Filament\Admin\Resources\Tenders\TenderSections;
use App\Filament\Shared\Display;
use App\Support\Money\Quantity;
use App\Support\Settings\Settings;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Gate;

final class PackageInfolist
{
    public static function configure(Schema $schema): Schema
    {
        /** @var SourcingPackage $package */
        $package = $schema->getRecord();

        return $schema->columns(1)->components([
            ...($package->isTender() && $package->status !== SourcingStatus::Draft ? TenderSections::notices($package) : self::notices($package)),
            self::summary($package),
            ...($package->isTender() ? TenderSections::details($package) : []),
            ...self::offers($package),
            ...self::awards($package),
            self::items($package),
            self::evaluation($package),
            ...self::scores($package),
            ApprovalSections::steps($package),
            ApprovalSections::timeline($package, ['sourcing', 'approval']),
        ]);
    }

    private static function summary(SourcingPackage $package): Section
    {
        $round = $package->currentRound()->first();
        $participants = $package->participants()->with('vendor')->get();
        $extensions = $package->extensions()->orderBy('id')->get();
        $time = fn (\DateTimeInterface $at): string => now()->setTimestamp($at->getTimestamp())->timezone(app(Settings::class)->timezone())->format('d/m/Y H:i');

        return Section::make(__('Ringkasan'))->columns(['default' => 1, 'sm' => 2, 'lg' => 4])->schema([
            TextEntry::make('number')->label(__('Nomor')),
            Display::badgeEntry('status'),
            TextEntry::make('submission_deadline')->label(__('Batas penawaran'))->dateTime('d/m/Y H:i')->placeholder(__('Belum diisi')),
            TextEntry::make('creator.name')->label(__('Petugas')),
            TextEntry::make('title')->label(__('Judul'))->columnSpan(['sm' => 2]),
            TextEntry::make('award_mode')->label(__('Penetapan pemenang'))->formatStateUsing(fn (AwardMode $state): string => $state->label()),
            // Sebelum pembukaan, hanya jumlahnya yang boleh terlihat (PRD 4.6).
            TextEntry::make('bid_count')->label($round === null ? __('Penawaran masuk') : __('Penawaran masuk (:round)', ['round' => $round->label()]))->state($round === null ? '-' : (string) $round->submittedCount()),
            TextEntry::make('description')->label(__('Keterangan untuk vendor'))->placeholder('-')->columnSpanFull(),
            TextEntry::make('participants')->visible(! $package->isTender())->label(__('Vendor diundang'))->state($participants->map(fn ($participant): string => (string) $participant->vendor?->name)->all())->placeholder(__('Belum ada'))->listWithLineBreaks()->columnSpan(['sm' => 2]),
            TextEntry::make('parent.number')->label(__('Ulang dari'))->visible($package->parent_package_id !== null)
                ->url($package->parent_package_id === null ? null : ($package->isTender() ? TenderResource::class : SourcingResource::class)::getUrl('view', ['record' => $package->parent_package_id])),
            TextEntry::make('close_reason')->label(__('Alasan dihentikan'))->visible($package->close_reason !== null),
            TextEntry::make('extensions')->label(__('Perpanjangan'))->visible($extensions->isNotEmpty())->listWithLineBreaks()->columnSpan(['sm' => 2])
                ->state($extensions->map(fn (DeadlineExtension $extension): string => __(':from menjadi :to: :reason', ['from' => $time($extension->old_deadline), 'to' => $time($extension->new_deadline), 'reason' => $extension->reason]))->all()),
        ]);
    }

    /** @return list<Component> */
    private static function offers(SourcingPackage $package): array
    {
        $comparison = app(OfferComparison::class)->build($package);

        return $comparison['offers'] === [] ? [] : [Section::make(__('Perbandingan penawaran'))->schema([
            View::make('filament.sourcing.comparison')->viewData([
                ...$comparison, 'isLocked' => $package->evaluation_locked_at !== null, 'isPerItem' => $package->award_mode === AwardMode::Item, 'isWeighted' => $package->evaluation_method === EvaluationMethod::Weighted,
            ]),
        ])];
    }

    /** @return list<Component> */
    private static function awards(SourcingPackage $package): array
    {
        $awards = $package->awards()->with(['vendor', 'items.item', 'purchaseOrders'])->orderByDesc('proposal')->orderBy('id')->get();

        return $awards->isEmpty() ? [] : [Section::make(__('Pemenang'))->schema([
            RepeatableEntry::make('award_rows')->hiddenLabel()->state(fn () => $awards)
                ->table([TableColumn::make(__('Vendor')), TableColumn::make(__('Item')), TableColumn::make(__('Nilai sebelum pajak')), TableColumn::make(__('Status')), TableColumn::make(__('Alasan')), TableColumn::make(__('PO'))])
                ->schema([
                    TextEntry::make('vendor.name')->label(__('Vendor')),
                    TextEntry::make('items_list')->label(__('Item'))->state(fn (Award $record): string => $record->items->map(fn ($line): string => (string) $line->item?->description)->implode(', ')),
                    Display::moneyEntry('total', __('Nilai sebelum pajak')),
                    Display::badgeEntry('status'),
                    TextEntry::make('reason_not_first')->label(__('Alasan'))->placeholder('-'),
                    TextEntry::make('orders')->label(__('PO'))->placeholder('-')->html()
                        ->state(fn (Award $record): string => $record->purchaseOrders->map(fn (PurchaseOrder $order): string => Gate::allows('view', $order)
                            ? '<a class="text-primary-600 underline" href="'.e(PurchaseOrderResource::getUrl('view', ['record' => $order])).'">'.e($order->number).'</a>' : e($order->number))->implode('<br>')),
                ]),
        ])];
    }

    private static function items(SourcingPackage $package): Section
    {
        $items = $package->items()->with(['unit', 'category', 'sources.requisitionItem.requisition.division'])->get();

        return Section::make(__('Item'))->collapsible()->schema([
            RepeatableEntry::make('item_rows')->hiddenLabel()->state(fn () => $items)
                ->table([TableColumn::make(__('Uraian')), TableColumn::make(__('Jumlah')), TableColumn::make(__('Kategori')), TableColumn::make(__('Asal PR'))])
                ->schema([
                    TextEntry::make('description')->label(__('Uraian'))->helperText(fn (SourcingItem $record): ?string => $record->specification),
                    TextEntry::make('quantity')->label(__('Jumlah'))->state(fn (SourcingItem $record): string => Quantity::format($record->quantity).' '.$record->unit?->name),
                    TextEntry::make('category.name')->label(__('Kategori')),
                    TextEntry::make('origin')->label(__('Asal PR'))->listWithLineBreaks()->state(fn (SourcingItem $record): array => $record->sources->map(fn (SourcingItemSource $source): string => __(':number (:division): :quantity', [
                        'number' => $source->requisitionItem?->requisition?->number, 'division' => $source->requisitionItem?->requisition?->division?->name, 'quantity' => Quantity::format($source->quantity),
                    ]))->all()),
                ]),
        ]);
    }

    private static function evaluation(SourcingPackage $package): Section
    {
        $criteria = $package->criteria()->get();
        $members = $package->members()->with('user')->get();

        return Section::make(__('Aturan evaluasi'))->collapsible()->columns(['default' => 1, 'sm' => 2, 'lg' => 4])->schema([
            TextEntry::make('evaluation_method')->label(__('Metode'))->formatStateUsing(fn (EvaluationMethod $state): string => $state->label()),
            TextEntry::make('weights')->label(__('Bobot teknis / harga'))->state(Quantity::format($package->technical_weight).'% / '.Quantity::format($package->price_weight).'%'),
            TextEntry::make('technical_minimum')->label(__('Nilai teknis minimum'))->formatStateUsing(fn (string $state): string => Quantity::format($state)),
            TextEntry::make('members')->label($package->isTender() ? __('Panitia') : __('Evaluator'))->placeholder(__('Belum ada'))->listWithLineBreaks()
                ->state($members->map(fn (CommitteeMember $member): string => $member->user?->name.($package->isTender() ? ' ('.$member->role->label().')' : '').': '.$member->declarationLabel())->all()),
            TextEntry::make('criteria')->label(__('Kriteria'))->placeholder(__('Belum ada'))->listWithLineBreaks()->columnSpanFull()
                ->state($criteria->map(fn (EvaluationCriterion $criterion): string => $criterion->stage->label().': '.$criterion->name.($criterion->weight === null ? '' : ' ('.Quantity::format($criterion->weight).'%)'))->all()),
        ]);
    }

    /** @return list<Component> Rincian nilai baru terbuka setelah evaluasi dikunci */
    private static function scores(SourcingPackage $package): array
    {
        if (! $package->isScoringLocked()) {
            return [];
        }

        $scores = EvaluationScore::query()->with(['criterion', 'participant.vendor', 'member.user'])->whereIn('member_id', $package->members()->select('id'))
            ->orderBy('participant_id')->orderBy('member_id')->orderBy('criterion_id')->get();

        return [Section::make(__('Rincian nilai evaluator'))->collapsible()->collapsed()->schema([
            RepeatableEntry::make('score_rows')->hiddenLabel()->state(fn () => $scores)
                ->table([TableColumn::make(__('Peserta')), TableColumn::make(__('Evaluator')), TableColumn::make(__('Kriteria')), TableColumn::make(__('Nilai')), TableColumn::make(__('Catatan'))])
                ->schema([
                    TextEntry::make('participant.vendor.name')->label(__('Peserta')),
                    TextEntry::make('member.user.name')->label(__('Evaluator')),
                    TextEntry::make('criterion.name')->label(__('Kriteria')),
                    TextEntry::make('value')->label(__('Nilai'))->state(fn (EvaluationScore $record): string => $record->score === null ? ($record->passed ? __('Lulus') : __('Gugur')) : Quantity::format($record->score)),
                    TextEntry::make('note')->label(__('Catatan'))->placeholder('-'),
                ]),
        ])];
    }

    /** @return list<Callout> */
    private static function notices(SourcingPackage $package): array
    {
        $round = $package->currentRound()->first();
        $isNegotiating = $package->status === SourcingStatus::Evaluation && $round !== null && $round->opened_at === null;

        if ($package->status === SourcingStatus::Draft) {
            $problems = app(PackageReadiness::class)->problems($package);

            return [$problems === []
                ? Callout::make(__('Siap dipublikasikan'))->success()->description(__('Vendor diundang lewat email dan portal. Isi, bobot, dan kriteria terkunci setelahnya.'))
                : Callout::make(__('Belum dapat dipublikasikan'))->info()->description(implode(' ', $problems))];
        }

        return array_values(array_filter([
            $package->status === SourcingStatus::Published && $package->acceptsBids() ? Callout::make(__('Penawaran masih tersegel'))->info()->description(__('Isi dan pengirim penawaran baru terlihat setelah batas waktu lewat dan penawaran dibuka.')) : null,
            $package->status === SourcingStatus::Closed || ($package->status === SourcingStatus::Published && ! $package->acceptsBids())
                ? Callout::make(__('Siap dibuka'))->warning()->description(__('Batas waktu sudah lewat dengan :count penawaran masuk.', ['count' => $round?->submittedCount() ?? 0])) : null,
            $isNegotiating ? Callout::make(__('Negosiasi berjalan'))->info()->description($round->isOpenForBids() ? __('Harga baru tersegel sampai batas waktu negosiasi.') : __('Batas waktu negosiasi sudah lewat. Buka penawarannya untuk memperbarui peringkat.')) : null,
            $package->status === SourcingStatus::Evaluation && $package->evaluation_locked_at === null ? self::progress($package) : null,
            $package->status === SourcingStatus::Evaluation && $package->evaluation_locked_at !== null && ! $isNegotiating
                ? Callout::make(__('Hasil evaluasi terkunci'))->success()->description(__('Usulkan pemenang, atau mulai negosiasi harga dengan peserta yang lulus.')) : null,
        ]));
    }

    public static function progress(SourcingPackage $package): Callout
    {
        $problems = app(EvaluationProgress::class)->problems($package);

        return $problems === []
            ? Callout::make(__('Penilaian lengkap'))->success()->description($package->isTwoEnvelope() ? __('Kunci evaluasi teknis agar sampul harga dapat dibuka.') : __('Kunci hasil evaluasi untuk melihat peringkat.'))
            : Callout::make(__('Penilaian belum lengkap'))->info()->description(implode(' ', $problems));
    }
}
