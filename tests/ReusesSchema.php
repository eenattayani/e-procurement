<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Mempercepat test berulang di lokal. Aktif hanya dengan TEST_REUSE_SCHEMA=1.
 *
 * Skema dipakai ulang bila sidik jari berkas migrasinya sama. Isinya tetap dikosongkan dan diisi ulang
 * di awal setiap proses, sehingga test selalu mulai dari data referensi yang bersih.
 */
trait ReusesSchema
{
    protected function reuseSchema(): void
    {
        // Uji akses bersamaan memakai database dasar bersama dan mengelola isinya sendiri.
        $refreshes = in_array(RefreshDatabase::class, class_uses_recursive(static::class), true);

        if (! $refreshes || RefreshDatabaseState::$migrated || ! filter_var(getenv('TEST_REUSE_SCHEMA'), FILTER_VALIDATE_BOOLEAN)) {
            return;
        }

        $database = (string) DB::connection()->getDatabaseName();

        if (! str_starts_with($database, 'eprocurement_test')) {
            throw new RuntimeException("Bukan database test: {$database}");
        }

        $fingerprint = $this->migrationFingerprint();
        $recorded = DB::scalar("select table_comment from information_schema.tables where table_schema = ? and table_name = 'migrations'", [$database]);

        if ($recorded === $fingerprint) {
            $this->emptyTables($database);
            $this->artisan('db:seed', ['--force' => true]);
        } else {
            $this->artisan('migrate:fresh', ['--force' => true, '--seed' => true]);
            DB::statement("alter table migrations comment = '{$fingerprint}'");
        }

        $this->app[Kernel::class]->setArtisan(null);
        RefreshDatabaseState::$migrated = true;
    }

    private function migrationFingerprint(): string
    {
        $files = glob(database_path('migrations/*.php')) ?: [];

        return hash('sha256', implode('|', array_map(fn (string $file): string => basename($file).':'.hash_file('sha256', $file), $files)));
    }

    private function emptyTables(string $database): void
    {
        Schema::withoutForeignKeyConstraints(function () use ($database): void {
            foreach (array_diff(Schema::getTableListing($database, schemaQualified: false), ['migrations']) as $table) {
                if (DB::table($table)->exists()) {
                    DB::table($table)->truncate();
                }
            }
        });
    }
}
