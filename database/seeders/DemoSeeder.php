<?php

namespace Database\Seeders;

use App\Domain\Administration\Actions\ChangeOwnPassword;
use App\Domain\Administration\Actions\CreateInitialAdmin;
use App\Domain\Administration\Actions\SaveDivision;
use App\Domain\Administration\Actions\SaveUser;
use App\Domain\Administration\Enums\RoleName;
use App\Domain\Administration\Models\Division;
use App\Domain\Administration\Models\User;
use App\Domain\Integration\Actions\IssueApiToken;
use App\Domain\Integration\Enums\ApiScope;
use App\Domain\Vendor\Models\Vendor;
use App\Support\Demo\DemoMode;
use App\Support\Settings\Settings;
use App\Support\Settings\UpdateSettings;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use RuntimeException;

/**
 * Data fiktif untuk peragaan (PRD 7). Semua data dibuat lewat Action yang sama dengan layar.
 * Dijalankan pada database kosong: php artisan migrate:fresh --seed && php artisan db:seed --class=DemoSeeder
 */
class DemoSeeder extends Seeder
{
    /** @var array<string, User> */
    private array $users = [];

    public function run(): void
    {
        $password = $this->guard();
        $demo = app(DemoMode::class);
        $demo->mark();
        $demo->whileSeeding(fn () => $this->seed($password));
    }

    private function seed(string $password): void
    {

        // Email demo tidak pernah keluar. Notifikasi di aplikasi tetap dibuat.
        config(['mail.default' => 'array', 'queue.default' => 'sync']);

        $clock = Date::getTestNow();

        try {
            // Akun lebih tua daripada dokumen pertama yang dibuatnya.
            Date::setTestNow(now()->subDays(480));
            $this->accounts($password);
        } finally {
            Date::setTestNow($clock);
        }

        $this->callWith(DemoMasterSeeder::class, ['admin' => $this->users['admin']]);
        $this->callWith(DemoVendorSeeder::class, [
            'officer' => $this->users['officer'], 'manager' => $this->users['manager'], 'finance' => $this->users['finance'], 'password' => $password,
        ]);
        // Riwayat lebih dulu agar nomor dokumennya berurutan menurut waktu.
        $this->callWith(DemoHistorySeeder::class, ['users' => $this->users]);
        $this->callWith(DemoProcurementSeeder::class, ['users' => $this->users]);
        $this->callWith(DemoSourcingSeeder::class, ['users' => $this->users]);
        $this->callWith(DemoTenderSeeder::class, ['users' => $this->users]);
        $this->callWith(DemoFulfillmentSeeder::class, ['users' => $this->users]);
        $this->callWith(DemoPerformanceSeeder::class, ['users' => $this->users]);

        // Contoh di daftar token. Teksnya tidak dicetak, jadi peraga membuat token sendiri untuk mencoba API.
        app(IssueApiToken::class)->execute($this->users['finance']->refresh(), [
            'name' => 'Contoh sinkronisasi akuntansi', 'scopes' => [ApiScope::InvoicesRead->value, ApiScope::OrdersRead->value, ApiScope::PaymentsWrite->value],
            'expires_at' => now(app(Settings::class)->timezone())->addDays(90)->toDateString(), 'current_password' => $password,
        ]);
    }

    private function guard(): string
    {
        if (app()->isProduction() && ! config('demo.enabled')) {
            throw new RuntimeException('Data demo ditolak: DEMO_MODE mati di production.');
        }

        if (User::query()->exists() || Vendor::query()->exists()) {
            throw new RuntimeException('Data demo ditolak: database sudah berisi akun atau vendor. Jalankan pada database kosong.');
        }

        return self::password();
    }

    /** Diperiksa juga oleh demo:reset sebelum data lama dihapus. */
    public static function password(): string
    {
        $password = config('demo.password');

        if (! is_string($password) || Validator::make(['p' => $password], ['p' => Password::defaults()])->fails()) {
            throw new RuntimeException('Isi DEMO_PASSWORD di .env dengan minimal 12 karakter berisi huruf besar, huruf kecil, dan angka.');
        }

        return $password;
    }

    private function accounts(string $password): void
    {
        $admin = app(CreateInitialAdmin::class)->execute('Admin Demo', 'admin@demo.test', $password);

        app(UpdateSettings::class)->execute($admin, [
            'identity.company_name' => 'PT Contoh Nusantara Sejahtera',
            'identity.address' => 'Jalan Contoh No. 1, Jakarta (alamat fiktif)',
            // Agar peragaan dapat langsung masuk. Instalasi sebenarnya tetap mewajibkan 2FA (K-32).
            'security.mfa_required_roles' => [],
        ]);

        $divisions = [];

        foreach (['UMUM' => 'Umum', 'TI' => 'Teknologi Informasi', 'OPS' => 'Operasional', 'KEU' => 'Keuangan', 'PGD' => 'Pengadaan'] as $code => $name) {
            $divisions[$code] = app(SaveDivision::class)->execute($admin, ['code' => $code, 'name' => $name, 'is_active' => true]);
        }

        // Legal dan panitia tender masing-masing dua akun karena pemisahan wewenang (K-06).
        $accounts = [
            ['requester', 'Rina Requester', RoleName::Requester, 'TI'],
            ['head', 'Hadi Kepala Divisi', RoleName::DivisionHead, 'TI'],
            ['requester2', 'Raka Requester Operasional', RoleName::Requester, 'OPS'],
            ['head2', 'Hesti Kepala Operasional', RoleName::DivisionHead, 'OPS'],
            ['officer', 'Oki Pengadaan', RoleName::ProcurementOfficer, 'PGD'],
            ['manager', 'Maya Manajer Pengadaan', RoleName::ProcurementManager, 'PGD'],
            ['committee1', 'Kiki Panitia', RoleName::TenderCommittee, 'OPS'],
            ['committee2', 'Kukuh Panitia', RoleName::TenderCommittee, 'UMUM'],
            ['finance', 'Fina Keuangan', RoleName::Finance, 'KEU'],
            ['warehouse', 'Wawan Gudang', RoleName::Warehouse, 'OPS'],
            ['legal1', 'Lia Legal', RoleName::Legal, 'UMUM'],
            ['legal2', 'Leo Legal', RoleName::Legal, 'UMUM'],
            ['management', 'Mira Manajemen', RoleName::Management, null],
            ['auditor', 'Adit Auditor', RoleName::Auditor, null],
        ];

        foreach ($accounts as [$key, $name, $role, $division]) {
            $user = app(SaveUser::class)->execute($admin, [
                'name' => $name, 'email' => "{$key}@demo.test", 'division_id' => $division === null ? null : $divisions[$division]->id, 'is_active' => true, 'roles' => [$role->value],
            ]);
            app(ChangeOwnPassword::class)->execute($user, $password);
            $this->users[$key] = $user;
        }

        $this->users['admin'] = $admin;
        $this->assignHead($admin, $divisions['TI'], $this->users['head']);
        $this->assignHead($admin, $divisions['OPS'], $this->users['head2']);
    }

    private function assignHead(User $admin, Division $division, User $head): void
    {
        app(SaveDivision::class)->execute($admin, [...$division->only(['code', 'name', 'is_active']), 'head_user_id' => $head->id], $division);
    }
}
