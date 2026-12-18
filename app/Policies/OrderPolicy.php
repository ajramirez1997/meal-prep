<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\User;

/**
 * Authorization for the customer-facing My Orders area. A customer may only
 * ever see and act on their own orders; the controller treats a failed check
 * as "not found" so order numbers cannot be probed for existence. Admin
 * screens do not go through this policy — they guard by role instead.
 */
class OrderPolicy
{
    /**
     * A customer can view an order only when they placed it.
     */
    public function view(User $user, Order $order): bool
    {
        return $order->user_id === $user->getKey();
    }
}
