<?php

namespace App\Domain\Master\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Master\Enums\ItemType;
use App\Domain\Master\Models\Category;
use App\Support\Actions\Action;
use App\Support\Exceptions\BusinessRuleException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class SaveCategory extends Action
{
    /** @param array<string, mixed> $data */
    public function execute(User $actor, array $data, ?Category $category = null): Category
    {
        $this->authorize($actor, $category ? 'update' : 'create', $category ?? Category::class);

        $validated = Validator::make($this->normalizeCode($data), [
            'code' => ['required', ...$this->codeRules(30), Rule::unique(Category::class, 'code')->ignore($category)],
            'name' => ['required', 'string', 'max:150'],
            'type' => ['required', Rule::enum(ItemType::class)],
            'parent_id' => ['nullable', 'integer', Rule::exists('categories', 'id')],
            'is_active' => ['required', 'boolean'],
        ], attributes: ['code' => __('Kode'), 'name' => __('Nama'), 'type' => __('Jenis'), 'parent_id' => __('Kategori induk')])->validate();

        return $this->transact($actor, function () use ($category, $validated): Category {
            // Mengunci semua kategori agar dua perubahan induk bersamaan tidak membentuk lingkaran.
            $all = Category::query()->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $category = $category === null ? new Category : $all->findOrFail($category->id);
            $category->fill(['parent_id' => null, ...$validated]);

            $parent = $category->parent_id === null ? null : $all->findOrFail($category->parent_id);

            for ($node = $parent; $node !== null; $node = $all->get($node->parent_id)) {
                if ($category->exists && $node->is($category)) {
                    throw new BusinessRuleException(__('Kategori tidak dapat menjadi induk bagi dirinya sendiri.'));
                }
            }

            if ($parent !== null && $parent->type !== $category->type) {
                throw new BusinessRuleException(__('Jenis kategori harus sama dengan induknya.'));
            }

            if ($parent !== null && $category->is_active && ! $parent->is_active) {
                throw new BusinessRuleException(__('Kategori induk sudah nonaktif.'));
            }

            if ($category->exists) {
                $children = $all->where('parent_id', $category->id);

                if ($category->isDirty('type') && ($children->isNotEmpty() || $category->items()->exists())) {
                    throw new BusinessRuleException(__('Jenis tidak dapat diubah karena kategori sudah dipakai.'));
                }

                if (! $category->is_active && ($children->where('is_active', true)->isNotEmpty() || $category->items()->where('is_active', true)->exists())) {
                    throw new BusinessRuleException(__('Kategori masih memiliki subkategori atau barang/jasa aktif.'));
                }
            }

            $category->save();

            return $category;
        });
    }
}
