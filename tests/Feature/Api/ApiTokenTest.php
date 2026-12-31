<?php

use App\Domain\Administration\Actions\SaveUser;
use App\Domain\Administration\Enums\RoleName;
use App\Domain\Integration\Actions\IssueApiToken;
use App\Domain\Integration\Actions\RevokeApiToken;
use App\Domain\Integration\Enums\ApiScope;
use App\Domain\Integration\Models\ApiToken;
use App\Filament\Admin\Pages\ApiDocumentation;
use App\Filament\Admin\Resources\ApiTokens\ApiTokenResource;
use App\Filament\Admin\Resources\ApiTokens\Pages\ManageApiTokens;
use App\Support\Audit\AuditEntry;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Exceptions\ModuleDisabledException;
use App\Support\Modules\Module;
use App\Support\Modules\SetModuleState;
use App\Support\Settings\UpdateSettings;
use App\Support\Templates\TemplateCode;
use App\Support\Templates\TemplatedNotification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\Integration;

use function Pest\Livewire\livewire;

it('dibuat lewat layar, ditampilkan sekali, dan hanya hash-nya yang tersimpan', function () {
    Notification::fake();
    $finance = actingInAdmin(internalUser(RoleName::Finance));
    $page = livewire(ManageApiTokens::class)->callAction('issue', Integration::data($finance, [ApiScope::InvoicesRead, ApiScope::PaymentsWrite]))->assertHasNoActionErrors()->assertActionMounted('showToken');

    $token = ApiToken::query()->sole();
    $plain = $page->instance()->mountedActions[0]['arguments']['token'];
    expect($plain)->toStartWith("{$token->id}|eproc_")->and($token->token)->toBe(hash('sha256', explode('|', $plain)[1]))
        ->and($token->abilities)->toBe(['invoices.read', 'payments.write'])->and($token->tokenable->is($finance))->toBeTrue()
        // Berlaku sampai akhir hari itu di zona waktu perusahaan.
        ->and($token->expires_at->timezone('Asia/Jakarta')->format('H:i'))->toBe('23:59');

    $page->unmountAction()->assertDontSee($plain)->assertCanSeeTableRecords([$token]);
    Notification::assertSentTo($finance, fn (TemplatedNotification $sent): bool => $sent->code === TemplateCode::ApiTokenCreated && ! str_contains(json_encode($sent->data), 'eproc_'));

    $entry = AuditEntry::query()->where('event', 'api_token.created')->sole();
    expect($entry->causer_id)->toBe($finance->id)->and(DB::table('activity_log')->where('attribute_changes', 'like', '%'.$token->token.'%')->orWhere('attribute_changes', 'like', '%eproc_%')->orWhere('properties', 'like', '%eproc_%')->exists())->toBeFalse();
});

it('menolak data yang salah', function (array $change, string $field) {
    $finance = internalUser(RoleName::Finance);

    try {
        app(IssueApiToken::class)->execute($finance, Integration::data($finance, [ApiScope::InvoicesRead], $change));
        $this->fail('Token dibuat.');
    } catch (ValidationException $exception) {
        expect(array_keys($exception->errors()))->toBe([$field])->and(ApiToken::query()->count())->toBe(0);
    }
})->with([
    'kata sandi salah' => [['current_password' => 'bukan-ini'], 'current_password'],
    'tanpa cakupan' => [['scopes' => []], 'scopes'],
    'cakupan di luar izin akun' => [['scopes' => ['items.write']], 'scopes.0'],
    'semua cakupan sekaligus' => [['scopes' => ['*']], 'scopes.0'],
    'tanpa masa berlaku' => [['expires_at' => null], 'expires_at'],
    'sudah lewat' => [['expires_at' => '2020-01-01'], 'expires_at'],
    'melebihi masa terlama' => [['expires_at' => '2099-01-01'], 'expires_at'],
]);

