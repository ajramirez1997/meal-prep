import { Link } from '@inertiajs/react';
import { ArrowRight, Plus, Sun } from 'lucide-react';
import { useState } from 'react';
import DishImage from '@/components/public/dish-image';
import FruitSlice from '@/components/public/fruit-slice';
import { cn } from '@/lib/utils';
import type { SiteDish } from '@/types';

type TraySlotProps = {
    dish: SiteDish | null;
    onToggle: () => void;
};

/**
 * One slot in the visual tray: empty slots show a plus mark, filled slots
 * show the dish photo. Visual only — the real box builder lands in Phase 3.
 */
function TraySlot({ dish, onToggle }: TraySlotProps) {
    return (
        <button
            type="button"
            onClick={onToggle}
            aria-label={
                dish
                    ? `Remove ${dish.name} from the box`
                    : 'Add a dish to the box'
            }
            className={cn(
                'site-bob group relative aspect-square w-full cursor-pointer overflow-hidden rounded-full border-2 transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-site-text',
                dish
                    ? 'border-site-accent'
                    : 'border-dashed border-site-accent/50 bg-site-bg/60 hover:bg-site-bg',
            )}
        >
            {dish ? (
                <>
                    <DishImage dish={dish} className="h-full w-full" />
                    <span className="absolute inset-x-1.5 bottom-1.5 truncate rounded-full bg-site-text/70 px-2 py-0.5 text-center text-[9px] font-bold text-site-bg">
                        {dish.name}
                    </span>
                </>
            ) : (
                <span className="flex h-full items-center justify-center text-site-accent/70">
                    <Plus className="size-5" aria-hidden="true" />
                </span>
            )}
        </button>
    );
}

const SLOTS_PER_ROW = 5;

type SunnyBuilderProps = {
    dishes: SiteDish[];
    boxHref: string;
};

/**
 * Sunny Crate signature: "Build Your Box" — a playful color-block section
 * with circular fruit-slice shapes, a sticker-style badge and a visual tray
 * of lunch and dinner slots the visitor can fill. Filling is conceptual;
 * the real builder arrives with Phase 3 ordering.
 */
export default function SunnyBuilder({ dishes, boxHref }: SunnyBuilderProps) {
    // Per-slot state: null = empty, otherwise an index into `dishes`.
    // Repeated taps cycle empty -> dish 0 -> ... -> empty again.
    const [slots, setSlots] = useState<(number | null)[]>(
        Array(SLOTS_PER_ROW * 2).fill(null),
    );

    const toggleSlot = (slotIndex: number) => {
        setSlots((current) =>
            current.map((value, index) => {
                if (index !== slotIndex) {
                    return value;
                }

                if (dishes.length === 0) {
                    return null;
                }

                if (value === null) {
                    return 0;
                }

                return value + 1 >= dishes.length ? null : value + 1;
            }),
        );
    };

    const slotDish = (value: number | null): SiteDish | null =>
        value === null ? null : (dishes[value % Math.max(1, dishes.length)] ?? null);

    const rows = ['Lunch', 'Dinner'];

    return (
        <section aria-labelledby="sunny-builder-heading" className="px-4 py-14 sm:px-6 md:py-20">
            <div className="relative mx-auto w-full max-w-6xl overflow-hidden rounded-3xl bg-site-cream p-8 md:p-14">
                {/* Fruit-slice decorations. */}
                <FruitSlice className="pointer-events-none absolute -top-8 -left-8 size-24 rotate-12 text-site-accent/50 md:size-32" />
                <FruitSlice className="pointer-events-none absolute -right-10 -bottom-10 size-28 -rotate-6 text-site-accent-strong/40 md:size-40" />
                <div
                    aria-hidden="true"
                    className="pointer-events-none absolute top-10 right-[30%] hidden size-16 rounded-full border-4 border-dashed border-site-accent/30 lg:block"
                />

                {/* Sticker-style badge. */}
                <p className="absolute top-6 right-6 hidden rotate-6 rounded-full border-2 border-dashed border-site-text/60 bg-site-bg px-4 py-1.5 text-xs font-extrabold tracking-widest text-site-text uppercase shadow-md md:block">
                    ★ Build &amp; save ★
                </p>

                <div className="relative max-w-2xl">
                    <p className="flex items-center gap-2 text-[11px] font-bold tracking-[0.3em] text-site-accent-strong uppercase">
                        <Sun className="size-4" aria-hidden="true" />
                        Your week, your way
                    </p>
                    <h2
                        id="sunny-builder-heading"
                        className="mt-4 font-site-display text-3xl leading-tight font-extrabold text-site-text md:text-5xl"
                    >
                        Build Your Box
                    </h2>
                    <p className="mt-4 text-base leading-relaxed text-site-muted">
                        Fill your lunch and dinner slots with bright, tasty
                        dishes — or let a calorie plan fill them for you. Tap a
                        slot to see how your box comes together.
                    </p>
                </div>

                {/* Visual tray. */}
                <div className="relative mt-8 space-y-5 md:mt-10">
                    {rows.map((label, rowIndex) => (
                        <div key={label}>
                            <p className="mb-2 flex items-center gap-1.5 text-xs font-extrabold tracking-[0.2em] text-site-text uppercase">
                                <Sun className="size-3.5 text-site-accent-strong" aria-hidden="true" />
                                {label}
                            </p>
                            <div className="grid grid-cols-5 gap-2 sm:max-w-xl sm:gap-3">
                                {Array.from({ length: SLOTS_PER_ROW }, (_, colIndex) => {
                                    const slotIndex = rowIndex * SLOTS_PER_ROW + colIndex;
                                    const value = slots[slotIndex] ?? null;

                                    return (
                                        <TraySlot
                                            key={slotIndex}
                                            dish={slotDish(value)}
                                            onToggle={() => toggleSlot(slotIndex)}
                                        />
                                    );
                                })}
                            </div>
                        </div>
                    ))}
                </div>

                <div className="relative mt-8 flex flex-wrap items-center gap-4">
                    <Link
                        href={boxHref}
                        className="inline-flex min-h-11 items-center gap-2 rounded-full bg-site-accent px-6 text-sm font-bold text-site-on-accent transition-colors hover:bg-site-accent-strong"
                    >
                        Build my box
                        <ArrowRight className="size-4" aria-hidden="true" />
                    </Link>
                    <span className="text-sm text-site-muted">
                        Visual preview — the full box builder arrives with
                        online ordering.
                    </span>
                </div>
            </div>
        </section>
    );
}
