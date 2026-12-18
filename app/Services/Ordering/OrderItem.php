<?php

namespace App\Services\Ordering;

use App\Models\Dish;
use InvalidArgumentException;

/**
 * A single order line, snapshotted from a dish at order time.
 *
 * Callers build these from Dish models on the server, so raw browser
 * values never reach pricing. The snapshot fields mirror delivery_items:
 * later menu edits cannot change what an order was priced at.
 */
final readonly class OrderItem
{
    public function __construct(
        public int $dishId,
        public string $name,
        public float $unitPrice,
        public int $quantity,
        public int $calories,
        public float $protein,
        public float $carbs,
        public float $fat,
    ) {}

    /**
     * Snapshot an order line from the current dish record.
     *
     * @throws InvalidArgumentException when the quantity is below 1
     */
    public static function fromDish(Dish $dish, int $quantity = 1): self
    {
        if ($quantity < 1) {
            throw new InvalidArgumentException('Order item quantity must be at least 1.');
        }

        return new self(
            dishId: $dish->id,
            name: $dish->name,
            unitPrice: round((float) $dish->price, 2),
            quantity: $quantity,
            calories: (int) $dish->calories,
            protein: (float) $dish->protein,
            carbs: (float) $dish->carbs,
            fat: (float) $dish->fat,
        );
    }

    /**
     * The line's share of the subtotal, in centavo precision.
     */
    public function lineTotal(): float
    {
        return round($this->unitPrice * $this->quantity, 2);
    }

    /**
     * Fields for the delivery_items snapshot.
     *
     * @return array{dish_id: int, dish_name: string, unit_price: float, quantity: int, calories: int, protein: float, carbs: float, fat: float, line_total: float}
     */
    public function snapshot(): array
    {
        return [
            'dish_id' => $this->dishId,
            'dish_name' => $this->name,
            'unit_price' => $this->unitPrice,
            'quantity' => $this->quantity,
            'calories' => $this->calories,
            'protein' => $this->protein,
            'carbs' => $this->carbs,
            'fat' => $this->fat,
            'line_total' => $this->lineTotal(),
        ];
    }
}
