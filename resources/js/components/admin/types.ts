/**
 * Shared types for the admin Menu List pages, mirroring the shapes mapped
 * by AdminMenuController (index rows, edit prop, deactivate-check JSON).
 */

/** One dish as the admin sees it: full nutrition, flags and history flags. */
export type AdminDish = {
    id: number;
    name: string;
    slug: string;
    description: string;
    ingredients: string;
    serving_size: string;
    price: number;
    calories: number;
    protein: number;
    carbs: number;
    fat: number;
    fiber: number;
    allergens: string[];
    diet_tags: string[];
    image_path: string | null;
    image_url: string | null;
    category: string | null;
    category_id: number | null;
    available_for: string[];
    featured: boolean;
    featured_sort: number | null;
    active: boolean;
    archived_at: string | null;
    /** In at least one pending/preparing/out-for-delivery delivery. */
    has_upcoming_deliveries: boolean;
    /** Appears in at least one delivery item (i.e. delete archives). */
    has_order_history: boolean;
};

export type AdminCategory = {
    id: number;
    name: string;
    slug: string;
};

export type AdminMenuStats = {
    total: number;
    active: number;
    inactive: number;
    archived: number;
};

export type AdminMenuFilters = {
    q: string | null;
    category: number | null;
    status: string;
};

/** One page of the dish list, as Inertia serializes a paginator. */
export type PaginatedDishes = {
    data: AdminDish[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
};

/** An active dish offered as a replacement in the deactivation dialog. */
export type ReplacementSuggestion = {
    id: number;
    name: string;
    price: number;
    calories: number;
};

/** Response shape of GET /admin/menu/{dish}/deactivate-check. */
export type DeactivateCheck = {
    upcoming: number;
    suggestions: ReplacementSuggestion[];
};
