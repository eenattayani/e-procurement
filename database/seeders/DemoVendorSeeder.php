<?php

namespace Database\Seeders;

use App\Domain\Administration\Actions\ChangeOwnPassword;
use App\Domain\Administration\Models\User;
use App\Domain\Master\Models\Category;
use App\Domain\Vendor\Actions\ActivateVendor;
use App\Domain\Vendor\Actions\DeactivateVendor;
use App\Domain\Vendor\Actions\ProposeVendorBlacklist;
use App\Domain\Vendor\Actions\RegisterVendor;
use App\Domain\Vendor\Actions\RequestVendorRevision;
use App\Domain\Vendor\Actions\ReviewVendorBankAccount;
use App\Domain\Vendor\Actions\ReviewVendorDocument;
use App\Domain\Vendor\Actions\SaveVendor;
use App\Domain\Vendor\Actions\SaveVendorUser;
use App\Domain\Vendor\Actions\SetVendorAvl;
use App\Domain\Vendor\Actions\SubmitVendorBankAccount;
use App\Domain\Vendor\Actions\SubmitVendorDocument;
use App\Domain\Vendor\Actions\SubmitVendorForVerification;
use App\Domain\Vendor\Models\Vendor;
use App\Domain\Vendor\Models\VendorDocument;
use App\Domain\Vendor\Models\VendorDocumentType;
use App\Domain\Vendor\Models\VendorUser;
use Carbon\CarbonInterface;
use Illuminate\Auth\Events\Verified;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Date;

/** Dipanggil DemoSeeder. Waktu dimundurkan agar riwayat dan masa berlaku terlihat wajar. */
class DemoVendorSeeder extends Seeder
{
    /** Nama, kategori, kota, dan keadaan akhir. Nomor urutnya menjadi alamat akun vendorNN@demo.test. */
    private const array VENDORS = [
        ['PT Fiktif Kertas Makmur', ['ATK'], 'Jakarta', 'avl'],
        ['PT Fiktif Solusi Komputer', ['TI', 'JTI'], 'Jakarta', 'avl'],
        ['CV Fiktif Mebel Rapi', ['FURN'], 'Semarang', 'active'],
        ['PT Fiktif Aman Kerja', ['APD'], 'Surabaya', 'active'],
        ['CV Fiktif Cahaya Listrik', ['LIST'], 'Bandung', 'active'],
        ['PT Fiktif Bersih Selalu', ['BERSIH', 'JBERSIH'], 'Jakarta', 'expiring'],
        ['PT Fiktif Rawat Gedung', ['JPELIHARA'], 'Tangerang', 'expired'],
        ['PT Fiktif Awan Data', ['JTI'], 'Yogyakarta', 'bank_change'],
        ['PT Fiktif Mitra Audit', ['JPROF'], 'Jakarta', 'blacklist_proposed'],
        ['CV Fiktif Alat Kantor', ['ATK', 'FURN'], 'Bekasi', 'inactive'],
        ['PT Fiktif Jaringan Prima', ['TI'], 'Depok', 'verification'],
        ['CV Fiktif Teknik Jaya', ['LIST', 'JPELIHARA'], 'Malang', 'ready'],
        ['PT Fiktif Pelindung Diri', ['APD'], 'Bogor', 'revision'],
        ['CV Fiktif Taman Asri', ['JBERSIH'], 'Bandung', 'complete_draft'],
        ['PT Fiktif Usaha Baru', [], '', 'registered'],
    ];

    private User $officer;

    private User $finance;

    public function run(User $officer, User $manager, User $finance, string $password): void
    {
        $this->officer = $officer;
        $this->finance = $finance;
        $now = Date::now();

        try {
            foreach (self::VENDORS as $index => [$name, $categories, $city, $scenario]) {
                $isNew = in_array($scenario, ['verification', 'ready', 'revision', 'complete_draft', 'registered'], true);
                $this->at($now->copy()->subDays($isNew ? 15 - $index : 330 - $index * 20));

                $owner = $this->register($index + 1, $name, $password);

                if ($scenario === 'registered') {
                    continue;
                }

                $this->complete($owner, $index + 1, $categories, $city, $this->permitExpiry($scenario, $now));

                if ($scenario === 'complete_draft') {
                    continue;
                }

                app(SubmitVendorForVerification::class)->execute($owner, $owner->vendor);
                $this->at(Date::now()->addDay());
                $this->finish($owner->vendor, $owner, $scenario, $manager, $now);
            }

            Date::setTestNow();
            $this->staffAccount($password);
        } finally {
            Date::setTestNow();
        }
    }

    private function at(CarbonInterface $time): void
    {
        Date::setTestNow($time);
    }

    private function permitExpiry(string $scenario, CarbonInterface $now): string
    {
        $date = match ($scenario) {
            'expired' => $now->copy()->subDays(10),
            'expiring' => $now->copy()->addDays(25),
            default => $now->copy()->addYears(2),
        };

        return $date->toDateString();
    }

    private function register(int $number, string $name, string $password): VendorUser
    {
        $owner = app(RegisterVendor::class)->execute([
            'company_name' => $name, 'name' => sprintf('Kontak Vendor %02d', $number), 'email' => sprintf('vendor%02d@demo.test', $number), 'password' => $password,
        ]);
        $owner->markEmailAsVerified();
        event(new Verified($owner));

        return $owner;
    }

