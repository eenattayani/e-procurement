<?php

namespace App\Support\Demo;

use App\Support\Exceptions\BusinessRuleException;
use App\Support\Settings\Settings;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** Aturan instalasi peragaan (PRD 7). Hanya berlaku bila DEMO_MODE=true. */
class DemoMode
{
    /** Dalam UTC, sama dengan 02.00 WIB. */
    public const string RESET_AT = '19:00';

    public const string MARKER_TABLE = 'demo_markers';

    private const string ACCOUNT_DOMAIN = '@demo.test';

    private bool $isSeeding = false;

    public function __construct(private readonly Settings $settings) {}

    public function isEnabled(): bool
    {
        return (bool) config('demo.enabled');
    }

    /** Akun bersama yang diumumkan ke calon pengguna. Akun yang dibuat pengunjung sendiri tidak dibatasi. */
    public function protects(?Model $account): bool
    {
        return $this->isEnabled() && ! $this->isSeeding && $account !== null && Str::endsWith((string) $account->getAttribute('email'), self::ACCOUNT_DOMAIN);
    }

    public function ensureCredentialsMayChange(Model $account): void
    {
        if ($this->protects($account)) {
            throw new BusinessRuleException(__('Kata sandi dan 2FA akun demo tidak dapat diubah.'));
        }
    }

    /**
     * Seeder menetapkan kata sandi akun demo, jadi perlindungannya ditunda selama seeder berjalan.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function whileSeeding(Closure $callback): mixed
    {
        $this->isSeeding = true;

        try {
            return $callback();
        } finally {
            $this->isSeeding = false;
        }
    }

    /** Menandai database sebagai hasil DemoSeeder, agar reset tidak pernah menghapus database klien. */
    public function mark(): void
    {
        if (DB::table(self::MARKER_TABLE)->doesntExist()) {
            DB::table(self::MARKER_TABLE)->insert(['created_at' => now()]);
        }
    }

    /** Benar hanya untuk database hasil DemoSeeder, atau yang belum berisi akun sama sekali. */
    public function canReset(): bool
    {
        if (Schema::hasTable(self::MARKER_TABLE) && DB::table(self::MARKER_TABLE)->exists()) {
            return true;
        }

        foreach (['users', 'vendors'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                return false;
            }
        }

        return true;
    }

    public function resetTime(): string
    {
        return now('UTC')->setTimeFromTimeString(self::RESET_AT)->timezone($this->settings->timezone())->format('H.i T');
    }
}
