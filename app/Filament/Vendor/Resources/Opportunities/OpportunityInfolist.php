<?php

namespace App\Filament\Vendor\Resources\Opportunities;

use App\Domain\Evaluation\Enums\AwardMode;
use App\Domain\Evaluation\Enums\AwardStatus;
use App\Domain\Evaluation\Enums\EvaluationMethod;
use App\Domain\Evaluation\Models\Award;
use App\Domain\Evaluation\Models\AwardItem;
use App\Domain\Evaluation\Models\EvaluationCriterion;
use App\Domain\Sourcing\Enums\BidStatus;
use App\Domain\Sourcing\Enums\EnvelopeKind;
use App\Domain\Sourcing\Enums\RoundType;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Models\Bid;
use App\Domain\Sourcing\Models\SourcingItem;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Sourcing\SealedBidReader;
use App\Filament\Shared\Display;
use App\Filament\Vendor\VendorAccount;
use App\Support\Files\PrivateFile;
use App\Support\Money\Money;
use App\Support\Money\Quantity;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/** Tidak menampilkan peserta lain, jumlah peserta, evaluator, maupun nilai. */
final class OpportunityInfolist
{
    public static function configure(Schema $schema): Schema
    {
        /** @var SourcingPackage $package */
        $package = $schema->getRecord();
        $items = $package->items()->with('unit')->get();
        $files = $package->attachments()->get();

        return $schema->columns(1)->components([
            ...self::notices($package),
            Section::make(__('Ringkasan'))->columns(['default' => 1, 'sm' => 2, 'lg' => 3])->schema([
                TextEntry::make('number')->label(__('Nomor')),
                Display::badgeEntry('vendor_status')->state($package->vendorStatus()),
                TextEntry::make('submission_deadline')->label(__('Batas penawaran'))->dateTime('d/m/Y H:i'),
                TextEntry::make('title')->label(__('Judul'))->columnSpan(['sm' => 2]),
                TextEntry::make('award_mode')->label(__('Penetapan pemenang'))->formatStateUsing(fn (AwardMode $state): string => $state->label()),
                TextEntry::make('description')->label(__('Keterangan'))->placeholder('-')->columnSpanFull(),
                TextEntry::make('files')->label(__('Dokumen'))->placeholder(__('Tidak ada'))->html()->listWithLineBreaks()->columnSpanFull()
                    ->state($files->map(fn (PrivateFile $file): string => self::link($file->url(), $file->original_name))->all()),
            ]),
            ...($package->isTender() ? OpportunityTenderSections::details($package) : []),
            ...self::bid($package),
            Section::make(__('Item yang dibutuhkan'))->schema([
                RepeatableEntry::make('item_rows')->hiddenLabel()->state(fn () => $items)
                    ->table([TableColumn::make(__('Uraian')), TableColumn::make(__('Spesifikasi')), TableColumn::make(__('Jumlah'))])
                    ->schema([
                        TextEntry::make('description')->label(__('Uraian')), TextEntry::make('specification')->label(__('Spesifikasi'))->placeholder('-'),
                        TextEntry::make('quantity')->label(__('Jumlah'))->state(fn (SourcingItem $record): string => Quantity::format($record->quantity).' '.$record->unit?->name),
                    ]),
            ]),
            Section::make(__('Cara penilaian'))->collapsible()->columns(['default' => 1, 'sm' => 2])->schema([
                TextEntry::make('evaluation_method')->label(__('Metode'))->formatStateUsing(fn (EvaluationMethod $state): string => $state->label()),
                TextEntry::make('weights')->label(__('Bobot teknis / harga'))->state(Quantity::format($package->technical_weight).'% / '.Quantity::format($package->price_weight).'%'),
                TextEntry::make('criteria')->label(__('Kriteria'))->placeholder('-')->listWithLineBreaks()->columnSpanFull()
                    ->state($package->criteria()->get()->map(fn (EvaluationCriterion $criterion): string => $criterion->stage->label().': '.$criterion->name.($criterion->weight === null ? '' : ' ('.Quantity::format($criterion->weight).'%)'))->all()),
            ]),
        ]);
    }

