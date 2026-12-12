<?php

use Lunar\Core\Enums\StockMovementType;
use Lunar\Core\Models\Currency;
use Lunar\Core\Models\Language;
use Lunar\Core\Models\Location;
use Lunar\Core\Models\Price;
use Lunar\Core\Models\Product;
use Lunar\Core\Models\ProductVariant;
use Lunar\Core\Models\StockLevel;
use Lunar\Core\Models\StockMovement;
use Lunar\Filament\Widgets\Products\ProductOptionsWidget;
use Lunar\Tests\Filament\TestCase;

uses(TestCase::class);

it('does not book the sibling stock negated on a new option combination', function () {
    Language::factory()->create(['default' => true, 'code' => 'en']);
    $currency = Currency::factory()->create(['default' => true, 'decimal_places' => 2]);
    $location = Location::factory()->create(['default' => true]);

    $product = Product::factory()->create();
    $variant = ProductVariant::factory()->create([
        'product_id' => $product->id,
        'sku' => 'FORMAT-A',
    ]);

    Price::factory()->create([
        'priceable_type' => $variant->getMorphClass(),
        'priceable_id' => $variant->id,
        'currency_id' => $currency->id,
        'price' => 1000,
        'min_quantity' => 1,
    ]);

    $variant->adjustStock($location, 7, StockMovementType::Adjustment);

    expect($variant->fresh()->stock_on_hand)->toBe(7);

    $widget = new ProductOptionsWidget;
    $widget->record = $product;
    $widget->configuredOptions = [
        [
            'id' => null,
            'value' => 'Format',
            'position' => 1,
            'readonly' => false,
            'option_values' => [
                ['id' => null, 'value' => 'A', 'position' => 1, 'enabled' => true],
                ['id' => null, 'value' => 'B', 'position' => 2, 'enabled' => true],
            ],
        ],
    ];
    $widget->variants = [
        [
            'variant_id' => $variant->id,
            'copied_id' => null,
            'sku' => 'FORMAT-A',
            'price' => 10,
            'stock' => 7,
            'values' => ['Format' => 'A'],
        ],
        [
            'variant_id' => null,
            'copied_id' => $variant->id,
            'sku' => 'FORMAT-B',
            'price' => 10,
            'stock' => 0,
            'values' => ['Format' => 'B'],
        ],
    ];

    (fn () => $this->saveVariants())->call($widget);

    $newVariant = $product->variants()->where('sku', 'FORMAT-B')->first();

    expect($newVariant)->not->toBeNull()
        ->and($newVariant->stock_on_hand)->toBe(0)
        ->and($newVariant->stock_incoming)->toBe(0)
        ->and($newVariant->stock_committed)->toBe(0)
        ->and($newVariant->stock_reserved)->toBe(0)
        ->and($newVariant->stock_unavailable)->toBe(0)
        ->and($newVariant->stock_available)->toBe(0);

    // No stock level or movement is booked for the new variant, and the
    // original keeps its 7.
    expect(StockLevel::where('product_variant_id', $newVariant->id)->exists())->toBeFalse()
        ->and(StockMovement::where('product_variant_id', $newVariant->id)->exists())->toBeFalse()
        ->and($variant->fresh()->stock_on_hand)->toBe(7)
        ->and(StockLevel::where('product_variant_id', $variant->id)->value('on_hand'))->toBe(7);
});
