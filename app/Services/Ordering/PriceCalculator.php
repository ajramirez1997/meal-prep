<?php

namespace App\Services\Ordering;

use App\Enums\DiscountType;
use App\Models\DeliveryArea;
use App\Models\PromoCode;
use App\Support\SettingsRepository;

/**
 * The single source of truth for order pricing. Subtotal, delivery fee,
 * discount and total are computed here from server-side snapshots; the
 * values the browser sends are never trusted.
 */
final readonly class PriceCalculator
{
    public function __construct(
        private PromoCodeValidator $promoValidator = new PromoCodeValidator,
        private SettingsRepository $settings = new SettingsRepository,
    ) {}

    /**
     * Price a set of order lines against a delivery area and promo code.
     *
     * A null $area means the address sits outside every listed zone, so the
     * "outside_zone_fee" setting applies (0.00 when the setting is missing).
     * A null $storefront means the site is unknown: promo codes restricted
     * to specific storefronts will not apply and only the global outside
     * zone fee is used.
     *
     * @param  iterable<OrderItem>  $items
     */
    public function calculate(iterable $items, ?DeliveryArea $area = null, ?PromoCode $promo = null, ?string $storefront = null): PriceBreakdown
    {
        $lineItems = [];

        $subtotal = 0.0;

        foreach ($items as $item) {
            $lineItems[] = $item;
            $subtotal += $item->lineTotal();
        }

        $subtotal = round($subtotal, 2);

        $deliveryFee = $area !== null
            ? round((float) $area->fee, 2)
            : $this->outsideZoneFee($storefront);

        $discount = 0.0;

        if ($promo !== null) {
            $validation = $this->promoValidator->validate($promo, $subtotal, $storefront ?? '');

            if ($validation->valid) {
                $discount = DiscountType::tryFrom($promo->discount_type)
                    ?->amountFor($subtotal, (float) $promo->discount_value)
                    ?? 0.0;
            }
        }

        $total = max(0.0, round($subtotal + $deliveryFee - $discount, 2));

        return new PriceBreakdown(
            subtotal: $subtotal,
            deliveryFee: $deliveryFee,
            discount: round($discount, 2),
            total: $total,
            items: $lineItems,
        );
    }

    /**
     * The fee for addresses outside every listed delivery zone.
     */
    private function outsideZoneFee(?string $storefront): float
    {
        $value = $this->settings->get('outside_zone_fee', $storefront);

        return is_numeric($value) ? round((float) $value, 2) : 0.0;
    }
}
