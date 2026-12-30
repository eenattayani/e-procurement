<?php

namespace Tests\Fixtures\Filament;

use App\Support\Modules\BelongsToModule;
use App\Support\Modules\Module;
use Filament\Pages\Page;

class PlanningOnlyPage extends Page
{
    use BelongsToModule;

    public static function getModule(): Module
    {
        return Module::Planning;
    }
}
