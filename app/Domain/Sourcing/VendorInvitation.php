<?php

namespace App\Domain\Sourcing;

use App\Domain\Master\Models\Category;
use App\Domain\Vendor\Models\Vendor;
use App\Domain\Vendor\VendorEligibility;
use App\Support\Exceptions\BusinessRuleException;
use Illuminate\Database\Eloquent\Builder;

/** Vendor yang boleh diundang: layak menurut VendorEligibility dan bidang usahanya sesuai isi paket (M07). */
class VendorInvitation
{
    public function __construct(private readonly VendorEligibility $eligibility) {}

    /**
     * @param  list<int>  $categoryIds  Kategori item paket
     * @return Builder<Vendor>
     */
    public function candidates(array $categoryIds): Builder
    {
        return $this->eligibility->apply(Vendor::query())
            ->whereHas('categories', fn (Builder $query) => $query->whereIn('categories.id', $this->accepted($categoryIds)));
    }

    /** @param list<int> $categoryIds */
    public function ensureInvitable(Vendor $vendor, array $categoryIds): void
    {
        $this->eligibility->ensureEligible($vendor);

        if (! $vendor->categories()->whereIn('categories.id', $this->accepted($categoryIds))->exists()) {
            throw new BusinessRuleException(__('Bidang usaha :name tidak sesuai dengan kategori item paket ini.', ['name' => $vendor->name]));
        }
    }

    /**
     * Vendor yang terdaftar di kategori induk juga melayani kategori turunannya.
     *
     * @param  list<int>  $categoryIds
     * @return list<int>
     */
    private function accepted(array $categoryIds): array
    {
        $parents = Category::query()->whereKey($categoryIds)->whereNotNull('parent_id')->pluck('parent_id')->all();

        return array_values(array_unique(array_map(intval(...), [...$categoryIds, ...$parents])));
    }
}
