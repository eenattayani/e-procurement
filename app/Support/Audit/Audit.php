<?php

namespace App\Support\Audit;

use Illuminate\Database\Eloquent\Model;

/** Pencatatan peristiwa yang bukan perubahan atribut satu model. */
final class Audit
{
    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     * @param  array<string, mixed>  $properties
     */
    public static function record(string $event, ?Model $subject = null, array $old = [], array $new = [], array $properties = []): void
    {
        $logger = activity()->event($event)->withProperties($properties);

        if ($subject !== null) {
            $logger->performedOn($subject);
        }

        if ($old !== [] || $new !== []) {
            $logger->withChanges(['old' => $old, 'attributes' => $new]);
        }

        $logger->log($event);
    }
}
