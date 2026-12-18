<?php

namespace App\Services\Ordering;

/**
 * The server-side result of pricing an order. The review step displays
 * these numbers and the order row persists them, so the browser never
 * supplies a price of its own.
 */
final readonly class PriceBreakdown
{
    /**
     * @param  list<OrderItem>  $items
     */
    public function __construct(
        public float $subtotal,
        public float $deliveryFee,
        public float $discount,
        public float $total,
        public array $items,
    ) {}
}
