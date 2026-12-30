<?php

namespace App\Filament\Vendor\Resources\Opportunities\Pages;

use App\Domain\Evaluation\Enums\AwardMode;
use App\Domain\Sourcing\Actions\SubmitBid;
use App\Domain\Sourcing\Enums\EnvelopeKind;
use App\Domain\Sourcing\Enums\RoundType;
use App\Domain\Sourcing\Models\Bid;
use App\Domain\Sourcing\Models\SourcingItem;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Sourcing\Models\SourcingRound;
use App\Domain\Sourcing\SealedBidReader;
use App\Filament\Concerns\RunsActions;
use App\Filament\Shared\Fields\MoneyInput;
use App\Filament\Shared\Vendors\VendorForm;
use App\Filament\Vendor\Resources\Opportunities\OpportunityResource;
use App\Filament\Vendor\VendorAccount;
use App\Support\Money\Money;
use App\Support\Money\Quantity;
use App\Support\Settings\Settings;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * Mengisi penawaran putaran yang sedang berjalan. Isian awal berasal dari penawaran terakhir vendor sendiri.
 *
 * @property-read Schema $form
 */
class PrepareBid extends Page
{
    use InteractsWithRecord, RunsActions;

    protected static string $resource = OpportunityResource::class;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        abort_unless(Gate::allows('bid', $this->package()), 403);

        if (! ViewOpportunity::isBiddable($this->package())) {
            Notification::make()->warning()->title(__('Batas waktu penawaran sudah lewat.'))->send();
            $this->redirect(OpportunityResource::getUrl('view', ['record' => $this->package()]));
        }

