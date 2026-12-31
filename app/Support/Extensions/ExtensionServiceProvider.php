<?php

namespace App\Support\Extensions;

use App\Domain\Reporting\Report;
use App\Domain\Reporting\ReportRegistry;
use App\Support\Settings\SettingDefinition;
use App\Support\Settings\SettingsRegistry;
use App\Support\Version;
use Closure;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

/** Dasar semua kode khusus klien. Titik sambungnya dijelaskan di docs/EXTENSIONS.md. */
abstract class ExtensionServiceProvider extends ServiceProvider
{
    /** Versi inti saat Extension ini terakhir diuji, misalnya `1.2.0`. Diterima sampai versi mayor berikutnya. */
    abstract protected function coreVersion(): string;

    /** Pengganti register(). */
    protected function extend(): void {}

    /** Aplikasi berhenti dengan pesan jelas daripada berjalan dengan Extension yang kontraknya mungkin sudah berubah. */
    final public function register(): void
    {
        if (! Version::satisfies($this->coreVersion())) {
            throw new RuntimeException(sprintf('%s dibuat untuk versi inti %s dan belum diuji dengan versi %s. Uji lalu perbarui coreVersion(), atau keluarkan dari EXTENSION_PROVIDERS.', static::class, $this->coreVersion(), Version::CURRENT));
        }

        $this->extend();
    }

    /** @param class-string<TransitionGuard> ...$guards */
    protected function guardTransitions(string ...$guards): void
    {
        $this->app->tag($guards, TransitionGuard::class);
    }

    /** @param class-string|Closure(DocumentStatusChanged): mixed $listener */
    protected function onStatusChanged(string|Closure $listener): void
    {
        Event::listen(DocumentStatusChanged::class, $listener);
    }

    /** Dipakai dengan SettingGroup::Extension agar tampil di tab Penyesuaian. */
    protected function addSettings(SettingDefinition ...$definitions): void
    {
        $this->callAfterResolving(SettingsRegistry::class, fn (SettingsRegistry $registry) => $registry->register(...$definitions));
    }

    /** @param class-string<Report> ...$reports */
    protected function addReports(string ...$reports): void
    {
        $this->callAfterResolving(ReportRegistry::class, function (ReportRegistry $registry) use ($reports): void {
            foreach ($reports as $report) {
                $registry->register($this->app->make($report));
            }
        });
    }
}
