/**
 * Shared types for the admin Customers pages, mirroring the shapes mapped
 * by Admin\CustomerController. Blocking is an account switch: a blocked
 * customer cannot sign in, and their order history is never touched.
 */

export type CustomerRow = {
    id: number;
    name: string;
    email: string;
    phone: string;
    address: string;
    landmark: string;
    allergies: string;
    delivery_area_id: number | null;
    delivery_window: string;
    blocked: boolean;
    blocked_at_label: string | null;
    orders_count: number;
    created_at_label: string;
};

/**
 * An active delivery area option on the customer forms, mapped by
 * Admin\CustomerController — name + province + fee label ("₱50.00").
 */
export type DeliveryAreaOption = {
    id: number;
    name: string;
    province: string | null;
    fee_label: string;
};

export type CustomerStats = {
    total: number;
    blocked: number;
    with_orders: number;
};

export type CustomerFilters = {
    q: string;
    status: string | null;
};

/** A customer option on the admin order wizard's customer step. */
export type AdminOrderCustomer = {
    id: number;
    name: string;
    email: string;
    phone: string;
    address: string;
    landmark: string;
    allergies: string;
    delivery_area_id: number | null;
    delivery_window: string;
    blocked: boolean;
};
