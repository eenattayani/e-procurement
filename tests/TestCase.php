<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use ReusesSchema;

    /** Data referensi (peran, izin, format nomor) selalu tersedia. */
    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    protected function setUpTraits(): array
    {
        $this->reuseSchema();

        return parent::setUpTraits();
    }
}
