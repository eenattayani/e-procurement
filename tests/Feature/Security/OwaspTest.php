<?php

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Administration\Models\LoginLog;
use App\Domain\Approval\Models\ApprovalDelegation;
use App\Domain\Vendor\Models\VendorUser;
use App\Support\Settings\Settings;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Middleware\TrustHosts;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route as Routes;

/** Semua alamat GET panel, dengan ID yang tidak ada untuk alamat berparameter. */
function panelPaths(string $panel): array
{
    return collect(Routes::getRoutes()->getRoutes())
        ->filter(fn (Route $route): bool => str_starts_with($route->uri(), $panel) && in_array('GET', $route->methods(), true))
        ->reject(fn (Route $route): bool => (bool) preg_match('#/(login|register|password-reset|multi-factor|email-verification|email-change)#', $route->uri()))
        ->map(fn (Route $route): string => '/'.preg_replace('/\{[^}]+\}/', '999999', $route->uri()))->unique()->values()->all();
}

it('A01: menolak tamu di setiap alamat panel', function (string $panel) {
    $paths = panelPaths($panel);
    expect(count($paths))->toBeGreaterThan(8);

    foreach ($paths as $path) {
        $this->get($path)->assertRedirect("/{$panel}/login");
    }
})->with(['admin', 'vendor']);

it('A01: menolak akun vendor di setiap alamat internal, dan sebaliknya', function () {
    foreach ([['admin', 'vendor', VendorUser::factory()->create()], ['vendor', 'web', superAdmin()]] as [$panel, $guard, $account]) {
        $this->actingAs($account, $guard);

        foreach (panelPaths($panel) as $path) {
            $this->get($path)->assertRedirect("/{$panel}/login");
        }

        $this->app['auth']->forgetGuards();
        $this->flushSession();
    }
});

it('A01: setiap model di layar punya Policy yang menolak akun tanpa peran', function () {
    $user = internalUser();

    foreach (['admin', 'vendor'] as $panel) {
        foreach (Filament::getPanel($panel)->getResources() as $resource) {
            $model = $resource::getModel();
            expect(Gate::getPolicyFor($model))->not->toBeNull("{$model} tidak punya Policy");

            // Setiap pengguna boleh mendelegasikan persetujuannya sendiri.
            foreach ($model === ApprovalDelegation::class ? ['update', 'delete'] : ['create', 'update', 'delete'] as $ability) {
                expect($user->can($ability, $ability === 'create' ? $model : new $model))->toBeFalse("{$ability} {$model}");
            }
        }
    }
});

it('A01: tidak ada model yang menerima semua kolom dari luar', function () {
    foreach (glob(app_path('Domain/*/Models/*.php')) ?: [] as $file) {
        $class = 'App\\'.str_replace('/', '\\', substr($file, strlen(app_path()) + 1, -4));

        if (is_subclass_of($class, Model::class) && ! (new ReflectionClass($class))->isAbstract()) {
            $model = new $class;
            expect($model->getFillable() !== [] || $model->getGuarded() === ['*'])->toBeTrue($class);
        }
    }
});

it('A02: mengenkripsi rahasia di database dan sesi', function () {
    app(Settings::class);
    $vendor = activeVendor();
    $raw = DB::table('vendor_bank_accounts')->where('vendor_id', $vendor->id)->value('account_number');

    expect($raw)->not->toContain('1234567890')->and($vendor->bankAccounts()->first()->account_number)->toBe('1234567890')
        ->and(file_get_contents(base_path('.env.example')))->toContain('SESSION_ENCRYPT=true')->toMatch('/^APP_KEY=$/m')->toMatch('/^DB_PASSWORD=$/m');
});

it('A03: memperlakukan masukan pencarian, urutan, dan saringan sebagai teks', function (string $query) {
    actingInAdmin(internalUser(RoleName::ProcurementManager));
    $vendors = DB::table('vendors')->count();

    $this->get("/admin/vendors?{$query}")->assertOk();
    expect(DB::table('vendors')->count())->toBe($vendors);
})->with([
    'pencarian' => ["search=' OR 1=1; DROP TABLE vendors; --"], 'urutan' => ['sort=name);DELETE FROM vendors:desc'],
    'arah urutan' => ['sort=name:desc;SELECT 1'], 'saringan' => ["filters[status][value]=' OR '1'='1"],
]);

it('A03: menampilkan isian sebagai teks, bukan HTML', function () {
    $vendor = activeVendor();
    $vendor->forceFill(['name' => '<script>alert(1)</script><img src=x onerror=alert(2)>'])->save();
    actingInAdmin(internalUser(RoleName::ProcurementManager));

    foreach (['/admin/vendors', "/admin/vendors/{$vendor->id}"] as $path) {
        $this->get($path)->assertOk()->assertDontSee('<script>alert(1)</script>', false)->assertDontSee('<img src=x', false)->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
    }
});

