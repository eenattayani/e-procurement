<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Administration\Models\User;
use App\Domain\Integration\Enums\ApiScope;
use App\Domain\Master\Enums\ItemType;
use App\Domain\Master\Models\Item;
use App\Http\Api\Field;
use App\Http\Api\Filter;
use Illuminate\Database\Eloquent\Builder;

class ItemController extends ReadController
{
    public static function scope(): ApiScope
    {
        return ApiScope::ItemsRead;
    }

    public static function name(): string
    {
        return 'Item';
    }

    public static function label(): string
    {
        return __('Barang dan jasa');
    }

    public static function fields(): array
    {
        return [
            'id' => Field::integer('ID'),
            'code' => Field::text(__('Kode')),
            'name' => Field::text(__('Nama')),
            'type' => Field::enum(ItemType::class, __('Jenis, mengikuti kategorinya')),
            'category_code' => Field::text(__('Kode kategori'), 'category.code'),
            'unit_code' => Field::text(__('Kode satuan'), 'unit.code'),
            'specification' => Field::text(__('Spesifikasi'), nullable: true),
            'reference_price' => Field::money(__('Harga acuan'), nullable: true),
            'is_active' => Field::boolean(__('Aktif')),
            'created_at' => Field::dateTime(__('Dibuat')),
            'updated_at' => Field::dateTime(__('Terakhir diubah')),
        ];
    }

    public static function filters(): array
    {
        return [
            'code' => Filter::exact(__('Kode'), 'code'),
            'is_active' => Filter::boolean(__('Aktif'), 'is_active'),
            'updated_since' => Filter::updatedSince(),
        ];
    }

    protected function query(User $user): Builder
    {
        return Item::query();
    }

    protected function relations(): array
    {
        return ['category', 'unit'];
    }
}
