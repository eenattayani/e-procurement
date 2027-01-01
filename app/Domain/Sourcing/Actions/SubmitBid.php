<?php

namespace App\Domain\Sourcing\Actions;

use App\Domain\Evaluation\Enums\AwardMode;
use App\Domain\Sourcing\Enums\BidStatus;
use App\Domain\Sourcing\Enums\EnvelopeKind;
use App\Domain\Sourcing\Enums\RoundType;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\LatestOffers;
use App\Domain\Sourcing\Models\Bid;
use App\Domain\Sourcing\Models\BidItemPrice;
use App\Domain\Sourcing\Models\SourcingItem;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Sourcing\Models\SourcingParticipant;
use App\Domain\Sourcing\SealedBidReader;
use App\Domain\Sourcing\SealedBidWriter;
use App\Domain\Sourcing\SourcingNotifier;
use App\Domain\Vendor\Enums\VendorStatus;
use App\Domain\Vendor\Models\VendorUser;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Money\Money;
use App\Support\Settings\Settings;
use App\Support\Templates\TemplateCode;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Mengirim penawaran tersegel. Pengiriman berikutnya sebelum batas waktu menjadi versi baru.
 *
 * Tidak menulis audit: catatan per pengirim akan membocorkan siapa yang sudah menawar (K-14). Riwayatnya dicatat OpenBids.
 */
class SubmitBid extends SourcingAction
{
    private const int MAX_FILES = 10;

    public function __construct(
        private readonly SealedBidWriter $writer,
        private readonly SealedBidReader $reader,
        private readonly LatestOffers $offers,
        private readonly SourcingNotifier $notifier,
        private readonly Settings $settings,
    ) {}