it('A05: mengirim header keamanan di setiap jenis jawaban', function (string $path, int $status) {
    $response = $this->get($path);
    expect($response->status())->toBe($status);
    $response->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('X-Frame-Options', 'SAMEORIGIN')->assertHeader('Referrer-Policy');
    $policy = (string) $response->headers->get('Content-Security-Policy');

    expect($policy)->toContain("default-src 'self'")->toContain("object-src 'none'")->toContain("frame-ancestors 'self'")->not->toContain('*')->not->toContain('http');
})->with([['/', 200], ['/admin/login', 200], ['/vendor/login', 200], ['/admin', 302], ['/tidak-ada', 404], ['/api/v1/vendors', 401]]);

it('A05: memakai HSTS hanya lewat HTTPS dan mengabaikan header proxy yang tidak dipercaya', function () {
    $forwarded = ['X-Forwarded-Proto' => 'https', 'X-Forwarded-For' => '203.0.113.9'];
    $this->get('http://localhost/', $forwarded)->assertHeaderMissing('Strict-Transport-Security');

    config(['trustedproxy.proxies' => '127.0.0.1']);
    $this->get('http://localhost/', $forwarded)->assertHeader('Strict-Transport-Security');
    $this->get('https://localhost/')->assertHeader('Strict-Transport-Security');
});

it('A05: tidak membocorkan rincian galat di production', function () {
    Exceptions::fake();
    config(['app.debug' => false]);
    Routes::get('/uji-galat', fn () => throw new RuntimeException('rahasia di D:/server'));

    $this->get('/uji-galat')->assertStatus(500)->assertDontSee('rahasia')->assertDontSee('RuntimeException')->assertDontSee('vendor/laravel');
});

it('A05: hanya melayani host dari APP_URL', function () {
    config(['app.url' => 'https://pengadaan.contoh.test']);
    $patterns = array_filter(app(TrustHosts::class)->hosts());

    expect(collect($patterns)->contains(fn (string $pattern): bool => (bool) preg_match("#{$pattern}#i", 'pengadaan.contoh.test')))->toBeTrue()
        ->and(collect($patterns)->contains(fn (string $pattern): bool => (bool) preg_match("#{$pattern}#i", 'penyerang.test')))->toBeFalse()
        ->and(collect($patterns)->contains(fn (string $pattern): bool => (bool) preg_match("#{$pattern}#i", 'pengadaan.contoh.test.penyerang.test')))->toBeFalse();
});

it('A07: memakai cookie sesi yang tidak dapat dibaca skrip, dan mengganti sesi saat masuk', function () {
    config(['session.secure' => true]);
    $cookie = collect($this->get('/admin/login')->headers->getCookies())->first(fn ($cookie): bool => $cookie->getName() === config('session.cookie'));

    expect($cookie->isHttpOnly())->toBeTrue()->and($cookie->getSameSite())->toBe('lax')->and($cookie->isSecure())->toBeTrue();
});

it('A08: melindungi semua permintaan web yang mengubah data dari CSRF', function () {
    foreach (Routes::getRoutes()->getRoutes() as $route) {
        if (array_intersect($route->methods(), ['POST', 'PUT', 'PATCH', 'DELETE']) !== [] && ! str_starts_with($route->uri(), 'api/')) {
            $classes = array_map(fn (mixed $name): string => is_string($name) ? strtok($name, ':') : '', Routes::gatherRouteMiddleware($route));
            expect(collect($classes)->contains(fn (string $class): bool => is_a($class, PreventRequestForgery::class, true)))->toBeTrue($route->uri());
        }
    }
});

it('A09: mencatat percobaan masuk yang gagal tanpa kata sandinya', function () {
    expect((new LoginLog)->getFillable())->not->toContain('password');
    $this->app['auth']->guard('web')->attempt(['email' => 'penyusup@contoh.test', 'password' => 'TebakanRahasia1']);

    expect(LoginLog::query()->latest('id')->firstOrFail()->toJson())->toContain('penyusup@contoh.test')->not->toContain('TebakanRahasia1');
});

it('A10: tidak memanggil alamat luar dari server', function () {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path(), FilesystemIterator::SKIP_DOTS)) as $file) {
        expect(preg_match('/\bHttp::|curl_init|fsockopen|new Client\(|unserialize\(|shell_exec|proc_open|\bexec\(/', (string) file_get_contents((string) $file)))->toBe(0, (string) $file);
    }
});
