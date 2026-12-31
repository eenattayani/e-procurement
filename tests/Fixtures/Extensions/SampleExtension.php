<?php

namespace Tests\Fixtures\Extensions;

use App\Support\Extensions\DocumentStatusChanged;
use App\Support\Extensions\ExtensionServiceProvider;
use App\Support\Settings\SettingDefinition;
use App\Support\Settings\SettingGroup;
use App\Support\Settings\SettingType;
use App\Support\Version;

/** Contoh yang memakai setiap titik sambung di docs/EXTENSIONS.md. */
class SampleExtension extends ExtensionServiceProvider
{
    /** @var list<string> */
    public static array $seen = [];

    protected function coreVersion(): string
    {
        return Version::CURRENT;
    }

    protected function extend(): void
    {
        $this->addSettings(new SettingDefinition('sample.require_project', SettingType::Boolean, SettingGroup::Extension, 'Wajibkan kode proyek', false, ['boolean']));
        $this->addReports(SampleReport::class);
        $this->guardTransitions(ProjectCodeGuard::class);
        $this->onStatusChanged(function (DocumentStatusChanged $event): void {
            self::$seen[] = "{$event->change->type()}:{$event->change->from}>{$event->change->to}";
        });
    }
}
