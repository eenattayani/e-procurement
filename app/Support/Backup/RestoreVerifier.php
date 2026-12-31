<?php

namespace App\Support\Backup;

use App\Domain\Administration\Models\User;
use App\Domain\Budget\BudgetLedger;
use App\Domain\Vendor\Models\VendorBankAccount;
use App\Support\Files\PrivateFile;
use App\Support\Settings\Settings;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Memeriksa database dan berkas hasil pemulihan tanpa mengubah apa pun. */
class RestoreVerifier
{
    /** Tabel yang hanya boleh ditambah. Pemulihan yang melewatkan triggernya membuka celah perubahan audit. */
    private const array APPEND_ONLY = ['activity_log', 'budget_entries'];

    private const int EXAMPLES = 5;

    public function __construct(private readonly Migrator $migrator, private readonly BudgetLedger $ledger, private readonly Settings $settings) {}

    /** @return list<array{check: string, passed: bool, detail: string}> */
    public function run(): array
    {
        return [$this->migrations(), $this->triggers(), $this->encryption(), $this->files(), $this->budgets(), $this->newest()];
    }

    /** @return array{check: string, passed: bool, detail: string} */
    private function migrations(): array
    {
        $pending = array_diff(array_keys($this->migrator->getMigrationFiles(database_path('migrations'))), $this->migrator->getRepository()->getRan());

        return $this->result(__('Struktur database'), $pending === [], $pending === [] ? __('Sesuai dengan versi aplikasi') : __(':count migrasi belum berjalan. Jalankan php artisan app:update', ['count' => count($pending)]));
    }

    /** @return array{check: string, passed: bool, detail: string} */
    private function triggers(): array
    {
        $found = DB::table('information_schema.triggers')->where('trigger_schema', DB::connection()->getDatabaseName())->whereIn('event_object_table', self::APPEND_ONLY)->whereIn('event_manipulation', ['UPDATE', 'DELETE'])->count();
        $expected = count(self::APPEND_ONLY) * 2;

        return $this->result(__('Pelindung audit dan mutasi anggaran'), $found === $expected, __(':found dari :expected trigger', ['found' => $found, 'expected' => $expected]));
    }

    /** @return array{check: string, passed: bool, detail: string} */
    private function encryption(): array
    {
        $checked = 0;

        try {
            $this->settings->get('mail.password');

            foreach (User::query()->whereNotNull('app_authentication_secret')->lazyById() as $user) {
                $checked += $user->app_authentication_secret === '' ? 0 : 1;
            }

            foreach (VendorBankAccount::query()->lazyById() as $account) {
                $checked += $account->account_number === '' ? 0 : 1;
            }
        } catch (DecryptException) {
            return $this->result('APP_KEY', false, __('Data terenkripsi tidak dapat dibuka. APP_KEY berbeda dari saat cadangan dibuat'));
        }

        return $this->result('APP_KEY', true, $checked === 0 ? __('Belum ada data terenkripsi untuk diuji. Bandingkan APP_KEY secara manual') : __(':count data 2FA dan rekening dapat dibuka', ['count' => $checked]));
    }

    /** @return array{check: string, passed: bool, detail: string} */
    private function files(): array
    {
        $total = 0;
        $broken = [];

        foreach (PrivateFile::query()->lazyById() as $file) {
            $total++;
            $path = Storage::disk($file->disk)->path($file->path);

            if (! is_file($path) || hash_file('sha256', $path) !== $file->sha256) {
                $broken[] = $file->path;
            }
        }

        return $this->result(__('Berkas'), $broken === [], $broken === [] ? __(':count berkas utuh', ['count' => $total])
            : __(':broken dari :total berkas hilang atau berubah: :paths', ['broken' => count($broken), 'total' => $total, 'paths' => implode(', ', array_slice($broken, 0, self::EXAMPLES))]));
    }

    /** @return array{check: string, passed: bool, detail: string} */
    private function budgets(): array
    {
        $count = count($this->ledger->discrepancies());

        return $this->result(__('Saldo anggaran'), $count === 0, $count === 0 ? __('Cocok dengan mutasinya') : __(':count anggaran tidak cocok', ['count' => $count]));
    }

    /** @return array{check: string, passed: bool, detail: string} */
    private function newest(): array
    {
        $latest = DB::table('activity_log')->max('created_at');

        return $this->result(__('Data terakhir'), $latest !== null, $latest === null ? __('Audit trail kosong') : __(':time UTC. Transaksi sesudah waktu ini tidak ikut dipulihkan', ['time' => $latest]));
    }

    /** @return array{check: string, passed: bool, detail: string} */
    private function result(string $check, bool $passed, string $detail): array
    {
        return ['check' => $check, 'passed' => $passed, 'detail' => $detail];
    }
}
