<?php

use App\Domain\Administration\Models\Division;
use App\Domain\Administration\Models\User;
use App\Domain\Installation\Actions\CompleteInstallation;
use App\Domain\Vendor\Models\Vendor;
use App\Domain\Vendor\Models\VendorUser;
use App\Support\Demo\DemoMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/** Hanya data yang dibutuhkan aplikasi untuk berjalan. Tabel lain harus kosong. */
const REFERENCE_TABLES = [
    'migrations', 'roles', 'permissions', 'role_has_permissions', 'document_number_formats', 'approval_rules', 'approval_rule_steps', 'vendor_document_types', 'performance_criteria', 'activity_log',
];

/** @return array<string, int> */
function filledTables(): array
{
    $tables = array_diff(Schema::getTableListing(DB::connection()->getDatabaseName(), schemaQualified: false), REFERENCE_TABLES);

    return array_filter(array_combine($tables, array_map(fn (string $table): int => DB::table($table)->count(), $tables)));
}

/** PRD 9.4 butir 3. Database test berisi hasil `migrate --seed`, sama dengan instalasi baru. */
it('tidak memuat akun atau data demo pada instalasi baru', function () {
    expect(filledTables())->toBe([])->and(Storage::disk('private')->allFiles())->toBe([])->and(app(DemoMode::class)->isEnabled())->toBeFalse();

    foreach (['activity_log', 'roles', 'approval_rules', 'vendor_document_types', 'performance_criteria'] as $table) {
        expect(DB::table($table)->get()->toJson())->not->toContain('demo')->not->toContain('Demo');
    }
});

it('hanya memuat isian wizard setelah dipasang', function () {
    config(['installation.token' => 'kode-instalasi-uji-123']);
    app(CompleteInstallation::class)->execute([
        'admin' => ['name' => 'Ayu', 'email' => 'ayu@klien.test', 'password' => 'KataSandiKuat1'], 'settings' => ['identity.company_name' => 'PT Klien'], 'divisions' => [['code' => 'OPS', 'name' => 'Operasional']],
    ], 'kode-instalasi-uji-123');

    expect(User::query()->pluck('email')->all())->toBe(['ayu@klien.test'])->and(Division::query()->pluck('code')->all())->toBe(['OPS'])
        ->and(Vendor::query()->count())->toBe(0)->and(VendorUser::query()->count())->toBe(0)
        ->and(array_keys(filledTables()))->toEqualCanonicalizing(['users', 'model_has_roles', 'divisions', 'settings', 'module_states', 'installations']);
    $this->get('/admin/login')->assertOk()->assertDontSee('Data Demo');
});
