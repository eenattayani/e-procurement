<?php

namespace App\Domain\Sourcing;

use App\Domain\Sourcing\Enums\EnvelopeKind;
use App\Domain\Sourcing\Models\Bid;
use App\Domain\Sourcing\Models\BidEnvelope;
use App\Domain\Vendor\Models\VendorUser;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Files\PrivateFile;
use App\Support\Files\StorePrivateFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Menyegel harga, jawaban, dan berkas penawaran. Tidak ada bagian isi yang disimpan atau diaudit dalam bentuk terbaca.
 */
class SealedBidWriter
{
    public const string SEALED_NAME = 'dokumen-tersegel';

    public function __construct(private readonly StorePrivateFile $storeFile) {}

    /**
     * @param  array{items: list<array<string, mixed>>, delivery_days: int|null, valid_until: string|null, note: string|null}  $content
     * @param  list<UploadedFile>  $uploads
     * @param  list<array{uuid: string, name: string, mime: string}>  $kept  Berkas dari versi sebelumnya milik peserta yang sama
     */
    public function seal(Bid $bid, VendorUser $actor, EnvelopeKind $kind, array $content, array $uploads, array $kept = []): BidEnvelope
    {
        $files = [
            ...array_map(fn (array $file): array => $this->copy($actor, $file), $kept),
            ...array_map(fn (UploadedFile $file): array => $this->store($actor, $file), $uploads),
        ];

        $ciphertext = Crypt::encryptString(json_encode([...$content, 'files' => $files], JSON_THROW_ON_ERROR));
        $envelope = (new BidEnvelope)->forceFill([
            'bid_id' => $bid->id, 'kind' => $kind, 'ciphertext' => $ciphertext, 'ciphertext_sha256' => hash('sha256', $ciphertext),
        ]);
        $envelope->save();
        PrivateFile::query()->whereIn('uuid', array_column($files, 'uuid'))->update(['owner_type' => $envelope->getMorphClass(), 'owner_id' => $envelope->id]);

        return $envelope;
    }

    /** @return array{uuid: string, name: string, mime: string} */
    private function store(VendorUser $actor, UploadedFile $file): array
    {
        [$name, $mime] = $this->storeFile->inspect($file);
        $contents = file_get_contents($file->getRealPath());

        if ($contents === false) {
            throw new RuntimeException('Berkas gagal dibaca.');
        }

        return $this->put($actor, Crypt::encryptString($contents), $name, $mime);
    }

    /**
     * @param  array{uuid: string, name: string, mime: string}  $file
     * @return array{uuid: string, name: string, mime: string}
     */
    private function copy(VendorUser $actor, array $file): array
    {
        $source = PrivateFile::query()->where('uuid', $file['uuid'])->firstOrFail();
        $contents = Storage::disk($source->disk)->get($source->path) ?? throw new BusinessRuleException(__('Berkas penawaran sebelumnya tidak ditemukan. Unggah ulang.'));

        return $this->put($actor, $contents, $file['name'], $file['mime']);
    }

    /**
     * Nama, jenis, dan ukuran asli hanya ada di dalam sampul. Pemiliknya diisi setelah sampul tersimpan.
     *
     * @return array{uuid: string, name: string, mime: string}
     */
    private function put(VendorUser $actor, string $ciphertext, string $name, string $mime): array
    {
        $uuid = (string) Str::uuid();
        $path = 'bid/'.now()->format('Y/m')."/{$uuid}.sealed";

        if (! Storage::disk('private')->put($path, $ciphertext)) {
            throw new RuntimeException('Berkas gagal disimpan.');
        }

        DB::afterRollBack(fn () => Storage::disk('private')->delete($path));

        $record = (new PrivateFile)->forceFill([
            'uuid' => $uuid, 'disk' => 'private', 'path' => $path, 'original_name' => self::SEALED_NAME, 'mime' => 'application/octet-stream',
            'size' => strlen($ciphertext), 'sha256' => hash('sha256', $ciphertext), 'collection' => 'bid', 'is_sealed' => true,
        ]);
        $record->uploader()->associate($actor);
        $record->save();

        return ['uuid' => $uuid, 'name' => $name, 'mime' => $mime];
    }
}
