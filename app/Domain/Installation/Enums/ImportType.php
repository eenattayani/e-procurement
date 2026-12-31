<?php

namespace App\Domain\Installation\Enums;

use App\Domain\Administration\Models\Division;
use App\Domain\Administration\Models\User;
use App\Domain\Budget\Models\Budget;
use App\Domain\Installation\Imports\BudgetImporter;
use App\Domain\Installation\Imports\DivisionImporter;
use App\Domain\Installation\Imports\Importer;
use App\Domain\Installation\Imports\ItemImporter;
use App\Domain\Installation\Imports\UserImporter;
use App\Domain\Installation\Imports\VendorImporter;
use App\Domain\Master\Models\Item;
use App\Domain\Vendor\Models\Vendor;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;

/** Data awal yang dapat diimpor dari Excel (PRD 9.2). Urutannya mengikuti ketergantungan datanya. */
enum ImportType: string
{
    case Divisions = 'divisions';
    case Users = 'users';
    case Items = 'items';
    case Vendors = 'vendors';
    case Budgets = 'budgets';

    public function label(): string
    {
        return match ($this) {
            self::Divisions => __('Divisi'),
            self::Users => __('Pengguna'),
            self::Items => __('Barang dan jasa'),
            self::Vendors => __('Vendor'),
            self::Budgets => __('Anggaran'),
        };
    }

    public function importer(): Importer
    {
        return app(match ($this) {
            self::Divisions => DivisionImporter::class,
            self::Users => UserImporter::class,
            self::Items => ItemImporter::class,
            self::Vendors => VendorImporter::class,
            self::Budgets => BudgetImporter::class,
        });
    }

    /** Pembuatan akun melakukan hash kata sandi, sehingga jauh lebih lambat per baris. */
    public function maxRows(): int
    {
        return in_array($this, [self::Users, self::Vendors], true) ? 500 : 1000;
    }

    /** Hak impor sama dengan hak membuat datanya satu per satu. */
    public function isAllowedFor(Authenticatable $actor): bool
    {
        return Gate::forUser($actor)->allows('create', match ($this) {
            self::Divisions => Division::class,
            self::Users => User::class,
            self::Items => Item::class,
            self::Vendors => Vendor::class,
            self::Budgets => Budget::class,
        });
    }

    /** @return array<string, string> */
    public static function optionsFor(Authenticatable $actor): array
    {
        $allowed = array_filter(self::cases(), fn (self $type): bool => $type->isAllowedFor($actor));

        return array_column(array_map(fn (self $type): array => [$type->value, $type->label()], $allowed), 1, 0);
    }
}
