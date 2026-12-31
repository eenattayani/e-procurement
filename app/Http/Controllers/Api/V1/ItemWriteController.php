<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Master\Actions\SaveItem;
use App\Domain\Master\Models\Category;
use App\Domain\Master\Models\Item;
use App\Domain\Master\Models\Unit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ItemWriteController
{
    use ResolvesCodes;

    private const array FIELDS = ['code', 'name', 'category_code', 'unit_code', 'specification', 'reference_price', 'is_active'];

    public function __construct(private readonly SaveItem $save, private readonly ItemController $reader) {}

    public function store(Request $request): JsonResponse
    {
        $item = $this->persist($request, ['is_active' => true]);

        return new JsonResponse(['data' => $this->reader->detail($item)], 201);
    }

    /** Hanya field yang dikirim yang berubah. */
    public function update(Request $request, int $id): JsonResponse
    {
        $item = Item::query()->findOrFail($id);
        $current = $item->only(['code', 'name', 'category_id', 'unit_id', 'specification', 'reference_price', 'is_active']);

        return new JsonResponse(['data' => $this->reader->detail($this->persist($request, $current, $item))]);
    }

    /** @param array<string, mixed> $defaults */
    private function persist(Request $request, array $defaults, ?Item $item = null): Item
    {
        $input = $request->only(self::FIELDS);
        $this->ensureExact($input, ['reference_price' => __('Harga acuan')]);
        $data = [...$defaults, ...$this->resolveCodes($input, ['category' => Category::class, 'unit' => Unit::class])];

        return $this->withCodeErrors(fn (): Item => $this->save->execute($request->user(), $data, $item));
    }
}
