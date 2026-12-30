<?php

namespace App\Support\Templates;

enum TemplateCode: string
{
    case AccountCreated = 'account_created';
    case PasswordChanged = 'password_changed';
    case MfaReset = 'mfa_reset';
    case VendorSubmitted = 'vendor_submitted';
    case VendorRevisionRequested = 'vendor_revision_requested';
    case VendorActivated = 'vendor_activated';
    case VendorDeactivated = 'vendor_deactivated';
    case VendorDocumentSubmitted = 'vendor_document_submitted';
    case VendorDocumentReviewed = 'vendor_document_reviewed';
    case VendorDocumentExpiring = 'vendor_document_expiring';
    case VendorBankSubmitted = 'vendor_bank_submitted';
    case VendorBankChangeRequested = 'vendor_bank_change_requested';
    case VendorBankReviewed = 'vendor_bank_reviewed';

    public function label(): string
    {
        return match ($this) {
            self::AccountCreated => __('Akun baru dibuat'),
            self::PasswordChanged => __('Kata sandi diubah'),
            self::MfaReset => __('2FA direset admin'),
            self::VendorSubmitted => __('Pendaftaran vendor diajukan'),
            self::VendorRevisionRequested => __('Pendaftaran vendor perlu revisi'),
            self::VendorActivated => __('Vendor diaktifkan'),
            self::VendorDeactivated => __('Vendor dinonaktifkan'),
            self::VendorDocumentSubmitted => __('Dokumen vendor diperbarui'),
            self::VendorDocumentReviewed => __('Hasil pemeriksaan dokumen vendor'),
            self::VendorDocumentExpiring => __('Dokumen vendor akan kedaluwarsa'),
            self::VendorBankSubmitted => __('Rekening vendor menunggu verifikasi'),
            self::VendorBankChangeRequested => __('Perubahan rekening vendor diajukan'),
            self::VendorBankReviewed => __('Hasil verifikasi rekening vendor'),
        };
    }

    /** @return array<string, string> Placeholder yang diizinkan dan penjelasannya. */
    public function placeholders(): array
    {
        $common = [
            'nama' => __('Nama penerima'),
            'nama_produk' => __('Nama produk'),
            'nama_perusahaan' => __('Nama perusahaan'),
        ];

        return $common + match ($this) {
            self::AccountCreated => ['email' => __('Email untuk masuk')],
            self::PasswordChanged, self::MfaReset => ['waktu' => __('Waktu kejadian')],
            self::VendorSubmitted => ['vendor' => __('Nama vendor'), 'nomor' => __('Nomor vendor')],
            self::VendorRevisionRequested => ['vendor' => __('Nama vendor'), 'catatan' => __('Catatan petugas')],
            self::VendorActivated => ['vendor' => __('Nama vendor')],
            self::VendorDeactivated => ['vendor' => __('Nama vendor'), 'alasan' => __('Alasan')],
            self::VendorDocumentSubmitted => ['vendor' => __('Nama vendor'), 'nomor' => __('Nomor vendor'), 'jenis' => __('Jenis dokumen')],
            self::VendorDocumentReviewed => ['vendor' => __('Nama vendor'), 'jenis' => __('Jenis dokumen'), 'hasil' => __('Hasil pemeriksaan'), 'catatan' => __('Catatan petugas')],
            self::VendorDocumentExpiring => ['vendor' => __('Nama vendor'), 'jenis' => __('Jenis dokumen'), 'tanggal' => __('Tanggal berakhir'), 'sisa_hari' => __('Sisa hari')],
            self::VendorBankSubmitted => ['vendor' => __('Nama vendor'), 'nomor' => __('Nomor vendor')],
            self::VendorBankChangeRequested => ['vendor' => __('Nama vendor'), 'rekening' => __('Bank dan empat angka terakhir rekening')],
            self::VendorBankReviewed => ['vendor' => __('Nama vendor'), 'rekening' => __('Bank dan empat angka terakhir rekening'), 'hasil' => __('Hasil pemeriksaan'), 'catatan' => __('Catatan petugas')],
        };
    }

