<?php

namespace Lunar\Core\Actions\Products;

use Illuminate\Support\Str;
use Lunar\Core\Contracts\Actions\Products\MapsVariantsToProductOptions;
use Lunar\Core\Utils\Arr;

/**
 * Compute the variant-permutation table for a product given its current
 * option-value selection and existing variants. The result is what the
 * Filament "product options" widget renders; consumers can call it from
 * any UI/CLI/API surface.
 *
 * @phpstan-type Variant array{id?: int|null, sku?: string|null, price?: float|int, stock?: int, values: array<string, string>}
 * @phpstan-type VariantPermutation array{key: string, variant_id: int|null, copied_id: int|null, sku: string|null, price: float|int, stock: int, values: array<string, string>}
 */
class MapVariantsToProductOptions implements MapsVariantsToProductOptions
{
    /**
     * @param  array<string, array<int, string>>  $options
     * @param  array<int, Variant>  $variants
     * @return array<int, VariantPermutation>
     */
    public function execute(array $options, array $variants, bool $fillMissing = true): array
    {
        $permutations = Arr::permutate($options);

        if (count($options) === 1) {
            $newPermutations = [];

            foreach ($permutations as $p) {
                $newPermutations[] = [
                    array_key_first($options) => $p,
                ];
            }

            $permutations = $newPermutations;
        }

        $variantPermutations = [];

        foreach ($permutations as $permutation) {
            $variantIndex = collect($variants)->search(function ($variant) use ($permutation) {
                $valueDifference = array_diff_assoc($permutation, $variant['values']);

                if (! count($valueDifference)) {
                    return true;
                }

                $amountMatched = count($permutation) - count($valueDifference);

                return $amountMatched === count($variant['values']);
            });

            // search() returns false when nothing matches; PHP coerces false to index 0.
            $variant = $variantIndex === false ? null : ($variants[$variantIndex] ?? null);

            $variantId = $variant['id'] ?? null;
            $sku = $variant['sku'] ?? null;
            $stock = $variant['stock'] ?? 0;
            $copiedFrom = null;
            $shouldFill = true;

            if (! $variant && ! $fillMissing) {
                $shouldFill = false;
            }

            // New option combinations still need tax_class_id on insert; copy the oldest sibling.
            if (! $variant && $fillMissing) {
                $copiedFrom = collect($variants)->min('id');
            }

            if ($variant) {
                $existing = collect($variantPermutations)
                    ->first(fn ($p) => $p['variant_id'] === $variant['id']);

                if ($existing) {
                    $diff = array_diff_assoc($permutation, $variant['values']);
                    $sku = $existing['sku'].'-'.implode('-', array_values($diff));
                    $variantId = null;
                    $copiedFrom = $variant['id'];
                    // The copy is a new variant with no stock levels behind
                    // it; giving it the source's stock would book the same
                    // physical units a second time when it is saved.
                    $stock = 0;
                }

                if ($existing && ! $fillMissing) {
                    $shouldFill = false;
                }
            }

            if ($shouldFill) {
                $variantPermutations[] = [
                    'key' => Str::random(),
                    'variant_id' => $variantId,
                    'copied_id' => $copiedFrom,
                    'sku' => $sku,
                    'price' => $variant['price'] ?? 0,
                    'stock' => $stock,
                    'values' => $permutation,
                ];
            }
        }

        return $variantPermutations;
    }

    /**
     * Convenience static wrapper retained for backwards compatibility with
     * the legacy bridge utility shape (`MapVariantsToProductOptions::map(...)`).
     *
     * @param  array<string, array<int, string>>  $options
     * @param  array<int, Variant>  $variants
     * @return array<int, VariantPermutation>
     */
    public static function map(array $options, array $variants, bool $fillMissing = true): array
    {
        return app(MapsVariantsToProductOptions::class)->execute($options, $variants, $fillMissing);
    }
}
