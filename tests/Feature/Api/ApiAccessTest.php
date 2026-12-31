<?php

use App\Domain\Administration\Actions\ResetUserMfa;
use App\Domain\Administration\Enums\RoleName;
use App\Domain\Integration\Enums\ApiScope;
use App\Domain\Vendor\Models\Vendor;
use App\Domain\Vendor\Models\VendorUser;
use App\Http\Api\OpenApi;
use App\Support\Modules\Module;
use App\Support\Modules\SetModuleState;
use App\Support\Settings\UpdateSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Integration;

/** Peran yang boleh membaca setiap daftar, disusun ulang dari PRD 2 dan bukan dari kode. */
const READERS = [
    'vendors' => ['super_admin', 'procurement_officer', 'procurement_manager', 'tender_committee', 'finance', 'legal', 'management', 'auditor'],
    'purchase-requisitions' => ['requester', 'division_head', 'procurement_officer', 'procurement_manager', 'finance', 'management', 'auditor'],
    'purchase-orders' => ['procurement_officer', 'procurement_manager', 'finance', 'warehouse', 'management', 'auditor'],
    'contracts' => ['legal', 'procurement_officer', 'procurement_manager', 'finance', 'management', 'auditor'],
    'receipts' => ['warehouse', 'procurement_officer', 'procurement_manager', 'finance', 'management', 'auditor'],
    'invoices' => ['finance', 'procurement_officer', 'procurement_manager', 'management', 'auditor'],
    'items' => ['super_admin', 'requester', 'division_head', 'procurement_officer', 'procurement_manager', 'tender_committee', 'finance', 'warehouse', 'legal', 'management', 'auditor'],
    'budgets' => ['requester', 'division_head', 'procurement_officer', 'procurement_manager', 'finance', 'management', 'auditor'],
];

/** Token dengan semua cakupan, tanpa melewati pemeriksaan izin saat dibuat, agar yang teruji adalah izin akunnya. */
function fullToken(RoleName $role): Integration
{
    $user = internalUser($role);
    $integration = (new ReflectionClass(Integration::class))->newInstanceWithoutConstructor();
    $integration->user = $user;
    $integration->token = $user->createToken('Uji', array_column(ApiScope::cases(), 'value'), now()->addDay())->plainTextToken;

    return $integration;
}

it('memeriksa izin akun di samping cakupan token', function (RoleName $role) {
    $integration = fullToken($role);

    foreach (READERS as $path => $readers) {
        $integration->get($path)->assertStatus(in_array($role->value, $readers, true) ? 200 : 403);
        $integration->get("{$path}/999999")->assertStatus(in_array($role->value, $readers, true) ? 404 : 403);
    }

    expect(array_keys(READERS))->toBe(array_keys(OpenApi::READABLE));
    $canWrite = fn (RoleName $writer): int => $role === $writer ? 422 : 403;
    $integration->send('POST', 'items', ['code' => 'X'])->assertStatus($canWrite(RoleName::SuperAdmin));
    $integration->send('POST', 'budgets', ['code' => 'X'])->assertStatus($canWrite(RoleName::Finance));
})->with(RoleName::cases());

it('memeriksa cakupan di setiap alamat walau akunnya berizin', function () {
    $integration = new Integration(internalUser(RoleName::Finance), [ApiScope::ItemsRead]);
    $integration->get('items')->assertOk();

    foreach (Route::getRoutes()->getRoutesByName() as $name => $route) {
        if (! str_starts_with($name, 'api.v1.') || in_array($name, ['api.v1.token', 'api.v1.openapi', 'api.v1.items.index', 'api.v1.items.show'], true)) {
            continue;
        }

        $path = str_replace(['api/v1/', '{id}'], ['', '1'], $route->uri());
        $integration->send($route->methods()[0], $path)->assertForbidden()->assertJsonPath('message', fn (string $message): bool => str_contains($message, 'tidak memiliki cakupan'));
    }
});

it('menjawab 401 tanpa token yang sah di setiap alamat, tanpa mengalihkan ke halaman masuk', function () {
    foreach (Route::getRoutes()->getRoutesByName() as $name => $route) {
        if (str_starts_with($name, 'api.v1.')) {
            // Tanpa header Accept, seperti curl.
            $this->call($route->methods()[0], str_replace('{id}', '1', $route->uri()))->assertUnauthorized()->assertHeader('Content-Type', 'application/json')->assertHeader('WWW-Authenticate', 'Bearer');
        }
    }
});

