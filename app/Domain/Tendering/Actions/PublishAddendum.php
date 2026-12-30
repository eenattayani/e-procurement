<?php

namespace App\Domain\Tendering\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Sourcing\Actions\ExtendDeadline;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Sourcing\SourcingNotifier;
use App\Domain\Tendering\Models\TenderAddendum;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Files\StorePrivateFile;
use App\Support\Templates\TemplateCode;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;

/** Mengubah dokumen setelah publikasi. Batas penawaran dapat ikut diperpanjang dalam langkah yang sama. */
class PublishAddendum extends TenderAction
{
    private const int MAX_FILES = 10;

    public function __construct(private readonly StorePrivateFile $files, private readonly ExtendDeadline $extend, private readonly SourcingNotifier $notifier) {}

    /** @param array<string, mixed> $data */
    public function execute(User $actor, SourcingPackage $package, array $data): TenderAddendum
    {
        $this->authorize($actor, 'manage', $package);
        $validated = Validator::make($data, [
            'title' => ['required', 'string', 'max:255'], 'content' => ['required', 'string', 'max:20000'], 'files' => ['nullable', 'array', 'max:'.self::MAX_FILES], 'files.*' => ['file'], 'deadline' => ['nullable', 'date'],
        ], attributes: ['title' => __('Judul'), 'content' => __('Isi perubahan'), 'files' => __('Berkas'), 'deadline' => __('Batas penawaran baru')])->validate();

        return $this->transact($actor, function () use ($actor, $package, $validated): TenderAddendum {
            $package = $this->lock($package, SourcingStatus::Published);

            if (! $package->acceptsBids()) {
                throw new BusinessRuleException(__('Addendum hanya dapat diterbitkan sebelum batas penawaran.'));
            }

            $addendum = $package->addenda()->make(['title' => $validated['title'], 'content' => $validated['content']]);
            $addendum->forceFill(['number' => (int) $package->addenda()->max('number') + 1, 'published_by' => $actor->id])->save();

            foreach ($validated['files'] ?? [] as $file) {
                /** @var UploadedFile $file */
                $this->files->execute($actor, $file, 'addendum', $addendum);
            }

            Audit::record('sourcing.addendum_published', $package, properties: ['note' => __('Addendum :number: :title', ['number' => $addendum->number, 'title' => $addendum->title])]);

            if (isset($validated['deadline'])) {
                $package = $this->extend->execute($actor, $package, ['deadline' => $validated['deadline'], 'reason' => __('Addendum :number: :title', ['number' => $addendum->number, 'title' => $addendum->title])]);
            }

            $this->notifier->participants($package, TemplateCode::TenderAddendum, ['addendum' => (string) $addendum->number]);

            return $addendum;
        });
    }
}
