<?php

namespace App\Domain\Installation\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Installation\Enums\ProfileSection;
use App\Domain\Installation\Profile\ProfileFile;
use App\Domain\Installation\Profile\ProfileReader;
use App\Domain\Installation\Profile\ProfileReport;
use App\Domain\Installation\Profile\ProfileWriter;
use App\Support\Actions\Action;
use App\Support\Audit\Audit;
use App\Support\Modules\Module;
use App\Support\Modules\Modules;
use App\Support\Settings\Setting;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\PermissionRegistrar;

/** Semua bagian diterapkan dalam satu transaksi. Pratinjau menjalankan penerapan yang sama lalu membatalkannya. */
class ImportProfile extends Action
{
    public function __construct(private readonly ProfileReader $reader, private readonly Settings $settings, private readonly Modules $modules) {}

    /** @param list<ProfileSection> $sections */
    public function execute(User $actor, string $json, array $sections, bool $isPreview = false): ProfileReport
    {
        $this->authorize($actor, 'update', Setting::class);
        $file = ProfileFile::decode($json);
        $sections = array_values(array_filter(ProfileSection::cases(), fn (ProfileSection $section): bool => in_array($section, $sections, true) && $file->section($section) !== null));

        if ($sections === []) {
            throw ValidationException::withMessages(['sections' => __('Berkas tidak memuat bagian yang dipilih.')]);
        }

        // Kriteria kinerja hanya dapat diubah selama modulnya aktif, jadi diterapkan sebelum modul itu dimatikan.
        if ($this->modules->isEnabled(Module::VendorPerformance)) {
            usort($sections, fn (ProfileSection $a, ProfileSection $b): int => ($b === ProfileSection::PerformanceCriteria) <=> ($a === ProfileSection::PerformanceCriteria));
        }

        try {
            return $isPreview ? $this->preview($actor, $file, $sections) : $this->apply($actor, $file, $sections);
        } finally {
            // Pratinjau dan penerapan yang gagal tidak boleh meninggalkan nilai yang sudah dibatalkan di cache.
            $this->settings->flush();
            $this->modules->flush();
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    /** @param list<ProfileSection> $sections */
    private function preview(User $actor, ProfileFile $file, array $sections): ProfileReport
    {
        DB::beginTransaction();

        try {
            return $this->apply($actor, $file, $sections);
        } finally {
            DB::rollBack();
        }
    }

    /** @param list<ProfileSection> $sections */
    private function apply(User $actor, ProfileFile $file, array $sections): ProfileReport
    {
        return $this->transact($actor, function () use ($actor, $file, $sections): ProfileReport {
            $report = new ProfileReport($file->appVersion);
            $writer = app(ProfileWriter::class);
            $before = [];

            foreach ($sections as $section) {
                $before[$section->value] = $this->reader->rows($section);
            }

            foreach ($sections as $section) {
                $writer->write($actor, $section, $file->section($section) ?? [], $report);
            }

            foreach ($sections as $section) {
                $report->compare($section, $before[$section->value], $this->reader->rows($section));
            }

            Audit::record('profile.imported', new: ['sections' => array_column($sections, 'value'), 'app_version' => $file->appVersion]);

            return $report;
        });
    }
}
