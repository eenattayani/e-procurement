<?php

namespace Tests;

use App\Http\Middleware\EnsureInstalled;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Storage;

abstract class TestCase extends BaseTestCase
{
    use ReusesSchema;

    /** Data referensi (peran, izin, format nomor) selalu tersedia. */
    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        // Test berjalan seolah aplikasi sudah dipasang. Test wizard menyalakannya kembali.
        $this->withoutMiddleware(EnsureInstalled::class);
        // Tanpa ini berkas uji tertinggal di penyimpanan aplikasi yang sebenarnya.
        Storage::fake('private');
    }

    protected function setUpTraits(): array
    {
        $this->reuseSchema();

        return parent::setUpTraits();
    }
}
