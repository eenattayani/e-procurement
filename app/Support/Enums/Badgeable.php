<?php

namespace App\Support\Enums;

/** Status yang tampil sebagai badge berwarna dengan teks. */
interface Badgeable
{
    public function label(): string;

    public function color(): string;
}
