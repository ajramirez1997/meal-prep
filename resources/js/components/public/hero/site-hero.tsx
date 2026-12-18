import { Link } from '@inertiajs/react';
import { Sparkles } from 'lucide-react';
import DishCard from '@/components/public/hero/dish-card';
import DishThumb from '@/components/public/hero/dish-thumb';
import DishImage from '@/components/public/dish-image';
import { useHeroDishes } from '@/hooks/use-hero-dishes';
import { useSite } from '@/hooks/use-site';
import {
    HERO_TINT_MS_DARK,
    HERO_TINT_MS_LIGHT,
    hexToRgba,
    heroTint,
    isDarkColor,
} from '@/lib/site-style';
import type { SiteDish, SitePromotion } from '@/types';

/**
 * Leaf & Measure only: the decorative circles become soft organic blobs.
 */
const BLOB_RADIUS = '46% 54% 58% 42% / 52% 44% 56% 48%';

type SiteHeroProps = {
    dishes: SiteDish[];
    promotion: SitePromotion | null;
    /** Where the Order Now pill leads (login for guests, menu for users). */
    orderHref: string;
};

/**
 * The Leaf & Measure hero (client-approved, kept exactly as-is): Ref 3
 * layout with Ref 1 per-dish behavior. Left: heading, divider, tagline,
 * intro and the promotion. Center: the selected dish on a large white plate
 * with the Order Now pill below (never overlapping). Right: the four best
 * sellers as selectable cards bleeding off the right edge. Mobile stacks
 * heading, plate, dish info, thumbnails, button and promo card in one
 * column that fits a 390x844 screen.
 *
 * Selection state, keyboard navigation and the auto-advance timer come from
 * the shared useHeroDishes hook, so all three heroes behave identically
 * functionally while each keeps its own unique composition.
 */
