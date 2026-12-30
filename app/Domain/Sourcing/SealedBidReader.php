<?php

namespace App\Domain\Sourcing;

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
 * atau kepada siapa pun yang berhak setelah sampul dibuka resmi lewat OpenBids.
 *
 * @phpstan-type SealedContent array{items: list<array{id: int, unit_price: string, discount: string, note: string|null}>, delivery_days: int|null, valid_until: string|null, note: string|null, files: list<array{uuid: string, name: string, mime: string}>}
 */
class SealedBidReader
{
    /** @return SealedContent */
    public function forVendor(VendorUser $account, Bid $bid): array
    {
        if (! $account->is_active || $bid->ownerVendorId() !== $account->vendor_id) {
            throw new AuthorizationException;
        }

        return $this->decrypt($bid->envelope()->firstOrFail());
    }

    /** @return SealedContent */
    public function opened(BidEnvelope $envelope): array
    {
        $round = $envelope->bid()->firstOrFail()->round()->firstOrFail();

        if ($envelope->opened_at === null || now()->lt($round->deadline)) {
            throw new AuthorizationException(__('Penawaran masih tersegel.'));
        }

        return $this->decrypt($envelope);
    }

    /** @return array{name: string, mime: string, contents: string} */
    public function file(Authenticatable $actor, PrivateFile $file): array
    {
        $bid = $file->owner;

        if (! $file->is_sealed || ! $bid instanceof Bid) {
            throw new AuthorizationException;
        }

        $content = $actor instanceof VendorUser ? $this->forVendor($actor, $bid) : $this->opened($bid->envelope()->firstOrFail());
        $entry = collect($content['files'])->firstWhere('uuid', $file->uuid) ?? throw new AuthorizationException;

        return ['name' => $entry['name'], 'mime' => $entry['mime'], 'contents' => Crypt::decryptString((string) Storage::disk($file->disk)->get($file->path))];
    }

    /** @return SealedContent */
    private function decrypt(BidEnvelope $envelope): array
    {
        return json_decode(Crypt::decryptString($envelope->ciphertext), true, flags: JSON_THROW_ON_ERROR);
    }
}
