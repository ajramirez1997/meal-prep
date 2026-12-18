import { Link } from '@inertiajs/react';
import { Sparkles } from 'lucide-react';
import DishImage from '@/components/public/dish-image';
import { useHeroDishes } from '@/hooks/use-hero-dishes';
import { useSite } from '@/hooks/use-site';
import { cn } from '@/lib/utils';
import { HERO_TINT_MS_DARK, hexToRgba, heroTint } from '@/lib/site-style';
import type { SiteDish, SitePromotion } from '@/types';

type OnyxHeroProps = {
    dishes: SiteDish[];
    promotion: SitePromotion | null;
    /** Where the Order Now pill leads (login for guests, menu for users). */
    orderHref: string;
};

type OrderCtaProps = {
    orderHref: string;
    dish: SiteDish | null;
    className?: string;
};

/** The Onyx Order Now pill: price, hairline divider, uppercase label. */
function OrderCta({ orderHref, dish, className }: OrderCtaProps) {
    return (
        <Link
            href={orderHref}
            className={cn(
                'inline-flex min-h-11 items-center gap-3 rounded-full bg-site-accent px-7 text-sm font-bold text-site-on-accent transition-colors duration-500 hover:bg-site-accent-strong',
                className,
            )}
        >
            <span>{dish ? dish.price : null}</span>
            {dish && (
                <span
                    aria-hidden="true"
                    className="h-4 w-px bg-site-on-accent/40"
                />
            )}
            <span className="tracking-[0.18em]">ORDER NOW</span>
        </Link>
    );
}

type BentoTileProps = {
    dish: SiteDish;
    /** The selected tile expands and reveals its full description. */
    expanded: boolean;
    onSelect: () => void;
};

/**
 * One selectable best-seller tile in the accordion strip. The selected
 * tile widens and reveals its full description while the others collapse;
 * switching animates both changes. Dish imagery keeps the shared circular
 * treatment; the tile itself is a dark editorial card consistent with the
 * Onyx panel.
 */
function BentoTile({ dish, expanded, onSelect }: BentoTileProps) {
    return (
        <button
            type="button"
            onClick={onSelect}
            aria-pressed={expanded}
            style={{ flexGrow: expanded ? 1.7 : 1, flexBasis: 0 }}
            className={cn(
                'flex min-h-16 w-full min-w-0 cursor-pointer items-center gap-3 rounded-2xl border p-3 text-left transition-all duration-500 ease-out focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-site-accent lg:gap-4 lg:p-4',
                expanded
                    ? 'border-site-accent/70 bg-site-accent/10'
                    : 'border-site-muted/15 bg-site-surface hover:border-site-accent/40',
            )}
        >
            <DishImage
                dish={dish}
                shape="circle"
                className={cn(
                    'size-12 shrink-0 transition-all duration-500 lg:size-14',
                    expanded && 'lg:size-16 ring-2 ring-site-accent',
                )}
            />
            <span className="min-w-0 flex-1">
                <span
                    className={cn(
                        'block truncate font-site-display font-bold text-site-text transition-all duration-500',
                        expanded ? 'text-sm lg:text-lg' : 'text-xs lg:text-sm',
                    )}
                >
                    {dish.name}
                </span>
                <span className="mt-0.5 flex items-baseline gap-2">
                    <span className="text-xs font-bold text-site-accent lg:text-sm">
                        {dish.price}
                    </span>
                    <span className="hidden text-xs text-site-muted lg:inline">
                        {dish.calories} kcal
                    </span>
                </span>
                {/* Description follows the selection: the expanded tile
                    reveals it, the collapsed ones fold away. Desktop only —
                    mobile tiles stay compact in the 2x2 grid. */}
                <span
                    className={cn(
                        'hidden transition-all duration-500 ease-out lg:grid',
                        expanded
                            ? 'lg:grid-rows-[1fr] lg:opacity-100'
                            : 'lg:grid-rows-[0fr] lg:opacity-0',
                    )}
                >
                    <span className="overflow-hidden text-xs leading-relaxed text-site-muted">
                        <span className="block line-clamp-2 pt-1">
                            {dish.description}
                        </span>
                    </span>
                </span>
            </span>
        </button>
    );
}

/**
 * The Onyx Table hero: a premium editorial composition unlike the other
 * storefronts. A huge serif headline block sits offset left; the featured
 * dish is a large rounded-3xl photograph panel with a subtle royal-blue
 * glow; the four best sellers form an accordion strip — the selected tile
 * expands with its full description while the others collapse. Selecting
 * a tile cross-fades the panel over a slow 700ms edit. Mobile keeps the
 * same order in one column that fits 390x844.
 */
