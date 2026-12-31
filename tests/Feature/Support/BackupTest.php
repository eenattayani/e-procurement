<?php

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Vendor\Models\VendorBankAccount;
use App\Filament\Admin\Pages\BackupStatus;
use App\Support\Backup\BackupHistory;
use App\Support\Files\PrivateFile;
use App\Support\Templates\TemplatedNotification;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    $this->folder = sys_get_temp_dir().'/backup-'.bin2hex(random_bytes(6));
    mkdir($this->folder);
    config(['backup.status_path' => $this->folder]);
});

afterEach(function () {
    array_map(unlink(...), glob($this->folder.'/*') ?: []);
    rmdir($this->folder);
});

/** Baris yang sama dengan tulisan deploy/backup/backup.sh. */
function recordBackup(string $status, int $hoursAgo, string $message = ''): void
{
    $time = now()->subHours($hoursAgo)->utc()->format('Y-m-d\TH:i:s\Z');
    file_put_contents(test()->folder.'/history.jsonl', json_encode(['name' => now()->subHours($hoursAgo)->format('Ymd-His'), 'status' => $status, 'started_at' => $time, 'finished_at' => $time, 'size' => 1048576, 'keep_days' => 30, 'message' => $message])."\n", FILE_APPEND);
}

it('menganggap backup sehat hanya bila yang terbaru berhasil, di luar server, dan masih baru', function (array $runs, ?string $problem) {
    foreach ($runs as $run) {
        recordBackup(...$run);
    }

    $result = app(BackupHistory::class)->problem();
    $problem === null ? expect($result)->toBeNull() : expect($result)->toContain($problem);
})->with([
    'berhasil' => [[['failed', 25, 'Disk penuh'], ['success', 2]], null],
    'belum pernah' => [[], 'Belum ada backup'],
    'gagal' => [[['success', 25], ['failed', 1, 'Database gagal dicadangkan']], 'Database gagal dicadangkan'],
    'hanya lokal' => [[['local_only', 1, 'BACKUP_REMOTE belum diisi']], 'BACKUP_REMOTE belum diisi'],
    'terlambat' => [[['success', 30]], 'sudah lama'],
]);

it('melewati baris riwayat yang rusak', function () {
    recordBackup('success', 1);
    file_put_contents($this->folder.'/history.jsonl', "{\"name\":\"2026\nbukan json\n[]\n{\"name\":\"x\",\"status\":\"lain\"}\n", FILE_APPEND);

    expect(app(BackupHistory::class)->runs())->toHaveCount(1);
});

it('memberi tahu hanya administrator aktif saat backup bermasalah', function () {
    Notification::fake();
    [$admin, $finance, $inactive] = [superAdmin(), internalUser(RoleName::Finance), superAdmin()];
    $inactive->forceFill(['is_active' => false])->save();

    recordBackup('success', 1);
    $this->artisan('backup:check')->assertSuccessful();
    Notification::assertNothingSent();

    recordBackup('failed', 0, 'Pengiriman ke tujuan luar gagal');
    $this->artisan('backup:check')->assertFailed();
    Notification::assertSentTo($admin, TemplatedNotification::class);
    Notification::assertNotSentTo([$finance, $inactive], TemplatedNotification::class);
});

it('memeriksa backup setiap hari hanya di production', function () {
    $event = collect(app(Schedule::class)->events())->sole(fn ($event): bool => str_contains((string) $event->command, 'backup:check'));

    expect($event->runsInEnvironment('production'))->toBeTrue()->and($event->runsInEnvironment('local'))->toBeFalse();
});

it('menampilkan status dan riwayat', function () {
    recordBackup('success', 26);
    recordBackup('failed', 1, 'Berkas <b>gagal</b> dicadangkan');
    actingInAdmin(superAdmin());

    Livewire::test(BackupStatus::class)->assertOk()->assertSee('Backup perlu diperiksa')->assertSee('Terakhir berhasil')->assertSee('1.0 MB')->assertSee('Berkas <b>gagal</b> dicadangkan');
});

it('menampilkan keadaan kosong', function () {
    actingInAdmin(superAdmin());

    Livewire::test(BackupStatus::class)->assertSee('Belum ada riwayat');
});

it('menolak status backup bagi yang tidak berwenang', function (RoleName $role) {
    actingInAdmin(internalUser($role));

    $this->get(BackupStatus::getUrl())->assertForbidden();
})->with([RoleName::Requester, RoleName::ProcurementOfficer, RoleName::Finance]);

it('meluluskan pemulihan yang utuh dan menggagalkan berkas yang berubah atau hilang', function () {
    Storage::fake('private');
    activeVendor();
    $this->artisan('backup:verify-restore')->expectsOutputToContain('Pemulihan lengkap')->assertSuccessful();

    $files = PrivateFile::query()->limit(2)->get();
    Storage::disk('private')->put($files[0]->path, 'berubah');
    Storage::disk('private')->delete($files[1]->path);

    $this->artisan('backup:verify-restore')->expectsOutputToContain('2 dari')->assertFailed();
});

it('menggagalkan pemulihan dengan APP_KEY yang berbeda', function () {
    Storage::fake('private');
    activeVendor();
    expect(VendorBankAccount::query()->count())->toBeGreaterThan(0);
    $original = app('encrypter');
    VendorBankAccount::encryptUsing(new Encrypter(random_bytes(32), 'AES-256-CBC'));

    try {
        $this->artisan('backup:verify-restore')->expectsOutputToContain('APP_KEY')->assertFailed();
    } finally {
        VendorBankAccount::encryptUsing($original);
    }
});
