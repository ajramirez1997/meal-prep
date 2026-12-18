<?php

namespace App\Services\Ordering;

use App\Enums\MealSlot;
use Carbon\CarbonImmutable;

/**
 * One scheduled delivery: a kitchen-open date and the meal slot it covers.
 */
final readonly class DeliveryPlan
{
    public function __construct(
        public CarbonImmutable $date,
        public MealSlot $slot,
    ) {}
}
