import type { MenuDish } from '@/components/public/menu/types';

/**
 * Small chips shared by the dish card and list row layouts.
 *
 * Chips sit on the site's light cream surface, so they always use a
 * palette-independent dark ink (never site-text, which is off-white on
 * dark storefronts like Onyx).
 */

/** Category chip + diet tag badges. */
export function DishTagChips({ dish }: { dish: MenuDish }) {
    return (
        <>
            {dish.category && (
                <span className="rounded-full bg-site-cream px-2.5 py-1 text-xs font-semibold text-neutral-900">
                    {dish.category}
                </span>
            )}
            {dish.diet_tags.map((tag) => (
                <span
                    key={tag}
                    className="rounded-full border border-site-muted/30 px-2 py-0.5 text-[11px] font-medium text-site-muted"
                >
                    {tag}
                </span>
            ))}
        </>
    );
}

/** Calorie + protein chips. */
export function DishMacroChips({ dish }: { dish: MenuDish }) {
    return (
        <>
            <span className="rounded-full bg-site-cream px-2.5 py-1 text-xs font-semibold text-neutral-900">
                {dish.calories} kcal
            </span>
            <span className="rounded-full bg-site-cream px-2.5 py-1 text-xs font-semibold text-neutral-900">
                {dish.protein}g protein
            </span>
        </>
    );
}
