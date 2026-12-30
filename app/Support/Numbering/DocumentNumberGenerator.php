<?php

namespace App\Support\Numbering;

use App\Support\Settings\Settings;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Menerbitkan nomor dokumen yang unik dan aman dari akses bersamaan.
 * Dipanggil terakhir di dalam transaksi Action agar kunci baris singkat.
 */
class DocumentNumberGenerator
{
    public function __construct(private readonly Settings $settings) {}

    public function next(DocumentType $type): string
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Nomor dokumen hanya boleh diterbitkan di dalam transaksi database.');
        }

        $now = Date::now($this->settings->timezone());
        $format = DocumentNumberFormat::query()->where('document_type', $type)->firstOrFail();
        $keys = ['document_type' => $type->value, 'period_key' => $format->reset_period->key($now)];

        // Upsert langsung mengambil kunci eksklusif, sehingga dua proses pertama
        // di periode baru tidak saling mengunci seperti pada insertOrIgnore.
        DB::table('document_sequences')->upsert(
            [[...$keys, 'last_number' => 0, 'created_at' => now(), 'updated_at' => now()]],
            ['document_type', 'period_key'],
            ['updated_at'],
        );

        $sequence = (int) DB::table('document_sequences')->where($keys)->lockForUpdate()->value('last_number');

        // Nomor yang pernah terbit dilewati, misalnya setelah periode reset diubah.
        do {
            $number = $format->render(++$sequence, $now);
        } while (DB::table('issued_document_numbers')->insertOrIgnore([
            'document_type' => $type->value, 'number' => $number, 'issued_at' => now(),
        ]) === 0);

        DB::table('document_sequences')->where($keys)->update(['last_number' => $sequence, 'updated_at' => now()]);

        return $number;
    }
}
