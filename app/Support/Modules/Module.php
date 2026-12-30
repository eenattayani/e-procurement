<?php

namespace App\Support\Modules;

/** Modul opsional yang dapat dimatikan per klien (PRD 9.1). */
enum Module: string
{
    case Planning = 'planning';
    case Tendering = 'tendering';
    case Contract = 'contract';
    case VendorPerformance = 'vendor_performance';
    case RestApi = 'rest_api';

    public function label(): string
    {
        return match ($this) {
            self::Planning => __('Perencanaan Pengadaan'),
            self::Tendering => __('E-Tendering'),
            self::Contract => __('Manajemen Kontrak'),
            self::VendorPerformance => __('Kinerja Vendor'),
            self::RestApi => __('REST API'),
        };
    }

    public function whenDisabled(): string
    {
        return match ($this) {
            self::Planning => __('Alokasi anggaran diisi lewat menu Finance.'),
            self::Tendering => __('Pengadaan bernilai besar memakai RFQ.'),
            self::Contract => __('Pengadaan memakai PO tanpa kontrak.'),
            self::VendorPerformance => __('Penilaian vendor tidak dibuat.'),
            self::RestApi => __('Semua permintaan API ditolak.'),
        };
    }
}
