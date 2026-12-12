<?php

use Illuminate\Support\Collection;
use Lunar\Core\Casts\DiscountBreakdown;
use Lunar\Core\Casts\ShippingBreakdown;
use Lunar\Core\Casts\TaxBreakdown;
use Lunar\Core\Models\Currency;
use Lunar\Core\Models\Order;
use Lunar\Core\ValueObjects\Cart\ShippingBreakdown as ShippingBreakdownValueObject;
use Lunar\Core\ValueObjects\Cart\TaxBreakdown as TaxBreakdownValueObject;
use Lunar\Tests\Core\TestCase;

uses(TestCase::class);

test('a breakdown cast reads a null column without a deprecation', function (string $cast) {
    $order = new Order;
    $order->setRelation('currency', new Currency(['code' => 'EUR', 'decimal_places' => 2, 'exchange_rate' => 1]));

    set_error_handler(fn (int $no, string $message) => throw new ErrorException($message, 0, $no), E_DEPRECATED);

    try {
        $result = (new $cast)->get($order, 'breakdown', null, []);
    } finally {
        restore_error_handler();
    }

    $items = match (true) {
        $result instanceof ShippingBreakdownValueObject => $result->items,
        $result instanceof TaxBreakdownValueObject => $result->amounts,
        default => $result,
    };

    expect($items)->toBeInstanceOf(Collection::class)
        ->and($items)->toBeEmpty();
})->with([ShippingBreakdown::class, DiscountBreakdown::class, TaxBreakdown::class]);
