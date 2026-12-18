/**
 * Shared types for the admin Contact Us page (details, areas and inbox
 * tabs), mirroring the shapes mapped by ContactSettingsController.
 * The storefronts are style demos of one business, so the contact details
 * and delivery areas are one shared set (storefront-null rows) — no
 * storefront picker anywhere in the admin.
 *
 * The former chatbot FAQ editor was retired: FAQs are configured in
 * Meta's Messenger console now, so there are no FAQ types here.
 */

export type ContactTab = 'details' | 'areas' | 'inbox';

/** The shared contact detail settings, keyed by settings key. */
export type AdminContactDetails = {
    contact_phone: string | null;
    contact_email: string | null;
    contact_address: string | null;
    opening_hours: string | null;
    social_facebook: string | null;
    social_messenger: string | null;
    map_query: string | null;
};

/** One shared delivery area (applies to every storefront). */
export type AdminArea = {
    id: number;
    name: string;
    province: string | null;
    fee: number;
    active: boolean;
};

/** One contact form message from the public site (read-only content). */
export type AdminContactMessage = {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    message: string;
    handled: boolean;
    handled_at_formatted: string | null;
    created_at_formatted: string;
};

export type AdminContactProps = {
    tab: ContactTab;
    details: AdminContactDetails;
    areas: AdminArea[];
    messages: AdminContactMessage[];
    /** Unhandled messages across every storefront. */
    unreadCount: number;
    /** Flash message set by the write handlers' back() redirects. */
    success: string | null;
};

export const CONTACT_TABS = [
    { value: 'details', label: 'Contact details' },
    { value: 'areas', label: 'Delivery areas' },
    { value: 'inbox', label: 'Inbox' },
] as const;
