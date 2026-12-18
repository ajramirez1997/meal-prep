import { Link, usePage } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, ShoppingBag } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { PointerEvent as ReactPointerEvent } from 'react';
import DishImage from '@/components/public/dish-image';
import SectionHeading from '@/components/public/section-heading';
import { useMediaQuery } from '@/hooks/use-media-query';
import { usePrefersReducedMotion } from '@/hooks/use-prefers-reduced-motion';
import { useSite } from '@/hooks/use-site';
import { siteOrderHref } from '@/lib/site-navigation';
import { cn } from '@/lib/utils';
import type { SiteDish } from '@/types';

const AUTO_SCROLL_MS = 4000;
const TRANSITION_MS = 500;
/** Extra cloned slides appended for the seamless loop. */
const MAX_VISIBLE = 4;

/**
 * Popular dishes carousel: 4 cards on desktop, 2 on tablet, 1 on mobile.
 * Auto-scrolls slowly only while the section is on screen and the tab is
 * active, pauses on hover/focus, and never auto-moves under reduced motion.
 * Arrows and touch swipe work; the loop wraps seamlessly via clones.
 */
export default function PopularCarousel({ dishes }: { dishes: SiteDish[] }) {
    const site = useSite();
    const { auth } = usePage().props;
    const isAuthenticated = auth.user !== null;

    const reducedMotion = usePrefersReducedMotion();
    const isDesktop = useMediaQuery('(min-width: 1024px)');
    const isTablet = useMediaQuery('(min-width: 640px)');
    const visible = isDesktop ? 4 : isTablet ? 2 : 1;

    const [index, setIndex] = useState(0);
    const [animated, setAnimated] = useState(true);
    const [paused, setPaused] = useState(false);
    const [inView, setInView] = useState(false);
    const [tabVisible, setTabVisible] = useState(true);
    const [dragX, setDragX] = useState(0);
    const [isDragging, setIsDragging] = useState(false);
    const dragStartX = useRef<number | null>(null);
    const viewportRef = useRef<HTMLDivElement>(null);
    const sectionRef = useRef<HTMLElement>(null);

    const count = dishes.length;
    const stepPercent = 100 / visible;

    // Only render once we have dishes; the section keeps markup light when empty.
    if (count === 0) {
        return null;
    }

    // Slides plus clones of the first few dishes for the seamless wrap.
    const slides = [...dishes, ...dishes.slice(0, Math.min(MAX_VISIBLE, count))];

    const next = () => setIndex((current) => Math.min(current + 1, count));
    const prev = () => {
        if (index > 0) {
            setIndex(index - 1);
            return;
        }
        // Jump to the cloned tail, then animate back one step.
        setAnimated(false);
        setIndex(count);
        requestAnimationFrame(() =>
            requestAnimationFrame(() => {
                setAnimated(true);
                setIndex(count - 1);
            }),
        );
    };

    // Forward wrap: after sliding onto the clones, snap back without motion.
    useEffect(() => {
        if (index < count) {
            return;
        }

        const timeout = window.setTimeout(() => {
            setAnimated(false);
            setIndex(0);
            requestAnimationFrame(() =>
                requestAnimationFrame(() => setAnimated(true)),
            );
        }, TRANSITION_MS + 50);

        return () => window.clearTimeout(timeout);
    }, [index, count]);

    // Track whether the carousel is on screen.
    useEffect(() => {
        const element = sectionRef.current;

        if (!element) {
            return;
        }

        const observer = new IntersectionObserver(
            ([entry]) => setInView(entry.isIntersecting),
            { threshold: 0.25 },
        );

        observer.observe(element);

        return () => observer.disconnect();
    }, []);

    // Track whether the tab is active.
    useEffect(() => {
        const update = () => setTabVisible(document.visibilityState === 'visible');

        update();
        document.addEventListener('visibilitychange', update);

        return () => document.removeEventListener('visibilitychange', update);
    }, []);

    // Auto-scroll only under all pause conditions being clear.
    useEffect(() => {
        if (reducedMotion || paused || !inView || !tabVisible || count <= visible) {
            return;
        }

        const id = window.setInterval(
            () => setIndex((current) => Math.min(current + 1, count)),
            AUTO_SCROLL_MS,
        );

        return () => window.clearInterval(id);
    }, [reducedMotion, paused, inView, tabVisible, count, visible]);

    // Drag-to-scroll with the pointer (mouse and touch): track the pointer,
    // offset the track live, and turn the release into next/prev when the
    // drag passes a third of a card's width.
    const onPointerDown = (event: ReactPointerEvent<HTMLDivElement>) => {
        if (event.pointerType === 'mouse' && event.button !== 0) {
            return;
        }

        dragStartX.current = event.clientX;
        setIsDragging(true);
        setPaused(true);
        event.currentTarget.setPointerCapture(event.pointerId);
    };

    const onPointerMove = (event: ReactPointerEvent<HTMLDivElement>) => {
        if (dragStartX.current === null) {
            return;
        }

        setDragX(event.clientX - dragStartX.current);
    };

    const endDrag = (event: ReactPointerEvent<HTMLDivElement>) => {
        const startX = dragStartX.current;

        if (startX === null) {
            return;
        }

        dragStartX.current = null;
        setIsDragging(false);
        setDragX(0);

        if (event.pointerType !== 'mouse') {
            setPaused(false);
        }

        const viewportWidth = viewportRef.current?.clientWidth ?? 600;
        const threshold = Math.max(40, viewportWidth / visible / 3);
        const deltaX = event.clientX - startX;

        if (deltaX < -threshold) {
            next();
        } else if (deltaX > threshold) {
            prev();
        }
    };

    return (
        <section
            ref={sectionRef}
            aria-roledescription="carousel"
            aria-label="Popular dishes"
            className="py-14 md:py-20"
            onMouseEnter={() => setPaused(true)}
            onMouseLeave={() => setPaused(false)}
            onFocusCapture={() => setPaused(true)}
            onBlurCapture={(event) => {
                const related = event.relatedTarget;

                if (!(related instanceof Node) || !event.currentTarget.contains(related)) {
                    setPaused(false);
                }
            }}
        >
            <div className="mx-auto w-full max-w-6xl px-4 sm:px-6">
                <SectionHeading
                    pre="Our"
                    pill="popular"
                    post="dishes"
                    subtitle="The meals our customers order again and again."
                />

                {/* Arrows sit outside the cards on both sides; the track
                    between them is grabbable — drag with mouse or touch. */}
                <div className="mt-10 flex items-center gap-2 md:mt-12 md:gap-3">
                    <button
                        type="button"
                        onClick={prev}
                        aria-label="Previous dishes"
                        className="flex size-11 shrink-0 items-center justify-center rounded-full border border-site-muted/20 bg-site-surface text-site-text shadow-sm transition-colors hover:border-site-accent hover:text-site-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-site-accent"
                    >
                        <ChevronLeft className="size-4" aria-hidden="true" />
                    </button>

                    <div
                        ref={viewportRef}
                        onPointerDown={onPointerDown}
                        onPointerMove={onPointerMove}
                        onPointerUp={endDrag}
                        onPointerCancel={endDrag}
                        onDragStart={(event) => event.preventDefault()}
                        className={cn(
                            'min-w-0 flex-1 touch-pan-y overflow-hidden select-none',
                            isDragging ? 'cursor-grabbing' : 'cursor-grab',
                        )}
                    >
                        <ul
                            className="flex items-stretch"
                            style={{
                                transform: `translateX(calc(-${index * stepPercent}% + ${dragX}px))`,
                                transition:
                                    animated && !isDragging
                                        ? `transform ${TRANSITION_MS}ms ease`
                                        : 'none',
                            }}
                        >
                            {slides.map((dish, slideIndex) => (
                                <li
                                    key={`${dish.id}-${slideIndex}`}
                                    aria-hidden={slideIndex >= count}
                                    className={cn(
                                        'min-w-0 flex-none px-1.5 sm:px-2',
                                        'basis-full sm:basis-1/2 lg:basis-1/4',
                                    )}
                                >
                                    {/* Uniform card structure: circular dish
                                        photo, name + price, description, then
                                        chips pinned to the same bottom edge —
                                        every card in a row shares one height. */}
                                    <article className="flex h-full flex-col rounded-2xl bg-site-surface p-3.5 shadow-sm sm:p-4">
                                        <DishImage
                                            dish={dish}
                                            shape="circle"
                                            className="aspect-square w-full"
                                        />
                                        <div className="mt-3 flex flex-1 flex-col gap-2">
                                            <div className="flex items-start justify-between gap-2">
                                                <h3 className="text-sm leading-snug font-bold text-site-text md:text-base">
                                                    {dish.name}
                                                </h3>
                                                <p className="shrink-0 text-sm font-extrabold text-site-accent">
                                                    {dish.price}
                                                </p>
                                            </div>
                                            <p className="line-clamp-2 text-xs leading-relaxed text-site-muted md:text-sm">
                                                {dish.description}
                                            </p>
                                            {/* Chips sit on the site's light
                                                cream surface, so they always
                                                use a palette-independent dark
                                                ink (never site-text, which is
                                                off-white on dark storefronts
                                                like Onyx). */}
                                            <div className="mt-auto flex flex-wrap gap-1.5 pt-1">
                                                <span className="rounded-full bg-site-cream px-2.5 py-1 text-xs font-semibold text-neutral-900">
                                                    {dish.calories} kcal
                                                </span>
                                                <span className="rounded-full bg-site-cream px-2.5 py-1 text-xs font-semibold text-neutral-900">
                                                    {dish.protein}g protein
                                                </span>
                                            </div>
                                            {/* One identical button on every
                                                card keeps the row heights
                                                uniform; guests are routed
                                                through login with the dish
                                                preselected after signing in. */}
                                            <Link
                                                href={siteOrderHref(
                                                    site,
                                                    isAuthenticated,
                                                    dish.slug,
                                                )}
                                                tabIndex={
                                                    slideIndex >= count
                                                        ? -1
                                                        : undefined
                                                }
                                                className="mt-2.5 inline-flex min-h-11 w-full items-center justify-center gap-1.5 rounded-full bg-site-accent px-4 text-sm font-bold text-site-on-accent transition-colors hover:bg-site-accent-strong focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-site-accent"
                                            >
                                                <ShoppingBag
                                                    className="size-4"
                                                    aria-hidden="true"
                                                />
                                                Order Now
                                            </Link>
                                        </div>
                                    </article>
                                </li>
                            ))}
                        </ul>
                    </div>

                    <button
                        type="button"
                        onClick={next}
                        aria-label="Next dishes"
                        className="flex size-11 shrink-0 items-center justify-center rounded-full border border-site-muted/20 bg-site-surface text-site-text shadow-sm transition-colors hover:border-site-accent hover:text-site-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-site-accent"
                    >
                        <ChevronRight className="size-4" aria-hidden="true" />
                    </button>
                </div>
            </div>
        </section>
    );
}
