<?php

namespace App\Support;

/** Versi produk menurut Semantic Versioning. Harus sama dengan versi teratas di CHANGELOG.md. */
final class Version
{
    public const string CURRENT = '0.7.0';

    /**
     * Sama dengan aturan ^ milik Composer: perubahan yang tidak merusak masih diterima.
     * Sebelum 1.0, kenaikan angka kedua boleh merusak.
     */
    public static function satisfies(string $minimum, string $current = self::CURRENT): bool
    {
        [$major, $minor] = array_map(intval(...), explode('.', $minimum.'.0'));
        $limit = $major > 0 ? ($major + 1).'.0.0' : '0.'.($minor + 1).'.0';

        return version_compare($current, $minimum, '>=') && version_compare($current, $limit, '<');
    }
}
