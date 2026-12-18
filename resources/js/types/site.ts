export type SitePalette = {
    bg: string;
    surface: string;
    accent: string;
    'accent-strong': string;
    'on-accent': string;
    text: string;
    muted: string;
    cream: string;
};

export type SiteFonts = {
    display: string;
    body: string;
};

export type SiteNav = {
    home: string;
    menu: string;
    contact: string;
};

export type SiteHero = {
    heading_line_1: string;
    heading_line_2: string;
    intro: string;
};

export type SiteOrderStyle = 'menu' | 'calorie' | 'hybrid';

export type Site = {
    key: string;
    name: string;
    path: string;
    domain: string | null;
    order_style: SiteOrderStyle;
    logo: string;
    tagline: string;
    nav: SiteNav;
    palette: SitePalette;
    fonts: SiteFonts;
    hero: SiteHero;
};

/** A dish as rendered on storefront pages (lean, display-ready shape). */
export type SiteDish = {
    id: number;
    name: string;
    slug: string;
    description: string;
    /** Server-formatted price, e.g. "₱195.00". */
    price: string;
    calories: number;
    protein: number;
    /** Only present on popular-carousel dishes. */
    carbs?: number;
    /** Only present on popular-carousel dishes. */
    fiber?: number;
    /** Public storage URL, null when the dish has no photo yet. */
    image_path: string | null;
};

/** The promotion currently running for a storefront, null when none. */
export type SitePromotion = {
    title: string;
    description: string;
    starts_at: string;
    ends_at: string;
};

/** A storefront testimonial. `is_sample` is always true for seeded reviews. */
export type SiteTestimonial = {
    id: number;
    name: string;
    location: string | null;
    quote: string;
    rating: number;
    is_sample: boolean;
};

/** Kitchen timing shared by all storefronts, from global settings. */
export type SiteBusinessHours = {
    /** 24h time, e.g. "17:00". */
    cutoff_time: string;
    delivery_window_options: string[];
};

/**
 * Contact details for a storefront, from per-site settings with a global
 * fallback. Each entry is null when the admin has not set it yet.
 */
export type SiteContactDetails = {
    phone: string | null;
    email: string | null;
    address: string | null;
    openingHours: string | null;
    facebook: string | null;
    messenger: string | null;
    /** Free-text location fed to the Google Maps embed. */
    mapQuery: string | null;
};

/** A delivery area with its fee, formatted server-side, e.g. "₱50.00". */
export type SiteDeliveryArea = {
    name: string;
    province: string | null;
    fee: string;
};

/**
 * The business contact subset the home page uses for its JSON-LD. Each
 * entry is null when the admin has not set it yet.
 */
export type SiteBusinessContact = {
    phone: string | null;
    email: string | null;
    address: string | null;
};
