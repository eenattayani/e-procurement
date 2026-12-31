<?php

namespace App\Support\Files;

use App\Support\Actions\Action;
use App\Support\Audit\Audit;
use App\Support\Settings\Settings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\File;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** Otorisasi dilakukan Action pemanggil terhadap dokumen pemilik berkas. */
class StorePrivateFile extends Action
{
    public function __construct(private readonly FileInspector $inspector, private readonly Settings $settings) {}

    /** @param list<FileType>|null $allowed Null berarti semua jenis yang didukung. */
    public function execute(Model $actor, UploadedFile $file, string $collection, ?Model $owner = null, ?array $allowed = null): PrivateFile
    {
        $allowed ??= FileType::cases();
        $type = $this->validate($file, $allowed);

        return $this->transact($actor, function () use ($actor, $file, $collection, $owner, $type): PrivateFile {
            $uuid = (string) Str::uuid();
            $directory = $collection.'/'.now()->format('Y/m');
            $hash = hash_file('sha256', $file->getRealPath());
            $path = Storage::disk('private')->putFileAs($directory, $file, $uuid.'.'.$type->value);

            if ($path === false || $hash === false) {
                throw new RuntimeException('Berkas gagal disimpan.');
            }

            DB::afterRollBack(fn () => Storage::disk('private')->delete($path));

            $record = new PrivateFile([
                'uuid' => $uuid,
                'disk' => 'private',
                'path' => $path,
                'original_name' => $this->safeName($file->getClientOriginalName(), $type),
                'mime' => $type->mime(),
                'size' => $file->getSize(),
                'sha256' => $hash,
                'collection' => $collection,
            ]);
            $record->owner()->associate($owner);
            $record->uploader()->associate($actor);
            $record->save();

            Audit::record('file.uploaded', $record, new: ['original_name' => $record->original_name, 'sha256' => $hash, 'size' => $record->size]);

            return $record;
        });
    }

    /** Menyimpan PDF yang dibuat sistem, misalnya berita acara. */
    public function generated(Model $actor, string $contents, string $name, string $collection, Model $owner): PrivateFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'pdf');

        try {
            if (file_put_contents($path, $contents) === false) {
                throw new RuntimeException('Berkas sementara gagal ditulis.');
            }

            return $this->generatedFile($actor, $path, $name, $collection, $owner, FileType::Pdf);
        } finally {
            @unlink($path);
        }
    }

    /** Menyimpan berkas sementara buatan sistem tanpa memuat isinya ke memori. Pemanggil yang menghapus berkas asalnya. */
    public function generatedFile(Model $actor, string $source, string $name, string $collection, Model $owner, FileType $type): PrivateFile
    {
        return $this->transact($actor, function () use ($actor, $source, $name, $collection, $owner, $type): PrivateFile {
            $uuid = (string) Str::uuid();
            $path = Storage::disk('private')->putFileAs($collection.'/'.now()->format('Y/m'), new File($source), "{$uuid}.{$type->value}");

            if ($path === false) {
                throw new RuntimeException('Berkas gagal disimpan.');
            }

            DB::afterRollBack(fn () => Storage::disk('private')->delete($path));
            $record = new PrivateFile([
                'uuid' => $uuid, 'disk' => 'private', 'path' => $path, 'original_name' => $name, 'mime' => $type->mime(), 'size' => filesize($source), 'sha256' => hash_file('sha256', $source), 'collection' => $collection,
            ]);
            $record->owner()->associate($owner);
            $record->uploader()->associate($actor);
            $record->save();

            return $record;
        });
    }

    /**
     * Pemeriksaan yang sama tanpa menyimpan, untuk berkas yang harus dienkripsi lebih dulu.
     *
     * @return array{string, string} Nama aman dan jenis MIME
     */
    public function inspect(UploadedFile $file): array
    {
        $type = $this->validate($file, FileType::cases());

        return [$this->safeName($file->getClientOriginalName(), $type), $type->mime()];
    }

    /** @param list<FileType> $allowed */
    private function validate(UploadedFile $file, array $allowed): FileType
    {
        $maxMegabytes = $this->settings->integer('files.max_upload_mb');

        if (! $file->isValid() || $file->getSize() === 0) {
            throw ValidationException::withMessages(['file' => __('Berkas kosong atau gagal diunggah.')]);
        }

        if ($file->getSize() > $maxMegabytes * 1024 * 1024) {
            throw ValidationException::withMessages(['file' => __('Ukuran berkas melebihi :max MB.', ['max' => $maxMegabytes])]);
        }

        $type = $this->inspector->detect($file->getRealPath());
        $extension = Str::lower($file->getClientOriginalExtension());

        if ($type === null || ! in_array($type, $allowed, true) || ! in_array($extension, $type->extensions(), true)) {
            throw ValidationException::withMessages(['file' => __('Jenis berkas tidak didukung atau isinya tidak sesuai. Gunakan :types.', [
                'types' => implode(', ', array_column($allowed, 'value')),
            ])]);
        }

        return $type;
    }

    private function safeName(string $name, FileType $type): string
    {
        $base = preg_replace('/[^\pL\pN ._()\-]+/u', '_', pathinfo(basename(str_replace('\\', '/', $name)), PATHINFO_FILENAME));

        return Str::limit(trim((string) $base, ' .') ?: 'berkas', 150, '').'.'.$type->value;
    }
}
