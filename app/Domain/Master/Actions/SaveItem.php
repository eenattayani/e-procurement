<?php

namespace App\Domain\Master\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Master\Models\Category;
use App\Domain\Master\Models\Item;
use App\Domain\Master\Models\Unit;
use App\Support\Actions\Action;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SaveItem extends Action
{
    /** @param array<string, mixed> $data */
    public function execute(User $actor, array $data, ?Item $item = null): Item
    {
        $this->authorize($actor, $item ? 'update' : 'create', $item ?? Item::class);

        $validated = Validator::make($this->normalizeCode($data), [
            'code' => ['required', ...$this->codeRules(50), Rule::unique(Item::class, 'code')->ignore($item)],
            'name' => ['required', 'string', 'max:255'],
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')],
            'unit_id' => ['required', 'integer', Rule::exists('units', 'id')],
            'specification' => ['nullable', 'string', 'max:5000'],
            'reference_price' => ['nullable', 'numeric', 'decimal:0,2', 'between:0,9999999999999999'],
            'is_active' => ['required', 'boolean'],
        ], attributes: [
            'code' => __('Kode'), 'name' => __('Nama'), 'category_id' => __('Kategori'), 'unit_id' => __('Satuan'),
            'specification' => __('Spesifikasi'), 'reference_price' => __('Harga acuan'),
        ])->validate();

        return $this->transact($actor, function () use ($item, $validated): Item {
            $category = Category::query()->sharedLock()->findOrFail($validated['category_id']);
            $unit = Unit::query()->sharedLock()->findOrFail($validated['unit_id']);
            $item = $item === null ? new Item : Item::query()->lockForUpdate()->findOrFail($item->id);

            if ($validated['is_active']) {
                $inactive = array_filter([
                    'category_id' => $category->is_active ? null : __('Kategori sudah nonaktif.'),
                    'unit_id' => $unit->is_active ? null : __('Satuan sudah nonaktif.'),
                ]);

                if ($inactive !== []) {
                    throw ValidationException::withMessages($inactive);
                }
            }

            $item->fill($validated)->forceFill(['type' => $category->type])->save();

            return $item;
        });
    }
}
