<?php

namespace App\Domain\Sourcing;

use App\Domain\Sourcing\Enums\EnvelopeKind;
use App\Domain\Sourcing\Models\Bid;
use App\Domain\Sourcing\Models\BidEnvelope;
use App\Domain\Vendor\Models\VendorUser;
use App\Support\Files\PrivateFile;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;

/**
 * Satu-satunya kelas yang mendekripsi penawaran (PRD 4.6). Isinya hanya diberikan kepada vendor pemiliknya,
 * atau kepada siapa pun yang berhak setelah sampul dibuka resmi lewat EnvelopeOpener.
 *
 * @phpstan-type SealedContent array{items: list<array{id: int, unit_price: string, discount: string, note: string|null}>, delivery_days: int|null, valid_until: string|null, note: string|null, files: list<array{uuid: string, name: string, mime: string, kind?: string}>}
 */
class SealedBidReader
{
    /** @return SealedContent Gabungan semua sampul milik vendor ini */
    public function forVendor(VendorUser $account, Bid $bid): array
    {
        if (! $account->is_active || $bid->ownerVendorId() !== $account->vendor_id) {
            throw new AuthorizationException;
        }

        $content = ['items' => [], 'delivery_days' => null, 'valid_until' => null, 'note' => null, 'files' => []];

        foreach ($bid->envelopes()->get() as $envelope) {
            $part = $this->decrypt($envelope);
            $content = [
                'items' => [...$content['items'], ...$part['items']],
                'delivery_days' => $content['delivery_days'] ?? $part['delivery_days'], 'valid_until' => $content['valid_until'] ?? $part['valid_until'], 'note' => $content['note'] ?? $part['note'],
                'files' => [...$content['files'], ...array_map(fn (array $file): array => [...$file, 'kind' => $envelope->kind->value], $part['files'])],
            ];
        }

        return $content;
    }

    /** @return SealedContent */
    public function opened(BidEnvelope $envelope): array
    {
        $round = $envelope->bid()->firstOrFail()->round()->firstOrFail();

        if ($envelope->opened_at === null || now()->lt($round->deadline)) {
            throw new AuthorizationException(__('Penawaran masih tersegel.'));
        }

        // Pagar terakhir untuk dua sampul: harga tidak terbaca sebelum evaluasi teknis dikunci, walau pemanggilnya keliru.
        if ($envelope->kind === EnvelopeKind::Price && $round->package()->firstOrFail()->technical_locked_at === null) {
            throw new AuthorizationException(__('Sampul harga masih tersegel sampai evaluasi teknis dikunci.'));
        }

        return $this->decrypt($envelope);
    }

    /** @return array{name: string, mime: string, contents: string} */
    public function file(Authenticatable $actor, PrivateFile $file): array
    {
        $envelope = $file->owner;

        if (! $file->is_sealed || ! $envelope instanceof BidEnvelope || ($actor instanceof VendorUser && (! $actor->is_active || $envelope->ownerVendorId() !== $actor->vendor_id))) {
            throw new AuthorizationException;
        }

        $content = $actor instanceof VendorUser ? $this->decrypt($envelope) : $this->opened($envelope);
        $entry = collect($content['files'])->firstWhere('uuid', $file->uuid) ?? throw new AuthorizationException;

        return ['name' => $entry['name'], 'mime' => $entry['mime'], 'contents' => Crypt::decryptString((string) Storage::disk($file->disk)->get($file->path))];
    }

    /** @return SealedContent */
    private function decrypt(BidEnvelope $envelope): array
    {
        return json_decode(Crypt::decryptString($envelope->ciphertext), true, flags: JSON_THROW_ON_ERROR);
    }
}
