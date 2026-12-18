/**
 * Types for the shared Menu/Plans page and dish detail page. The lean
 * SiteDish type is not wide enough for the catalog (macros, allergens,
 * diet tags, category, meal slots), so these shapes mirror the props
 * mapped by SiteMenuController.
 */

/** A dish as rendered on the Menu/Plans catalog page. */
export type MenuDish = {
    id: number;
    name: string;
    slug: string;
    description: string;
    /** Server-formatted price, e.g. "₱195.00". */
    price: string;
    calories: number;
    protein: number;
    carbs: number;
    fat: number;
    fiber: number;
    allergens: string[];
    diet_tags: string[];
    /** Public storage URL, null when the dish has no photo yet. */
    image_path: string | null;
    /** Category name, null when the dish is uncategorised. */
    category: string | null;
    /** Meal slots the dish can be ordered for. */
    available_for: string[];
};

/** A related dish on the detail page (small circular card). */
export type RelatedDish = {
    id: number;
    name: string;
    slug: string;
    description: string;
    price: string;
    calories: number;
    protein: number;
    image_path: string | null;
};

/** The full dish detail page prop. */
export type DishDetail = MenuDish & {
    /** Comma list split into a clean list server-side. */
    ingredients: string[];
    serving_size: string;
};

/** A category option for the filter UI. */
export type MenuCategory = {
    id: number;
    name: string;
    slug: string;
};

/** The current filter values echoed back from the server. */
export type MenuFilterState = {
    q: string | null;
    category: string | null;
    meal: 'lunch' | 'dinner' | null;
    calorie_min: number | null;
    calorie_max: number | null;
    protein_min: number | null;
    price_min: number | null;
    price_max: number | null;
    diet: string[];
    allergens_exclude: string[];
    sort: string;
};

/**
 * The page's local filter form. Numeric fields stay strings so inputs can
 * be empty while typing; empty string means "no filter".
 */
export type MenuFilterForm = {
    q: string;
    category: string;
    meal: '' | 'lunch' | 'dinner';
    calorieMin: string;
    calorieMax: string;
    proteinMin: string;
    priceMin: string;
    priceMax: string;
    diet: string[];
    allergensExclude: string[];
};

/** Diet tags offered by the diet filter (mirrors the server allowlist). */
export const DIET_TAGS = [
    'vegetarian',
    'high-protein',
    'low-carb',
    'spicy',
    'comfort',
] as const;

/** Allergens offered by the exclude filter (mirrors the server allowlist). */
export const ALLERGENS = [
    'eggs',
    'milk',
    'fish',
    'shellfish',
    'peanuts',
    'soy',
    'wheat',
    'tree nuts',
] as const;

/** An empty form: every filter off. */
export const EMPTY_FILTER_FORM: MenuFilterForm = {
    q: '',
    category: '',
    meal: '',
    calorieMin: '',
    calorieMax: '',
    proteinMin: '',
    priceMin: '',
    priceMax: '',
    diet: [],
    allergensExclude: [],
};
