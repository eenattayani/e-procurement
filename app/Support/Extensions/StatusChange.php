<?php

namespace App\Support\Extensions;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Queue\SerializesModels;

/** Satu perubahan status dokumen. Susunannya bagian dari kontrak Extensions, jadi hanya boleh ditambah. */
final readonly class StatusChange
{
    use SerializesModels;

    /**
     * @param  string  $event  Kode peristiwa di audit, misalnya `requisition.approved`
     * @param  Model|null  $actor  Null bila dijalankan jadwal
     */
    public function __construct(public Model $document, public string $from, public string $to, public string $event, public ?Model $actor) {}

    /** Kode jenis dokumen yang tidak berubah walau kelasnya dipindah, misalnya `purchase_order`. */
    public function type(): string
    {
        return $this->document->getMorphClass();
    }
}