it('menolak token salah, kedaluwarsa, sesi panel, dan akun vendor', function () {
    $finance = internalUser(RoleName::Finance);
    $integration = new Integration($finance);
    $integration->get('invoices')->assertOk();
    $integration->token .= 'x';
    $integration->get('invoices')->assertUnauthorized();

    $integration = new Integration($finance);
    $this->travel(31)->days();
    $integration->get('invoices')->assertUnauthorized();
    $this->travelBack();

    Auth::forgetGuards();
    $this->actingAs($finance, 'web')->getJson('/api/v1/invoices')->assertUnauthorized();
    Auth::forgetGuards();
    $vendor = VendorUser::factory()->create(['vendor_id' => Vendor::factory()->create()->id]);
    $this->actingAs($vendor, 'vendor')->getJson('/api/v1/invoices')->assertUnauthorized();
    expect(method_exists($vendor, 'createToken'))->toBeFalse();
});

it('berhenti bila 2FA pemilik direset sampai diaktifkan lagi', function () {
    $finance = internalUser(RoleName::Finance);
    $integration = new Integration($finance);
    app(ResetUserMfa::class)->execute(superAdmin(), $finance);
    $integration->get('invoices')->assertForbidden()->assertJsonPath('message', fn (string $message): bool => str_contains($message, '2FA'));
});

it('ditolak di semua alamat saat modulnya dimatikan, dan kontrak mengikuti modulnya', function () {
    $integration = new Integration(internalUser(RoleName::Finance));
    app(SetModuleState::class)->execute(superAdmin(), Module::Contract, false);
    $integration->get('contracts')->assertNotFound();
    $integration->get('contracts/1')->assertNotFound();
    $integration->get('invoices')->assertOk();

    app(SetModuleState::class)->execute(superAdmin(), Module::RestApi, false);

    foreach (Route::getRoutes()->getRoutesByName() as $name => $route) {
        if (str_starts_with($name, 'api.v1.')) {
            $integration->send($route->methods()[0], str_replace(['api/v1/', '{id}'], ['', '1'], $route->uri()))->assertNotFound()->assertJsonPath('message', 'Modul REST API tidak aktif.');
        }
    }

    Auth::forgetGuards();
    $this->getJson('/api/v1/token')->assertNotFound();
    app(SetModuleState::class)->execute(superAdmin(), Module::RestApi, true);
    $integration->get('invoices')->assertOk();
});

it('membatasi laju per token dan menahan penebak token', function () {
    app(UpdateSettings::class)->execute(superAdmin(), ['api.rate_limit' => 10]);
    $first = new Integration(internalUser(RoleName::Finance));
    $second = new Integration(internalUser(RoleName::Finance));

    foreach (range(1, 10) as $ignored) {
        $first->get('token')->assertOk();
    }

    $first->get('token')->assertStatus(429)->assertHeader('Retry-After')->assertJsonPath('message', fn (string $message): bool => str_contains($message, 'Terlalu banyak'));
    $second->get('token')->assertOk();

    $second->token = '1|salah';

    foreach (range(1, 30) as $ignored) {
        $second->get('token')->assertUnauthorized();
    }

    DB::enableQueryLog();
    $second->get('token')->assertStatus(429)->assertHeader('Retry-After');
    expect(DB::getQueryLog())->toBe([]);
});

it('hanya menyediakan alamat yang didokumentasikan, tanpa persetujuan dan penawaran', function () {
    $documented = collect(app(OpenApi::class)->document()['paths'])->flatMap(fn (array $operations, string $path): array => array_map(fn (string $method): string => strtoupper($method)." {$path}", array_keys($operations)));
    $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($route): bool => str_starts_with($route->uri(), 'api'))->reject(fn ($route): bool => $route->getName() === 'api.v1.openapi')
        ->map(fn ($route): string => $route->methods()[0].' '.substr($route->uri(), strlen('api/v1')));

    expect($routes->values()->all())->toEqualCanonicalizing($documented->values()->all())
        ->and($routes->filter(fn (string $route): bool => preg_match('/approv|bid|sourcing|tender|envelope|award/', $route) === 1)->all())->toBe([]);
});

it('tidak membocorkan rincian server pada galat', function () {
    config(['app.debug' => true]);
    Route::middleware('api')->get('api/v1/rusak', fn () => throw new RuntimeException('SQLSTATE rahasia'));
    $this->getJson('/api/v1/rusak')->assertStatus(500)->assertExactJson(['message' => 'Terjadi kesalahan di server.']);
    $this->getJson('/api/v1/tidak-ada')->assertNotFound()->assertExactJson(['message' => 'Data tidak ditemukan.']);
    $this->deleteJson('/api/v1/items')->assertStatus(405);
});
