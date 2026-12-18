/**
 * Shared types for the admin Promotions pages, mirroring the shapes mapped
 * by PromotionController (index rows, edit prop) — the customer campaign
 * email job itself is a Phase 5 concern. Promotions always apply to all
 * storefronts (they are style demos of one business), so there is no
 * storefront targeting anywhere in the admin.
 */

export type PromotionStatus = 'running' | 'scheduled' | 'ended' | 'inactive';

export type DiscountTypeValue = 'none' | 'percent' | 'fixed';

/** One promotion as the admin sees it: content, window, email state. */
export type AdminPromotion = {
    id: number;
    title: string;
    description: string;
    banner_path: string | null;
    banner_url: string | null;
    discount_type: DiscountTypeValue;
    discount_value: number | null;
    /** Compact display label ("15%" / "₱100"), null without a discount. */
    discount_label: string | null;
    starts_at_formatted: string;
    ends_at_formatted: string;
    /** datetime-local input values in the app timezone. */
    starts_at_local: string;
    ends_at_local: string;
    active: boolean;
    email_enabled: boolean;
    /** Whether the queued stamp is set (Phase 5 mails on the start date). */
    email_queued_at: boolean;
    sent_count: number;
    failed_count: number;
    running: boolean;
    status: PromotionStatus;
};

export type AdminPromotionStats = {
    total: number;
    running: number;
    scheduled: number;
    ended: number;
};

/** One page of the promotion list, as Inertia serializes a paginator. */
export type PaginatedPromotions = {
    data: AdminPromotion[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
};

/** Redirect flag the controller sets; drives the success/info banner. */
export type PromotionStatusFlag =
    | 'created'
    | 'updated'
    | 'deleted'
    | 'delete_blocked'
    | 'test_sent'
    | 'test_failed'
    | 'email_on'
    | 'email_off';

export const DISCOUNT_OPTIONS = [
    { value: 'none', label: 'No discount' },
    { value: 'percent', label: 'Percentage (%)' },
    { value: 'fixed', label: 'Fixed amount (₱)' },
] as const;