    /** @param list<string> $categories */
    private function complete(VendorUser $owner, int $number, array $categories, string $city, string $permitExpiry): void
    {
        $vendor = $owner->vendor;

        app(SaveVendor::class)->execute($owner, [
            'npwp' => sprintf('%016d', $number), 'nib' => sprintf('%013d', $number), 'address' => "Jalan Fiktif No. {$number}", 'city' => $city, 'province' => 'Provinsi Contoh',
            'postal_code' => '10000', 'phone' => sprintf('021-5550-%04d', $number), 'categories' => Category::query()->whereIn('code', $categories)->pluck('id')->all(),
        ], $vendor);

        foreach (VendorDocumentType::query()->mandatory()->get() as $type) {
            app(SubmitVendorDocument::class)->execute($owner, $vendor, [
                'type_id' => $type->id, 'number' => sprintf('CONTOH/%s/%03d', $type->code, $number), 'expires_at' => $type->has_expiry ? $permitExpiry : null,
                'file' => $this->pdf("{$type->name} - {$vendor->name}"),
            ]);
        }

        app(SubmitVendorBankAccount::class)->execute($owner, $vendor, [
            'bank_name' => 'Bank Contoh', 'branch' => $city, 'account_number' => sprintf('000%07d', $number), 'account_holder' => $vendor->name, 'file' => $this->pdf("Bukti rekening - {$vendor->name}"),
        ]);
    }

    private function finish(Vendor $vendor, VendorUser $owner, string $scenario, User $manager, CarbonInterface $now): void
    {
        $documents = $vendor->documents()->get();

        if ($scenario === 'verification') {
            app(ReviewVendorDocument::class)->execute($this->officer, $documents->firstOrFail(), true);

            return;
        }

        if ($scenario === 'revision') {
            app(ReviewVendorDocument::class)->execute($this->officer, $documents->firstOrFail(), false, 'Nama pada dokumen berbeda dengan nama perusahaan.');
            app(RequestVendorRevision::class)->execute($this->officer, $vendor, 'Unggah ulang dokumen NPWP yang sesuai dengan nama perusahaan.');

            return;
        }

        $documents->each(fn (VendorDocument $document) => app(ReviewVendorDocument::class)->execute($this->officer, $document, true));
        app(ReviewVendorBankAccount::class)->execute($this->finance, $vendor->bankAccounts()->firstOrFail(), true);

        if ($scenario === 'ready') {
            return;
        }

        app(ActivateVendor::class)->execute($manager, $vendor);
        $this->at($now->copy()->subDays(5));

        match ($scenario) {
            'avl' => app(SetVendorAvl::class)->execute($manager, $vendor, true),
            'inactive' => app(DeactivateVendor::class)->execute($manager, $vendor, 'Perusahaan sedang menghentikan kegiatan sementara.'),
            'bank_change' => app(SubmitVendorBankAccount::class)->execute($owner, $vendor, [
                'bank_name' => 'Bank Contoh Lain', 'account_number' => '0009999999', 'account_holder' => $vendor->name, 'file' => $this->pdf("Rekening baru - {$vendor->name}"),
            ]),
            'blacklist_proposed' => app(ProposeVendorBlacklist::class)->execute($this->officer, $vendor, [
                'reason' => 'Tiga kali terlambat menyerahkan hasil pekerjaan (contoh).', 'starts_at' => $now->toDateString(), 'ends_at' => $now->copy()->addYear()->toDateString(),
            ]),
            default => null,
        };
    }

    private function staffAccount(string $password): void
    {
        $owner = VendorUser::query()->with('vendor')->where('email', 'vendor01@demo.test')->firstOrFail();
        $staff = app(SaveVendorUser::class)->execute($owner, $owner->vendor, ['name' => 'Staf Vendor 01', 'email' => 'vendor01.staf@demo.test', 'role' => 'staff', 'is_active' => true]);
        $staff->markEmailAsVerified();
        app(ChangeOwnPassword::class)->execute($staff, $password);
    }

    /** PDF satu halaman yang sah agar dapat dibuka saat peragaan. */
    private function pdf(string $text): UploadedFile
    {
        $text = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
        $stream = "BT /F1 16 Tf 60 760 Td (DOKUMEN CONTOH - FIKTIF) Tj 0 -28 Td /F1 12 Tf ({$text}) Tj ET";
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 5 0 R >> >> /Contents 4 0 R >>',
            '<< /Length '.strlen($stream)." >>\nstream\n{$stream}\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];
        $pdf = "%PDF-1.4\n";
        $offsets = '';

        foreach ($objects as $index => $object) {
            $offsets .= sprintf("%010d 00000 n \n", strlen($pdf));
            $pdf .= ($index + 1)." 0 obj\n{$object}\nendobj\n";
        }

        $xref = strlen($pdf);
        $pdf .= "xref\n0 6\n0000000000 65535 f \n{$offsets}trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF";

        return UploadedFile::fake()->createWithContent('dokumen-contoh.pdf', $pdf);
    }
}