    public function defaultSubject(): string
    {
        return match ($this) {
            self::AccountCreated => 'Akun {{ nama_produk }} Anda',
            self::PasswordChanged => 'Kata sandi {{ nama_produk }} Anda diubah',
            self::MfaReset => '2FA akun {{ nama_produk }} Anda direset',
            self::VendorSubmitted => 'Pendaftaran vendor {{ vendor }} menunggu pemeriksaan',
            self::VendorRevisionRequested => 'Pendaftaran {{ vendor }} perlu diperbaiki',
            self::VendorActivated => '{{ vendor }} sudah menjadi vendor aktif',
            self::VendorDeactivated => 'Status vendor {{ vendor }} dinonaktifkan',
            self::VendorDocumentSubmitted => '{{ vendor }} memperbarui dokumen {{ jenis }}',
            self::VendorDocumentReviewed => 'Dokumen {{ jenis }}: {{ hasil }}',
            self::VendorDocumentExpiring => 'Dokumen {{ jenis }} berakhir {{ tanggal }}',
            self::VendorBankSubmitted => 'Rekening vendor {{ vendor }} menunggu verifikasi',
            self::VendorBankChangeRequested => 'Perubahan rekening {{ vendor }} diajukan',
            self::VendorBankReviewed => 'Rekening {{ rekening }}: {{ hasil }}',
        };
    }

    public function defaultBody(): string
    {
        return match ($this) {
            self::AccountCreated => "Halo {{ nama }},\n\nAkun Anda di {{ nama_produk }} {{ nama_perusahaan }} sudah dibuat. Masuk dengan email {{ email }}.\n\nBuat kata sandi lewat tombol di bawah. Tautan berlaku 60 menit. Bila sudah lewat, gunakan \"Lupa kata sandi\" di halaman masuk.",
            self::PasswordChanged => "Halo {{ nama }},\n\nKata sandi akun Anda diubah pada {{ waktu }}. Bila bukan Anda yang melakukannya, segera hubungi administrator.",
            self::MfaReset => "Halo {{ nama }},\n\nAdministrator mereset autentikasi dua langkah akun Anda pada {{ waktu }}. Aktifkan kembali saat Anda masuk. Bila Anda tidak memintanya, segera hubungi administrator.",
            self::VendorSubmitted => "Halo {{ nama }},\n\n{{ vendor }} ({{ nomor }}) mengajukan pendaftaran. Periksa dokumennya, lalu aktifkan atau minta perbaikan.",
            self::VendorRevisionRequested => "Halo {{ nama }},\n\nPendaftaran {{ vendor }} perlu diperbaiki.\n\nCatatan: {{ catatan }}\n\nPerbaiki datanya di portal vendor, lalu ajukan kembali.",
            self::VendorActivated => "Halo {{ nama }},\n\nPendaftaran {{ vendor }} sudah disetujui. Perusahaan Anda kini dapat diundang dalam pengadaan {{ nama_perusahaan }}.",
            self::VendorDeactivated => "Halo {{ nama }},\n\nStatus {{ vendor }} sebagai vendor {{ nama_perusahaan }} dinonaktifkan.\n\nAlasan: {{ alasan }}",
            self::VendorDocumentSubmitted => "Halo {{ nama }},\n\n{{ vendor }} ({{ nomor }}) mengunggah dokumen {{ jenis }} yang perlu diperiksa.",
            self::VendorDocumentReviewed => "Halo {{ nama }},\n\nDokumen {{ jenis }} milik {{ vendor }} sudah diperiksa. Hasil: {{ hasil }}.\n\nCatatan: {{ catatan }}",
            self::VendorDocumentExpiring => "Halo {{ nama }},\n\nDokumen {{ jenis }} milik {{ vendor }} berakhir pada {{ tanggal }} ({{ sisa_hari }} hari lagi). Unggah penggantinya di portal vendor. Vendor dengan dokumen wajib yang kedaluwarsa tidak dapat diundang atau menerima PO baru.",
            self::VendorBankSubmitted => "Halo {{ nama }},\n\nRekening bank {{ vendor }} ({{ nomor }}) perlu diverifikasi. Cocokkan dengan bukti rekening, dan hubungi vendor lewat kontak yang sudah dikenal bila ini perubahan.",
            self::VendorBankChangeRequested => "Halo {{ nama }},\n\nAda pengajuan rekening baru untuk {{ vendor }}: {{ rekening }}. Rekening lama tetap dipakai sampai rekening baru diverifikasi. Bila Anda tidak mengenali perubahan ini, segera hubungi {{ nama_perusahaan }}.",
            self::VendorBankReviewed => "Halo {{ nama }},\n\nRekening {{ rekening }} milik {{ vendor }} sudah diperiksa. Hasil: {{ hasil }}.\n\nCatatan: {{ catatan }}",
        };
    }

    /** Pesan yang memuat tautan rahasia hanya dikirim lewat email. */
    public function storesInDatabase(): bool
    {
        return $this !== self::AccountCreated;
    }
}
