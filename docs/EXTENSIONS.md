# Extensions: kode khusus klien

Dibaca pengembang yang menambah kebutuhan satu klien yang tidak dapat dipenuhi lewat pengaturan. Kode inti tetap sama untuk semua klien, sehingga pembaruan versi tidak menimpa pekerjaan ini.

Coba pengaturan, matriks persetujuan, field tambahan, template, dan modul opsional lebih dulu. Extension hanya untuk sisanya.

## Memasang

1. Buat `app/Extensions/<Klien>/<Klien>ServiceProvider.php`, turunan `App\Support\Extensions\ExtensionServiceProvider`.
2. Daftarkan di `.env`: `EXTENSION_PROVIDERS=App\Extensions\Contoh\ContohServiceProvider`. Pisahkan dengan koma bila lebih dari satu.
3. Jalankan `php artisan optimize:clear`, lalu mulai ulang worker antrean.

```php
namespace App\Extensions\Contoh;

use App\Support\Extensions\ExtensionServiceProvider;
use App\Support\Settings\SettingDefinition;
use App\Support\Settings\SettingGroup;
use App\Support\Settings\SettingType;

class ContohServiceProvider extends ExtensionServiceProvider
{
    protected function coreVersion(): string
    {
        return '1.0.0';
    }

    protected function extend(): void
    {
        $this->addSettings(new SettingDefinition('contoh.wajib_proyek', SettingType::Boolean, SettingGroup::Extension, 'Wajibkan kode proyek', false, ['boolean']));
        $this->guardTransitions(ProjectCodeGuard::class);
        $this->onStatusChanged(SendOrderToErp::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Migrations');
    }
}
```

`extend()` menggantikan `register()`. `boot()` dipakai seperti service provider Laravel biasa, termasuk untuk migrasi, perintah artisan, dan jadwal.

## Titik sambung

| Kebutuhan | Cara |
|---|---|
| Bereaksi setelah status dokumen berubah, misalnya mengirim PO ke ERP | `onStatusChanged(Listener::class)` |
| Menolak perubahan status dengan syarat tambahan | `guardTransitions(Guard::class)` |
| Menambah pengaturan | `addSettings(...)`. Tampil di tab Penyesuaian dan ikut profil konfigurasi, kecuali yang bertipe rahasia |
| Menambah laporan | `addReports(Laporan::class)`, turunan `App\Domain\Reporting\Report`. Layar dan ekspornya tersedia otomatis |
| Menyimpan data sendiri | Migrasi di folder Extension dengan awalan tabel `ext_<klien>_`. Jangan mengubah tabel inti |

### Peristiwa `DocumentStatusChanged`

Dikirim setelah transaksi tersimpan. Transaksi yang dibatalkan tidak mengirim apa pun. `$event->change` berisi:

| Isi | Keterangan |
|---|---|
| `type()` | `vendor`, `procurement_plan`, `purchase_requisition`, `sourcing_package`, `purchase_order`, `contract`, `receipt`, `invoice`, atau `vendor_evaluation` |
| `document` | Model dokumennya |
| `from`, `to` | Nilai enum status, misalnya `draft` dan `submitted` |
| `event` | Kode peristiwa di audit, misalnya `requisition.submitted` |
| `actor` | Pelaku. Null bila dijalankan jadwal |

Pembuatan draft tidak mengirim peristiwa. Pendengar yang memanggil sistem lain sebaiknya mengimplementasikan `ShouldQueue`, agar gangguan di sana tidak tampil sebagai galat kepada pengguna yang perubahannya sudah tersimpan.

### Penjaga `TransitionGuard`

```php
class ProjectCodeGuard implements TransitionGuard
{
    public function check(StatusChange $change): void
    {
        if ($change->document instanceof PurchaseRequisition && $change->to === 'submitted' && ! str_starts_with($change->document->title, 'PRJ-')) {
            throw new BusinessRuleException('Judul PR harus diawali kode proyek.');
        }
    }
}
```

Penjaga berjalan di dalam transaksi, sebelum status disimpan. Melempar `BusinessRuleException` membatalkan seluruh aksi dan pesannya tampil ke pengguna. Penjaga hanya dapat menambah syarat, tidak dapat melonggarkan aturan inti. Penjaga juga berlaku untuk jadwal otomatis, dan tidak boleh memanggil layanan luar karena baris database sedang terkunci.

## Aturan

- Mengubah data inti hanya lewat Action di `app/Domain/*/Actions`, agar hak, audit, dan kunci tetap berlaku.
- Jangan mengubah berkas di luar `app/Extensions/<Klien>` dan `.env`. Bila titik sambungnya kurang, tambahkan titik sambung umum di kode inti tanpa menyebut nama klien.
- Sertakan test di `tests/Extensions/<Klien>`.

## Versi

Produk memakai versi semantik. Versi yang berjalan ada di `App\Support\Version::CURRENT` dan perubahannya di [CHANGELOG.md](../CHANGELOG.md).

`coreVersion()` menyatakan versi inti saat Extension terakhir diuji. Extension untuk `1.2.0` diterima sampai sebelum `2.0.0`. Sebelum 1.0, Extension untuk `0.7.0` hanya diterima sampai sebelum `0.8.0`. Di luar itu aplikasi berhenti dengan pesan yang menyebut Extension-nya.

Yang dijamin tetap selama versi mayor yang sama: metode di `ExtensionServiceProvider`, isi `StatusChange`, `TransitionGuard`, `SettingDefinition`, dan metode abstrak `Report`. Kelas lain dapat berubah kapan saja.

Contoh lengkap yang selalu diuji ada di `tests/Fixtures/Extensions`.