export default function OnyxHero({ dishes, promotion, orderHref }: OnyxHeroProps) {
    const site = useSite();
    const { selected, setSelected, pause, resume, onKeyDown, onBlurCapture } =
        useHeroDishes({ count: dishes.length });

    const count = dishes.length;
    const tintMs = HERO_TINT_MS_DARK;
    const tint = heroTint(site, selected);
    const activeDish = count > 0 ? dishes[selected % count] : null;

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
            {/* Subtle royal-blue glow behind the panel, plus a hairline
                editorial circle offset top-left. */}
            <div
                aria-hidden="true"
                className="absolute -top-40 -left-40 -z-10 size-96 rounded-full border border-site-accent/15"
            />
            <div
                aria-hidden="true"
                className="absolute top-1/4 -right-32 -z-10 size-[28rem] rounded-full opacity-80"
                style={{
                    background: `radial-gradient(circle, ${hexToRgba(site.palette.accent, 0.3)} 0%, transparent 65%)`,
                }}
            />

            <div className="mx-auto w-full max-w-7xl px-4 pt-6 pb-8 sm:px-6 lg:pt-10 lg:pb-12">
                <div className="grid gap-8 lg:grid-cols-[minmax(0,1.05fr)_minmax(0,1fr)] lg:items-center lg:gap-14">
                    {/* Left: editorial headline block, offset and dominant. */}
                    <div>
                        <p className="text-[11px] font-bold tracking-[0.3em] text-site-accent uppercase">
                            {site.tagline}
                        </p>
                        <h1 className="mt-4 font-site-display text-3xl leading-[1.02] font-black text-site-text sm:text-5xl xl:text-[3.4rem]">
                            {site.hero.heading_line_1}
                            <span className="mt-2 block font-light text-site-accent italic">
                                {site.hero.heading_line_2}
                            </span>
                        </h1>
                        <p className="mt-5 hidden max-w-md text-base leading-relaxed text-site-muted sm:block">
                            {site.hero.intro}
                        </p>

                        {promotion && (
                            <div className="mt-8 hidden max-w-md border-l-2 border-site-accent pl-5 lg:block">
                                <p className="flex items-center gap-1.5 text-[11px] font-bold tracking-[0.25em] text-site-accent uppercase">
                                    <Sparkles className="size-3.5" aria-hidden="true" />
                                    Limited offer
                                </p>
                                <p className="mt-1.5 font-site-display text-lg font-bold text-site-text">
                                    {promotion.title}
                                </p>
                                <p className="mt-1 text-sm leading-relaxed text-site-muted">
                                    {promotion.description}
                                </p>
                            </div>
                        )}

                        <div className="mt-8 hidden lg:block">
                            <OrderCta orderHref={orderHref} dish={activeDish} />
                        </div>
                    </div>

                    {/* Right: the featured dish as a large editorial panel. */}
                    {activeDish && (
                        <div key={activeDish.id} className="site-cross-fade relative mx-auto w-[min(70vw,17rem)] sm:w-[min(45vw,19rem)] lg:w-full lg:max-w-none">
                            <DishImage
                                dish={activeDish}
                                shape="panel"
                                eager
                                className="aspect-square w-full ring-1 ring-site-muted/20 lg:aspect-[4/3]"
                            />
                            <div className="absolute inset-x-0 bottom-0 rounded-b-3xl bg-gradient-to-t from-black/85 via-black/45 to-transparent p-5 pt-16">
                                <h2 className="font-site-display text-xl font-bold text-white sm:text-2xl">
                                    {activeDish.name}
                                </h2>
                                <div className="mt-2 flex flex-wrap items-center gap-2">
                                    <span className="rounded-full bg-white/10 px-3 py-1 text-xs font-bold text-white">
                                        {activeDish.price}
                                    </span>
                                    <span className="rounded-full bg-white/10 px-3 py-1 text-xs font-semibold text-white">
                                        {activeDish.calories} kcal
                                    </span>
                                    <span className="rounded-full bg-white/10 px-3 py-1 text-xs font-semibold text-white">
                                        {activeDish.protein}g protein
                                    </span>
                                </div>
                            </div>
                        </div>
                    )}
                </div>

                {/* Accordion strip: the selected best seller expands with
                    its full description; the rest stay collapsed. Mobile
                    keeps a compact 2x2 grid. */}
                {count > 0 && (
                    <div
                        role="group"
                        aria-label="Best sellers"
                        onKeyDown={onKeyDown}
                        className="mt-6 grid grid-cols-2 gap-3 lg:mt-8 lg:flex lg:gap-3"
                    >
                        {dishes.map((dish, index) => (
                            <BentoTile
                                key={dish.id}
                                dish={dish}
                                expanded={index === selected}
                                onSelect={() => setSelected(index)}
                            />
                        ))}
                    </div>
                )}

                {/* Mobile: CTA and promo card below the food. */}
                <div className="mt-6 flex justify-center lg:hidden">
                    <OrderCta orderHref={orderHref} dish={activeDish} />
                </div>

                {promotion && (
                    <div className="mt-5 mx-auto w-full max-w-sm rounded-2xl border border-site-muted/20 bg-site-surface p-4 text-center lg:hidden">
                        <p className="text-[11px] font-bold tracking-[0.25em] text-site-accent uppercase">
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

            {/* Screen reader announcement when the dish changes. */}
            <p className="sr-only" aria-live="polite">
                {activeDish
                    ? `Selected dish: ${activeDish.name}, ${activeDish.price}`
                    : undefined}
            </p>
        </section>
    );
}
