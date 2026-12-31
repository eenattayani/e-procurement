<?php

namespace Tests\Fixtures\Extensions;

use App\Support\Extensions\ExtensionServiceProvider;

class OutdatedExtension extends ExtensionServiceProvider
{
    protected function coreVersion(): string
    {
        return '0.1.0';
    }
}