    /** @return list<Component> Penawaran milik vendor ini, dibaca lewat SealedBidReader */
    private static function bid(SourcingPackage $package): array
    {
        $account = VendorAccount::current();
        $bids = Bid::query()->with(['round', 'submitter'])->whereIn('round_id', $package->rounds()->select('id'))
            ->whereRelation('participant', 'vendor_id', $account->vendor_id)->orderByDesc('round_id')->orderByDesc('version')->get();
        $latest = $bids->firstWhere('status', BidStatus::Submitted);

        if ($bids->isEmpty()) {
            return [];
        }

        $content = $latest === null ? null : app(SealedBidReader::class)->forVendor($account, $latest);
        $quantities = $package->items()->pluck('quantity', 'id');
        $names = $package->items()->pluck('description', 'id');
        $lines = array_map(fn (array $row): array => [
            'description' => $names[$row['id']] ?? '-', 'unit_price' => $row['unit_price'], 'discount' => $row['discount'], 'note' => $row['note'],
            'total' => Money::of($row['unit_price'])->multiply($quantities[$row['id']])->subtract(Money::of($row['discount']))->amount,
        ], $content['items'] ?? []);
        $total = array_reduce($lines, fn (Money $sum, array $line): Money => $sum->add(Money::of($line['total'])), Money::zero());

        return [Section::make(__('Penawaran Anda'))->columns(['default' => 1, 'sm' => 2, 'lg' => 4])->schema([
            ...($content === null ? [] : [
                Display::moneyEntry('bid_total', __('Total sebelum pajak'))->state($total->amount)->weight('bold'),
                TextEntry::make('bid_delivery')->label(__('Waktu kirim'))->state($content['delivery_days'] === null ? null : __(':days hari', ['days' => $content['delivery_days']]))->placeholder(__('Sesuai sampul teknis')),
                TextEntry::make('bid_valid')->label(__('Berlaku sampai'))->state($content['valid_until'])->date('d/m/Y', 'UTC'),
                TextEntry::make('bid_files')->label(__('Berkas'))->placeholder(__('Tidak ada'))->html()->listWithLineBreaks()
                    ->state(array_map(fn (array $file): string => self::link(route('files.download', $file['uuid']), $file['name'].match ($file['kind'] ?? null) {
                        EnvelopeKind::Technical->value => ' ('.__('sampul teknis').')',
                        EnvelopeKind::Price->value => ' ('.__('sampul harga').')',
                        default => '',
                    }), $content['files'])),
                TextEntry::make('bid_note')->label(__('Catatan'))->state($content['note'])->placeholder('-')->columnSpanFull(),
                RepeatableEntry::make('bid_lines')->hiddenLabel()->state($lines)->columnSpanFull()
                    ->table([TableColumn::make(__('Item')), TableColumn::make(__('Harga satuan')), TableColumn::make(__('Diskon')), TableColumn::make(__('Total')), TableColumn::make(__('Catatan'))])
                    ->schema([
                        TextEntry::make('description')->label(__('Item')), Display::moneyEntry('unit_price', __('Harga satuan')), Display::moneyEntry('discount', __('Diskon')),
                        Display::moneyEntry('total', __('Total')), TextEntry::make('note')->label(__('Catatan'))->placeholder('-'),
                    ]),
            ]),
            RepeatableEntry::make('bid_versions')->label(__('Riwayat pengiriman'))->state(fn () => $bids)->columnSpanFull()
                ->table([TableColumn::make(__('Putaran')), TableColumn::make(__('Versi')), TableColumn::make(__('Tanda terima')), TableColumn::make(__('Dikirim')), TableColumn::make(__('Oleh')), TableColumn::make(__('Status'))])
                ->schema([
                    TextEntry::make('round_label')->label(__('Putaran'))->state(fn (Bid $record): ?string => $record->round?->label()), TextEntry::make('version')->label(__('Versi')),
                    TextEntry::make('receipt_code')->label(__('Tanda terima')), TextEntry::make('submitted_at')->label(__('Dikirim'))->dateTime('d/m/Y H:i'),
                    TextEntry::make('submitter.name')->label(__('Oleh')), Display::badgeEntry('status'),
                ]),
        ])];
    }

    /** @return list<Callout> */
    private static function notices(SourcingPackage $package): array
    {
        $account = VendorAccount::current();
        $round = $package->currentRound()->first();

        $isDecided = in_array($package->status, $package->isTender() ? [SourcingStatus::Objection, SourcingStatus::Completed] : [SourcingStatus::Awarded], true);

        if ($isDecided) {
            $awards = $package->awards()->with('items.item')->where('status', AwardStatus::Approved)->where('vendor_id', $account->vendor_id)->get();
            $items = $awards->flatMap(fn (Award $award) => $award->items)->map(fn (AwardItem $line): string => (string) $line->item?->description)->implode(', ');

            return [$awards->isEmpty()
                ? Callout::make(__('Belum terpilih'))->info()->description(__('Terima kasih atas penawaran Anda.'))
                : Callout::make(__('Penawaran Anda terpilih'))->success()->description($package->status === SourcingStatus::Objection
                    ? __('Item: :items. PO dikirim setelah masa sanggah selesai.', ['items' => $items]) : __('Item: :items. PO akan dikirim lewat portal ini.', ['items' => $items]))];
        }

        if (in_array($package->status, [SourcingStatus::Failed, SourcingStatus::Cancelled], true)) {
            return [Callout::make(__(':type dihentikan', ['type' => $package->type->label()]))->warning()->description(__('Penawaran tidak diproses lebih lanjut.'))];
        }

        if ($package->status === SourcingStatus::Evaluation && $round?->type === RoundType::Negotiation && $round->isOpenForBids()
            && $round->participants()->where('vendor_id', $account->vendor_id)->exists()) {
            return [Callout::make(__('Anda diundang bernegosiasi'))->warning()->description(trim(__('Kirim harga baru sebelum batas waktu negosiasi. Tanpa harga baru, penawaran sebelumnya tetap berlaku.').' '.$round->note))];
        }

        $notice = $package->isTender() ? OpportunityTenderSections::notice($package) : null;

        if ($notice !== null) {
            return [$notice];
        }

        return $package->acceptsBids()
            ? [Callout::make(__('Penawaran tersegel'))->info()->description(($package->isTwoEnvelope() ? __('Sampul teknis dibuka sesuai jadwal pembukaan. Sampul harga baru dibuka bila Anda lulus evaluasi teknis.') : __('Harga dan berkas Anda baru dapat dibaca tim pengadaan setelah batas waktu lewat.')).' '.__('Sebelum batas waktu Anda dapat mengganti atau menariknya.'))]
            : [];
    }

    public static function link(string $url, string $label): string
    {
        return '<a class="text-primary-600 underline dark:text-primary-400" target="_blank" href="'.e($url).'">'.e($label).'</a>';
    }
}