    /** @param array<string, mixed> $data */
    public function execute(VendorUser $actor, SourcingPackage $package, array $data): Bid
    {
        $this->authorize($actor, 'bid', $package);
        $validated = $this->validate($data);

        return $this->transact($actor, function () use ($actor, $package, $validated): Bid {
            $package = $this->lock($package, SourcingStatus::Published, SourcingStatus::Evaluation);
            $round = $this->lockCurrentRound($package);
            $participant = $round->participants()->where('vendor_id', $actor->vendor_id)->first()
                ?? throw new BusinessRuleException(__('Perusahaan Anda tidak termasuk peserta putaran ini.'));

            if (! $round->isOpenForBids()) {
                throw new BusinessRuleException(__('Batas waktu penawaran sudah lewat. Penawaran tidak dapat diterima.'));
            }

            if ($actor->vendor?->status !== VendorStatus::Active) {
                throw new BusinessRuleException(__('Status vendor Anda tidak aktif. Hubungi tim pengadaan.'));
            }

            $items = $this->items($package, $validated['items']);

            if ($round->type === RoundType::Negotiation) {
                $this->ensureNotHigher($package, $participant, $items);
            }

            $previous = $round->bids()->where('participant_id', $participant->id)->orderByDesc('version')->first();
            // Isian berkas teknis hanya ada pada dua sampul. Putaran negosiasi hanya memuat harga.
            $kinds = match (true) {
                ! $package->isTwoEnvelope() => ['files' => EnvelopeKind::Single],
                $round->type === RoundType::Negotiation => ['files' => EnvelopeKind::Price],
                default => ['technical_files' => EnvelopeKind::Technical, 'files' => EnvelopeKind::Price],
            };
            $files = [];

            // Sampul harga pada negosiasi tidak memuat ketentuan, karena waktu kirim sudah dinilai di sampul teknis.
            if (! isset($validated['delivery_days']) && $kinds !== ['files' => EnvelopeKind::Price]) {
                throw ValidationException::withMessages(['delivery_days' => __('Isi waktu penyerahan.')]);
            }

            foreach (array_keys($kinds) as $field) {
                $files[$field] = [array_values($validated[$field] ?? []), $this->keptFiles($actor, $previous, $validated["keep_{$field}"] ?? [], $kinds[$field])];

                if (count($files[$field][0]) + count($files[$field][1]) > self::MAX_FILES) {
                    throw new BusinessRuleException(__('Paling banyak :max berkas per sampul.', ['max' => self::MAX_FILES]));
                }
            }

            if (! isset($kinds['technical_files']) && ($validated['technical_files'] ?? []) !== []) {
                throw new BusinessRuleException(__('Putaran ini tidak memakai sampul teknis.'));
            }

            if ($previous?->status === BidStatus::Submitted) {
                $previous->forceFill(['status' => BidStatus::Superseded])->save();
            }

            $bid = (new Bid)->forceFill([
                'round_id' => $round->id, 'participant_id' => $participant->id, 'version' => ($previous->version ?? 0) + 1, 'status' => BidStatus::Submitted,
                'receipt_code' => 'TT-'.Str::upper(Str::random(12)), 'submitted_by' => $actor->id, 'submitted_at' => now(), 'ip_address' => app()->runningInConsole() ? null : request()->ip(),
            ]);
            $bid->save();

            $terms = ['delivery_days' => isset($validated['delivery_days']) ? (int) $validated['delivery_days'] : null, 'note' => $validated['note'] ?? null];
            $prices = [
                'items' => $items->map(fn (array $row): array => ['id' => $row['item']->id, 'unit_price' => $row['unit_price']->amount, 'discount' => $row['discount']->amount, 'note' => $row['note']])->values()->all(),
                'valid_until' => $validated['valid_until'] ?? null,
            ];

            foreach ($kinds as $field => $kind) {
                $this->writer->seal($bid, $actor, $kind, match ($kind) {
                    EnvelopeKind::Technical => ['items' => [], 'valid_until' => null, ...$terms],
                    EnvelopeKind::Price => [...$prices, ...(isset($kinds['technical_files']) ? ['delivery_days' => null, 'note' => null] : $terms)],
                    EnvelopeKind::Single => [...$prices, ...$terms],
                }, ...$files[$field]);
            }

            $this->notifier->participant($package, $participant, TemplateCode::BidReceived, ['kode' => $bid->receipt_code, 'versi' => (string) $bid->version, 'waktu' => $this->notifier->time($bid->submitted_at)]);

            return $bid;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validate(array $data): array
    {
        return Validator::make($data, [
            'items' => ['required', 'array', 'max:200'],
            'items.*.id' => ['required', 'integer', 'distinct'],
            'items.*.unit_price' => ['nullable', 'numeric', 'decimal:0,2', 'gt:0', 'max:99999999999999'],
            'items.*.discount' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999999999'],
            'items.*.note' => ['nullable', 'string', 'max:500'],
            'delivery_days' => ['nullable', 'integer', 'between:0,3650'],
            'valid_until' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.now($this->settings->timezone())->toDateString()],
            'note' => ['nullable', 'string', 'max:5000'],
            'files' => ['nullable', 'array'],
            'files.*' => ['file'],
            'keep_files' => ['nullable', 'array'],
            'keep_files.*' => ['uuid'],
            'technical_files' => ['nullable', 'array'],
            'technical_files.*' => ['file'],
            'keep_technical_files' => ['nullable', 'array'],
            'keep_technical_files.*' => ['uuid'],
        ], attributes: [
            'items' => __('Harga'), 'items.*.unit_price' => __('Harga satuan'), 'items.*.discount' => __('Diskon'), 'items.*.note' => __('Catatan item'),
            'delivery_days' => __('Waktu penyerahan'), 'valid_until' => __('Berlaku sampai'), 'note' => __('Catatan'), 'files' => __('Berkas'), 'technical_files' => __('Berkas teknis'),
        ])->validate();
    }

    /**
     * @param  array<array-key, array<string, mixed>>  $rows
     * @return Collection<int, array{item: SourcingItem, unit_price: Money, discount: Money, total: Money, note: string|null}>
     */
    private function items(SourcingPackage $package, array $rows): Collection
    {
        $items = $package->items()->get()->keyBy('id');
        $errors = [];
        $result = collect();

        foreach ($rows as $index => $row) {
            $item = $items->pull((int) $row['id']);

            if ($item === null) {
                throw new BusinessRuleException(__('Ada item yang bukan bagian dari paket ini.'));
            }

            if (blank($row['unit_price'] ?? null)) {
                $items->put($item->id, $item);

                continue;
            }

            $price = Money::of((string) $row['unit_price']);
            $discount = Money::of((string) (($row['discount'] ?? null) ?: '0'));
            $gross = $price->multiply($item->quantity);
            $total = $gross->subtract($discount);

            if ($total->compare(Money::zero()) <= 0) {
                $errors["items.{$index}.discount"] = __('Diskon harus lebih kecil dari jumlah harga.');
            }

            $result->push(['item' => $item, 'unit_price' => $price, 'discount' => $discount, 'total' => $total, 'note' => $row['note'] ?? null]);
        }

        // Pada penetapan per item, vendor boleh menawar sebagian item saja.
        if ($items->isNotEmpty() && ($package->award_mode === AwardMode::Package || $result->isEmpty())) {
            foreach ($rows as $index => $row) {
                if ($items->has((int) $row['id'])) {
                    $errors["items.{$index}.unit_price"] = __('Isi harga untuk semua item.');
                }
            }

            $errors = $errors ?: ['items' => __('Isi harga untuk semua item.')];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $result;
    }

    /** @param Collection<int, array{item: SourcingItem, unit_price: Money, discount: Money, total: Money, note: string|null}> $items */
    private function ensureNotHigher(SourcingPackage $package, SourcingParticipant $participant, Collection $items): void
    {
        $before = $this->offers->prices($package)[$participant->id] ?? [];
        $sum = fn (Money $total, Money $amount): Money => $total->add($amount);

        if ($package->award_mode === AwardMode::Package) {
            $old = array_reduce($before, fn (Money $total, BidItemPrice $price): Money => $sum($total, Money::of($price->total)), Money::zero());
            $isHigher = $items->reduce(fn (Money $total, array $row): Money => $sum($total, $row['total']), Money::zero())->compare($old) > 0;
        } else {
            $isHigher = $items->contains(fn (array $row): bool => ! isset($before[$row['item']->id]) || $row['total']->compare(Money::of($before[$row['item']->id]->total)) > 0);
        }

        if ($isHigher) {
            throw new BusinessRuleException(__('Harga negosiasi tidak boleh lebih tinggi dari penawaran Anda sebelumnya.'));
        }
    }

    /**
     * @param  list<string>  $uuids
     * @return list<array{uuid: string, name: string, mime: string}>
     */
    private function keptFiles(VendorUser $actor, ?Bid $previous, array $uuids, EnvelopeKind $kind): array
    {
        if ($previous === null || $uuids === []) {
            return [];
        }

        return array_values(array_filter($this->reader->forVendor($actor, $previous)['files'], fn (array $file): bool => ($file['kind'] ?? null) === $kind->value && in_array($file['uuid'], $uuids, true)));
    }
}
