import { Link, usePage } from '@inertiajs/react';
import { ArrowLeft, CheckCircle2, ShoppingBag } from 'lucide-react';
import DishImage from '@/components/public/dish-image';
import type {
    DishDetail,
    RelatedDish,
} from '@/components/public/menu/types';
import SiteHead from '@/components/public/site-head';
import { useSite } from '@/hooks/use-site';
import { siteOrderHref } from '@/lib/site-navigation';

type Props = {
    dish: DishDetail;
    related: RelatedDish[];
};

const MEAL_LABELS: Record<string, string> = {
    lunch: 'Lunch',
    dinner: 'Dinner',
};

function mealSlotsLabel(availableFor: string[]): string | null {
    const slots = availableFor
        .filter((meal) => meal in MEAL_LABELS)
        .map((meal) => MEAL_LABELS[meal]);

    return slots.length === 0 ? null : slots.join(' & ');
}

/**
 * The shared dish detail page: description, ingredients, serving size,
 * nutrition grid, allergens, diet tags, meal slots and price, plus a row
 * of related dishes from the same category. "Order Now" opens the ordering
 * wizard with this dish preselected (guests are sent to login first).
 */
export default function SiteDish({ dish, related }: Props) {
    const site = useSite();
    const { auth } = usePage().props;
    const meals = mealSlotsLabel(dish.available_for);

    const nutrition = [
        { label: 'Calories', value: String(dish.calories), unit: 'kcal' },
        { label: 'Protein', value: String(dish.protein), unit: 'g' },
        { label: 'Carbs', value: String(dish.carbs), unit: 'g' },
        { label: 'Fat', value: String(dish.fat), unit: 'g' },
        { label: 'Fiber', value: String(dish.fiber), unit: 'g' },
    ];

    return (
        <>
            <SiteHead
                title={`${dish.name} · ${site.name}`}
                description={dish.description}
                canonicalPath={`/${site.path}/dishes/${dish.slug}`}
                image={dish.image_path}
            />

            <article className="mx-auto w-full max-w-6xl px-4 py-8 md:px-6 md:py-14">
                <Link
                    href={`/${site.path}/menu-plans`}
                    className="inline-flex min-h-11 items-center gap-1.5 text-sm font-semibold text-site-muted transition-colors hover:text-site-accent"
                >
                    <ArrowLeft className="size-4" aria-hidden="true" />
                    Back to {site.nav.menu}
                </Link>

                <div className="mt-6 grid gap-10 md:mt-10 md:grid-cols-2 md:gap-14">
                    <div>
                        <DishImage
                            dish={dish}
                            shape="circle"
                            eager
                            className="mx-auto aspect-square w-full max-w-xs md:max-w-md"
                        />
                    </div>

                    <div className="min-w-0">
                        <div className="flex flex-wrap items-center gap-2">
                            {dish.category && (
                                <span className="rounded-full bg-site-cream px-3 py-1 text-xs font-semibold text-neutral-900">
                                    {dish.category}
                                </span>
                            )}
                            {dish.diet_tags.map((tag) => (
                                <span
                                    key={tag}
                                    className="rounded-full border border-site-muted/30 px-2.5 py-1 text-[11px] font-medium text-site-muted capitalize"
                                >
                                    {tag}
                                </span>
                            ))}
                        </div>

                        <h1 className="mt-3 font-site-display text-3xl leading-tight font-bold text-site-text md:text-5xl">
                            {dish.name}
                        </h1>

                        <p className="mt-2 text-sm text-site-muted">
                            {meals === null
                                ? 'Single serving'
                                : `Available for ${meals}`}
                            {' · '}
                            Serving size {dish.serving_size}
                        </p>

                        <p className="mt-4 text-2xl font-extrabold text-site-accent md:text-3xl">
                            {dish.price}
                        </p>

                        <p className="mt-4 leading-relaxed text-site-text/90">
                            {dish.description}
                        </p>

                        <h2 className="mt-6 text-xs font-bold tracking-wide text-site-muted uppercase">
                            Ingredients
                        </h2>
                        <p className="mt-2 leading-relaxed text-site-text/90">
                            {dish.ingredients.join(', ')}
                        </p>

                        {/* Order Now jumps into the ordering wizard with this
                            dish preselected (?dish=slug); guests log in first. */}
                        <Link
                            href={siteOrderHref(site, auth.user !== null, dish.slug)}
                            className="mt-7 inline-flex min-h-12 items-center gap-2 rounded-full bg-site-accent px-7 text-sm font-bold text-site-on-accent transition-colors hover:bg-site-accent-strong focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-site-accent"
                        >
                            <ShoppingBag className="size-4" aria-hidden="true" />
                            Order Now
                        </Link>
                    </div>
                </div>

                <section aria-labelledby="nutrition-heading" className="mt-12 md:mt-16">
                    <h2
                        id="nutrition-heading"
                        className="font-site-display text-2xl font-bold text-site-text md:text-3xl"
                    >
                        Nutrition
                    </h2>
                    <p className="mt-1 text-sm text-site-muted">
                        Per {dish.serving_size} serving.
                    </p>
                    <dl className="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
                        {nutrition.map((item) => (
                            <div
                                key={item.label}
                                className="rounded-2xl bg-site-surface p-4 text-center shadow-sm"
                            >
                                <dt className="text-xs font-semibold tracking-wide text-site-muted uppercase">
                                    {item.label}
                                </dt>
                                <dd className="mt-1">
                                    <span className="text-2xl font-extrabold text-site-text">
                                        {item.value}
                                    </span>
                                    <span className="ml-1 text-xs font-medium text-site-muted">
                                        {item.unit}
                                    </span>
                                </dd>
                            </div>
                        ))}
                    </dl>
                </section>

                <section aria-labelledby="allergens-heading" className="mt-10">
                    <h2
                        id="allergens-heading"
                        className="font-site-display text-2xl font-bold text-site-text md:text-3xl"
                    >
                        Allergens
                    </h2>
                    {dish.allergens.length > 0 ? (
                        <ul className="mt-4 flex flex-wrap gap-2">
                            {dish.allergens.map((allergen) => (
                                <li
                                    key={allergen}
                                    className="rounded-full border border-site-muted/30 px-3 py-1.5 text-sm text-site-text capitalize"
                                >
                                    {allergen}
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <p className="mt-3 inline-flex items-center gap-2 text-sm font-medium text-site-muted">
                            <CheckCircle2
                                className="size-4 text-site-accent"
                                aria-hidden="true"
                            />
                            No common allergens
                        </p>
                    )}
                </section>

                {related.length > 0 && (
                    <section aria-labelledby="related-heading" className="mt-12 md:mt-16">
                        <h2
                            id="related-heading"
                            className="font-site-display text-2xl font-bold text-site-text md:text-3xl"
                        >
                            You may also like
                        </h2>
                        <ul className="mt-6 grid grid-cols-2 gap-3 md:grid-cols-4 md:gap-4">
                            {related.map((item) => (
                                <li key={item.id}>
                                    <Link
                                        href={`/${site.path}/dishes/${item.slug}`}
                                        className="group flex h-full flex-col rounded-2xl bg-site-surface p-3 text-center shadow-sm transition-shadow hover:shadow-md focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-site-accent"
                                    >
                                        <DishImage
                                            dish={item}
                                            shape="circle"
                                            className="mx-auto aspect-square w-full max-w-28"
                                        />
                                        <h3 className="mt-2 text-sm leading-snug font-bold text-site-text">
                                            {item.name}
                                        </h3>
                                        <p className="mt-0.5 text-sm font-extrabold text-site-accent">
                                            {item.price}
                                        </p>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </article>
        </>
    );
}
