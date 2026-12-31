<?php

namespace App\Domain\Installation\Actions;

use App\Domain\Administration\Actions\SyncReferenceData;
use App\Domain\Installation\Models\Installation;
use App\Support\Actions\Action;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Version;

/** Langkah data setelah migrasi pada pembaruan versi. Hanya menambah data referensi baru, tidak menimpa milik klien (PRD 9.3). */
class RecordUpdate extends Action
{
    public function __construct(private readonly SyncReferenceData $sync) {}

    /** Kode yang lebih lama dapat merusak data yang ditulis versi baru. */
    public function ensureNotDowngrade(): void
    {
        $installed = Installation::query()->value('version');

        if (is_string($installed) && version_compare(Version::CURRENT, $installed, '<')) {
            throw new BusinessRuleException(__('Database ini memakai versi :installed, lebih baru daripada kode versi :current. Pulihkan cadangan database bila ingin kembali ke versi lama.', ['installed' => $installed, 'current' => Version::CURRENT]));
        }
    }

    /** @return array{from: string|null, to: string} */
    public function execute(): array
    {
        return $this->transact(null, function (): array {
            $installation = Installation::query()->lockForUpdate()->first();
            $this->ensureNotDowngrade();
            $this->sync->execute();
            $from = $installation?->version;

            if ($installation !== null && $from !== Version::CURRENT) {
                $installation->forceFill(['version' => Version::CURRENT])->save();
                Audit::record('installation.updated', old: ['version' => $from], new: ['version' => Version::CURRENT]);
            }

            return ['from' => $from, 'to' => Version::CURRENT];
        });
    }
}