        $this->form->fill($this->initial());
    }

    public function getTitle(): string|Htmlable
    {
        return __('Penawaran :number', ['number' => $this->package()->number]);
    }

    public function getSubheading(): string
    {
        return __('Batas waktu :time (:timezone). Isinya tersegel sampai batas waktu lewat.', [
            'time' => $this->round()->deadline->timezone(app(Settings::class)->timezone())->format('d/m/Y H:i'), 'timezone' => app(Settings::class)->timezone(),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])->livewireSubmitHandler('submit')->footer([
                Actions::make([
                    Action::make('submit')->label(__('Kirim penawaran'))->submit('submit'),
                    Action::make('back')->label(__('Batal'))->color('gray')->url(OpportunityResource::getUrl('view', ['record' => $this->package()])),
                ]),
            ]),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $items = $this->package()->items()->with('unit')->get();
        $isTwo = $this->package()->isTwoEnvelope();
        // Negosiasi pada dua sampul hanya mengganti harga.
        $isPriceOnly = $isTwo && $this->round()->type === RoundType::Negotiation;
        $isPartial = $this->package()->award_mode === AwardMode::Item;

        $terms = [
            TextInput::make('delivery_days')->label(__('Waktu kirim (hari sejak PO)'))->required()->integer()->minValue(0)->maxValue(3650),
            Textarea::make('note')->label(__('Penjelasan teknis dan catatan'))->rows(4)->maxLength(5000)->columnSpanFull(),
        ];
        $validity = DatePicker::make('valid_until')->label(__('Berlaku sampai'))->required();

        return $schema->statePath('data')->columns(1)->components([
            ...($isTwo && ! $isPriceOnly ? [Section::make(__('Sampul teknis'))->columns(2)
                ->description(__('Dibuka lebih dulu. Jangan menulis harga di sampul ini atau di berkasnya.'))->schema([...$terms, ...$this->fileFields('technical_files', __('Berkas teknis'), EnvelopeKind::Technical)])] : []),
            Section::make($isTwo ? __('Sampul harga') : __('Harga'))
                ->description(($isPartial ? __('Kosongkan harga item yang tidak Anda tawarkan.') : __('Isi harga untuk semua item.')).' '.__('Harga sebelum pajak.')
                    .($this->round()->type === RoundType::Negotiation ? ' '.__('Harga tidak boleh lebih tinggi dari penawaran Anda sebelumnya.') : ''))
                ->schema([
                    ...$items->map(fn (SourcingItem $item): Grid => $this->itemFields($item))->values()->all(),
                    TextEntry::make('total')->label(__('Total penawaran'))->weight('bold')->state(fn (Get $get): string => $this->total((array) $get('items'), $items->pluck('quantity', 'id')->all())->format()),
                ]),
            $isTwo
                ? Section::make(__('Masa berlaku dan berkas harga'))->columns(2)->schema([$validity, ...$this->fileFields('files', __('Berkas harga'), EnvelopeKind::Price)])
                : Section::make(__('Ketentuan'))->columns(2)->schema([$terms[0], $validity, $terms[1], ...$this->fileFields('files', __('Berkas penawaran'), EnvelopeKind::Single)]),
        ]);
    }

    /** @return list<Field> */
    private function fileFields(string $name, string $label, EnvelopeKind $kind): array
    {
        $files = $this->currentFiles($kind);

        return [
            ...($files === [] ? [] : [CheckboxList::make("keep_{$name}")->label(__('Berkas dari versi sebelumnya yang tetap dipakai'))->options($files)->columnSpanFull()]),
            VendorForm::upload($label)->name($name)->statePath($name)->multiple()->maxFiles(10)->required(false),
        ];
    }

    public function submit(): void
    {
        $state = $this->form->getState();
        $items = [];

        // Kunci tetap ID item, sehingga pesan galat Action jatuh ke isian yang tepat.
        foreach ((array) ($state['items'] ?? []) as $id => $row) {
            $items[$id] = [...(array) $row, 'id' => $id];
        }

        try {
            $bid = self::runAction(fn (): Bid => app(SubmitBid::class)->execute(VendorAccount::current(), $this->package(), [...$state, 'items' => $items]));
        } catch (Halt) {
            return;
        }

        // Berkas sementara masih terbaca, jadi tidak dibiarkan menunggu pembersihan berkala.
        foreach ([...(array) ($state['files'] ?? []), ...(array) ($state['technical_files'] ?? [])] as $file) {
            if ($file instanceof TemporaryUploadedFile) {
                $file->delete();
            }
        }

        Notification::make()->success()->title(__('Penawaran diterima'))->body(__('Tanda terima :code, versi :version.', ['code' => $bid->receipt_code, 'version' => $bid->version]))->persistent()->send();
        $this->redirect(OpportunityResource::getUrl('view', ['record' => $this->package()]));
    }

    private function itemFields(SourcingItem $item): Grid
    {
        return Grid::make(['default' => 1, 'md' => 6])->statePath("items.{$item->id}")->schema([
            TextEntry::make('description')->label(__('Item'))->state($item->description)->helperText(trim(Quantity::format($item->quantity).' '.$item->unit?->name.'. '.$item->specification))->columnSpan(['md' => 2]),
            MoneyInput::make('unit_price')->label(__('Harga satuan'))->live(onBlur: true)->columnSpan(['md' => 2]),
            MoneyInput::make('discount')->label(__('Diskon item'))->live(onBlur: true)->columnSpan(['md' => 2]),
            TextInput::make('note')->label(__('Catatan item'))->maxLength(500)->columnSpanFull(),
        ]);
    }

    /** @return array<string, mixed> */
    private function initial(): array
    {
        $latest = $this->ownBids()->first();
        $content = $latest === null ? null : app(SealedBidReader::class)->forVendor(VendorAccount::current(), $latest);
        $rows = collect($content['items'] ?? [])->keyBy('id');
        $items = [];

        foreach ($this->package()->items()->pluck('id') as $id) {
            $items[$id] = ['unit_price' => $rows[$id]['unit_price'] ?? null, 'discount' => $rows[$id]['discount'] ?? '0', 'note' => $rows[$id]['note'] ?? null];
        }

        return [
            'items' => $items, 'delivery_days' => $content['delivery_days'] ?? null, 'valid_until' => $content['valid_until'] ?? null, 'note' => $content['note'] ?? null,
            'keep_files' => [...array_keys($this->currentFiles(EnvelopeKind::Single)), ...array_keys($this->currentFiles(EnvelopeKind::Price))], 'files' => [],
            'keep_technical_files' => array_keys($this->currentFiles(EnvelopeKind::Technical)), 'technical_files' => [],
        ];
    }

    /** @return array<string, string> Berkas versi terakhir di putaran ini */
    private function currentFiles(EnvelopeKind $kind): array
    {
        return once(function () use ($kind): array {
            $bid = $this->ownBids()->firstWhere('round_id', $this->round()->id);

            return $bid === null ? [] : array_column(array_filter(app(SealedBidReader::class)->forVendor(VendorAccount::current(), $bid)['files'], fn (array $file): bool => ($file['kind'] ?? null) === $kind->value), 'name', 'uuid');
        });
    }

    /** @return Collection<int, Bid> Terbaru lebih dulu */
    private function ownBids(): Collection
    {
        return once(fn () => Bid::query()->whereIn('round_id', $this->package()->rounds()->select('id'))->whereRelation('participant', 'vendor_id', VendorAccount::current()->vendor_id)
            ->orderByDesc('round_id')->orderByDesc('version')->get()->toBase());
    }

    /**
     * @param  array<mixed>  $rows  Isian yang belum tentu sah
     * @param  array<int, string>  $quantities
     */
    private function total(array $rows, array $quantities): Money
    {
        $sum = Money::zero();

        foreach ($quantities as $id => $quantity) {
            $row = is_array($rows[$id] ?? null) ? $rows[$id] : [];
            [$price, $discount] = [MoneyInput::parse($row['unit_price'] ?? null), MoneyInput::parse($row['discount'] ?? null) ?? '0'];
            $isValid = fn (?string $amount): bool => preg_match('/^\d{1,12}(\.\d{1,2})?$/', (string) $amount) === 1;

            if ($isValid($price) && $isValid($discount)) {
                $sum = $sum->add(Money::of((string) $price)->multiply($quantity))->subtract(Money::of($discount));
            }
        }

        return $sum;
    }

    private function round(): SourcingRound
    {
        return once(fn (): SourcingRound => $this->package()->currentRound()->firstOrFail());
    }

    private function package(): SourcingPackage
    {
        /** @var SourcingPackage */
        return $this->getRecord();
    }
}