export default function SiteHero({ dishes, promotion, orderHref }: SiteHeroProps) {
    const site = useSite();
    const { selected, setSelected, pause, resume, onKeyDown, onBlurCapture } =
        useHeroDishes({ count: dishes.length });

    const count = dishes.length;
    const dark = isDarkColor(site.palette.bg);
    const tintMs = dark ? HERO_TINT_MS_DARK : HERO_TINT_MS_LIGHT;
    const tint = heroTint(site, selected);
    const activeDish = count > 0 ? dishes[selected % count] : null;

    const plateShadow = dark
        ? `0 0 70px -10px ${hexToRgba(site.palette.accent, 0.5)}, 0 24px 60px -24px rgba(0, 0, 0, 0.7)`
        : `0 24px 60px -24px ${hexToRgba(site.palette.text, 0.4)}`;

    return (
        <section
            aria-label="Featured dishes"
            className="relative isolate overflow-hidden bg-site-bg"
            onMouseEnter={pause}
            onMouseLeave={resume}
            onFocusCapture={pause}
            onBlurCapture={onBlurCapture}
        >
            {/* Per-dish wash (Ref 1: the background changes with the dish). */}
            <div
                aria-hidden="true"
                className="absolute inset-0 -z-20 transition-colors ease-out"
                style={{ backgroundColor: tint.wash, transitionDuration: `${tintMs}ms` }}
            />
            {/* Two large decorative blobs in a second shade of the wash. */}
            <div
                aria-hidden="true"
                className="absolute -top-32 -left-32 -z-10 size-[24rem] rounded-full transition-colors ease-out lg:size-[28rem]"
                style={{
                    borderRadius: BLOB_RADIUS,
                    backgroundColor: tint.circle,
                    transitionDuration: `${tintMs}ms`,
                }}
            />
            <div
                aria-hidden="true"
                className="absolute right-[16%] -bottom-44 -z-10 size-[26rem] rounded-full transition-colors ease-out lg:size-[32rem]"
                style={{
                    borderRadius: BLOB_RADIUS,
                    backgroundColor: tint.circle,
                    transitionDuration: `${tintMs}ms`,
                }}
            />

            <div className="mx-auto grid w-full max-w-7xl gap-6 px-4 pt-6 pb-10 sm:px-6 lg:min-h-[620px] lg:grid-cols-[minmax(0,1fr)_auto_17rem] lg:items-center lg:gap-8 lg:pt-12 lg:pb-14 xl:grid-cols-[minmax(0,1fr)_auto_20rem] xl:gap-10">
                {/* Left: heading, divider, tagline, intro, promo (desktop).
                    On phones only the heading shows — the food wins. */}
                <div className="max-w-xl">
                    <h1 className="font-site-display text-3xl leading-[1.05] font-black text-site-text sm:text-5xl xl:text-6xl">
                        {site.hero.heading_line_1}
                        <span className="mt-1 block text-site-accent">
                            {site.hero.heading_line_2}
                        </span>
                    </h1>
                    <div className="hidden sm:block">
                        <div
                            aria-hidden="true"
                            className="mt-5 h-px w-12 bg-site-accent"
                        />
                        <p className="mt-4 text-xs font-semibold tracking-[0.28em] text-site-muted uppercase">
                            {site.tagline}
                        </p>
                        <p className="mt-3 max-w-md text-base leading-relaxed text-site-muted sm:text-lg">
                            {site.hero.intro}
                        </p>
                    </div>

                    {promotion && (
                        <div className="mt-6 hidden max-w-md rounded-2xl border border-site-accent/30 bg-site-surface/70 p-4 lg:block">
                            <p className="flex items-center gap-1.5 text-[11px] font-bold tracking-[0.2em] text-site-accent uppercase">
                                <Sparkles className="size-3.5" aria-hidden="true" />
                                Limited offer
                            </p>
                            <p className="mt-1.5 text-sm font-bold text-site-text">
                                {promotion.title}
                            </p>
                            <p className="mt-1 text-sm leading-relaxed text-site-muted">
                                {promotion.description}
                            </p>
                        </div>
                    )}
                </div>

                {/* Center: plate, then (mobile) dish info, thumbnails,
                    button and promo card. The plate stays ~10% smaller than
                    the reference and keeps >=24px gap above the button. */}
                <div className="flex flex-col items-center">
                    {activeDish && (
                        <div className="aspect-square w-[min(70vw,17rem)] sm:w-[min(55vw,20rem)] lg:w-[19rem] xl:w-[23rem]">
                            <div
                                className="h-full w-full rounded-full bg-white p-2.5"
                                style={{ boxShadow: plateShadow }}
                            >
                                <DishImage
                                    key={activeDish.id}
                                    dish={activeDish}
                                    shape="circle"
                                    eager
                                    className="site-plate-in h-full w-full"
                                />
                            </div>
                        </div>
                    )}

                    {activeDish && (
                        <div className="mt-3 text-center lg:hidden">
                            <h2 className="font-site-display text-2xl font-bold text-site-text">
                                {activeDish.name}
                            </h2>
                            <p className="mt-0.5 text-lg font-extrabold text-site-accent">
                                {activeDish.price}
                            </p>
                            <div className="mt-1.5 flex flex-wrap justify-center gap-2">
                                <span className="rounded-full bg-site-cream px-3 py-1 text-xs font-semibold text-site-text">
                                    {activeDish.calories} kcal
                                </span>
                                <span className="rounded-full bg-site-cream px-3 py-1 text-xs font-semibold text-site-text">
                                    {activeDish.protein}g protein
                                </span>
                            </div>
                        </div>
                    )}

                    {count > 1 && (
                        <div
                            role="group"
                            aria-label="Choose a featured dish"
                            onKeyDown={onKeyDown}
                            className="mt-4 flex items-center justify-center gap-3 lg:hidden"
                        >
                            {dishes.map((dish, index) => (
                                <DishThumb
                                    key={dish.id}
                                    dish={dish}
                                    selected={index === selected}
                                    onSelect={() => setSelected(index)}
                                />
                            ))}
                        </div>
                    )}

                    <Link
                        href={orderHref}
                        className="mt-5 inline-flex min-h-11 items-center gap-3 rounded-full bg-site-accent px-7 text-sm font-bold text-site-on-accent shadow-lg transition-colors hover:bg-site-accent-strong"
                    >
                        <span>{activeDish ? activeDish.price : null}</span>
                        {activeDish && (
                            <span
                                aria-hidden="true"
                                className="h-4 w-px bg-site-on-accent/40"
                            />
                        )}
                        <span className="tracking-[0.18em]">ORDER NOW</span>
                    </Link>

                    {promotion && (
                        <div className="mt-5 w-full max-w-sm rounded-2xl border border-site-accent/30 bg-site-surface p-4 text-center lg:hidden">
                            <p className="text-[11px] font-bold tracking-[0.2em] text-site-accent uppercase">
                                Limited offer
                            </p>
                            <p className="mt-1 text-sm font-bold text-site-text">
                                {promotion.title}
                            </p>
                            <p className="mt-1 text-sm leading-relaxed text-site-muted">
                                {promotion.description}
                            </p>
                        </div>
                    )}
                </div>

                {/* Right: stacked best-seller cards bleeding off the edge. */}
                {count > 0 && (
                    <div
                        role="group"
                        aria-label="Best sellers"
                        onKeyDown={onKeyDown}
                        className="hidden flex-col gap-3 lg:flex lg:-mr-6 xl:-mr-10"
                    >
                        {dishes.map((dish, index) => (
                            <DishCard
                                key={dish.id}
                                dish={dish}
                                selected={index === selected}
                                onSelect={() => setSelected(index)}
                            />
                        ))}
                    </div>
                )}
            </div>

            {/* Screen reader announcement when the dish changes. */}
            <p className="sr-only" aria-live="polite">
                {activeDish
                    ? `Selected dish: ${activeDish.name}, ${activeDish.price}`
                    : undefined}
            </p>
        </section>
    );
}