it('hanya dibuat pemegang izin, dan tidak saat modulnya mati', function () {
    foreach ([RoleName::Requester, RoleName::ProcurementManager, RoleName::Auditor] as $role) {
        $user = internalUser($role);
        expect(fn () => app(IssueApiToken::class)->execute($user, Integration::data($user)))->toThrow(AuthorizationException::class);
        $this->flushSession();
        actingInAdmin($user);
        $this->get(ApiTokenResource::getUrl())->assertForbidden();
        $this->get(ApiDocumentation::getUrl())->assertForbidden();
    }

    $finance = internalUser(RoleName::Finance);
    $token = new Integration($finance);
    app(SetModuleState::class)->execute(superAdmin(), Module::RestApi, false);
    expect(fn () => app(IssueApiToken::class)->execute($finance, Integration::data($finance)))->toThrow(ModuleDisabledException::class);
    $this->flushSession();
    actingInAdmin($finance);
    $this->get(ApiTokenResource::getUrl())->assertNotFound();
    $this->get(ApiDocumentation::getUrl())->assertNotFound();

    // Mencabut akses tetap dapat dilakukan.
    app(RevokeApiToken::class)->execute($finance, $finance->tokens()->sole());
    expect(ApiToken::query()->count())->toBe(0)->and($token->token)->not->toBeEmpty();
});

it('dibatasi jumlah dan masa berlakunya', function () {
    $finance = internalUser(RoleName::Finance);
    app(UpdateSettings::class)->execute(superAdmin(), ['api.token_max_days' => 10]);
    expect(fn () => new Integration($finance))->toThrow(ValidationException::class);
    app(UpdateSettings::class)->execute(superAdmin(), ['api.token_max_days' => 30]);

    foreach (range(1, IssueApiToken::MAX_ACTIVE) as $ignored) {
        new Integration($finance);
    }

    expect(fn () => new Integration($finance))->toThrow(BusinessRuleException::class, 'Maksimal 10');
    $finance->tokens()->firstOrFail()->forceFill(['expires_at' => now()->subMinute()])->save();
    new Integration($finance);
});

it('dilihat dan dicabut pemiliknya atau pengelola, bukan pengguna lain', function () {
    $finance = internalUser(RoleName::Finance);
    $other = internalUser(RoleName::Finance);
    $integration = new Integration($finance);
    $token = $finance->tokens()->sole();
    $integration->get('token')->assertOk();

    expect(fn () => app(RevokeApiToken::class)->execute($other, $token))->toThrow(AuthorizationException::class);
    actingInAdmin($other);
    livewire(ManageApiTokens::class)->assertCanNotSeeTableRecords([$token]);

    $admin = actingInAdmin(superAdmin());
    livewire(ManageApiTokens::class)->assertCanSeeTableRecords([$token])->callTableAction('revoke', $token)->assertNotified();
    expect(ApiToken::query()->count())->toBe(0)->and(AuditEntry::query()->where('event', 'api_token.revoked')->sole()->causer_id)->toBe($admin->id);
    $integration->get('token')->assertUnauthorized();
});

it('dicabut saat akunnya dinonaktifkan dan tidak hidup lagi', function () {
    $finance = internalUser(RoleName::Finance);
    $integration = new Integration($finance);
    $admin = superAdmin();
    $data = ['name' => $finance->name, 'email' => $finance->email, 'division_id' => null, 'roles' => ['finance']];

    app(SaveUser::class)->execute($admin, [...$data, 'is_active' => false], $finance);
    $integration->get('token')->assertUnauthorized();
    app(SaveUser::class)->execute($admin, [...$data, 'is_active' => true], $finance->refresh());
    $integration->get('token')->assertUnauthorized();
});

it('menampilkan dokumentasi dan mengunduh OpenAPI', function () {
    actingInAdmin(internalUser(RoleName::Finance));
    livewire(ApiDocumentation::class)->assertOk()->assertSee('/invoices/{id}/payments')->assertSee('payments.write')->assertSee('PurchaseOrder')
        ->callAction('download')->assertFileDownloaded('openapi.json');
});
