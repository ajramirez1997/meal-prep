import { Link } from '@inertiajs/react';
import { ArrowRight, Leaf } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { MouseEvent } from 'react';
import { cn } from '@/lib/utils';
import { useSite } from '@/hooks/use-site';

type MealChoice = 'lunch' | 'dinner' | 'both';

type Tier = { calories: number; protein: number };

/**
 * Calorie tiers per meal selection. Values mirror the seeded CalorieTier
 * rows; Phase 3 will read them from the API instead.
 */
const MEAL_TIERS: Tier[] = [
    { calories: 400, protein: 25 },
    { calories: 500, protein: 30 },
    { calories: 700, protein: 40 },
];

const BOTH_TIERS: Tier[] = [
    { calories: 800, protein: 50 },
    { calories: 1000, protein: 65 },
    { calories: 1400, protein: 90 },
];

const MEAL_LABELS: Record<MealChoice, string> = {
    lunch: 'Lunch only',
    dinner: 'Dinner only',
    both: 'Lunch + Dinner',
};

/** Reference daily intake used to draw the nutrition ring. */
const REFERENCE_CALORIES = 2000;

const DEFAULT_TIER: Record<MealChoice, number> = {
    lunch: 500,
    dinner: 500,
    both: 1000,
};

type LeafHelperProps = {
    planHref: string;
};

/**
 * Leaf & Measure signature: a light, airy calorie target helper. The
 * visitor picks meals and a calorie tier and sees the daily calorie and
 * protein targets a plan would aim for — a convenience preview, not
 * medical advice.
 */
export default function LeafHelper({ planHref }: LeafHelperProps) {
    const site = useSite();
    const [meals, setMeals] = useState<MealChoice>('both');
    const [calories, setCalories] = useState<number>(DEFAULT_TIER.both);

    const tiers = meals === 'both' ? BOTH_TIERS : MEAL_TIERS;

    // Reset to the default tier of the newly selected meals group.
    useEffect(() => {
        setCalories(DEFAULT_TIER[meals]);
    }, [meals]);

    const tier = tiers.find((candidate) => candidate.calories === calories) ?? tiers[1];
    const ringPercent = Math.min(1, tier.calories / REFERENCE_CALORIES);
    const ringCircumference = 2 * Math.PI * 52;
    const ringOffset = ringCircumference * (1 - ringPercent);

    const pickMeals = (event: MouseEvent<HTMLButtonElement>, choice: MealChoice) => {
        event.preventDefault();
        setMeals(choice);
    };

    return (
        <section aria-labelledby="leaf-helper-heading" className="px-4 py-14 sm:px-6 md:py-20">
            <div className="relative mx-auto w-full max-w-6xl overflow-hidden rounded-3xl bg-site-surface p-8 shadow-sm md:p-14">
                {/* Organic leaf shapes. */}
                <div
                    aria-hidden="true"
                    className="pointer-events-none absolute -top-16 -left-16 size-56 bg-site-accent/10"
                    style={{ borderRadius: '58% 42% 55% 45% / 55% 48% 52% 45%' }}
                />
                <div
                    aria-hidden="true"
                    className="pointer-events-none absolute -right-20 -bottom-24 size-72 bg-site-accent/8"
                    style={{ borderRadius: '45% 55% 48% 52% / 52% 45% 55% 48%' }}
                />

                <div className="relative grid gap-10 lg:grid-cols-[1.1fr_1fr] lg:items-center">
                    <div>
                        <p className="flex items-center gap-2 text-[11px] font-bold tracking-[0.3em] text-site-accent uppercase">
                            <Leaf className="size-4" aria-hidden="true" />
                            Plan preview
                        </p>
                        <h2
                            id="leaf-helper-heading"
                            className="mt-4 font-site-display text-3xl leading-tight font-extrabold text-site-text md:text-5xl"
                        >
                            Find your calorie target
                        </h2>
                        <p className="mt-4 max-w-lg text-base leading-relaxed text-site-muted">
                            Pick the meals you want covered and a comfort level,
                            and we&apos;ll show the daily targets a{' '}
                            {site.name} plan would aim for. Full plan building
                            arrives with online ordering.
                        </p>

                        {/* Meals selection. */}
                        <div className="mt-8">
                            <p className="text-xs font-bold tracking-[0.2em] text-site-muted uppercase">
                                I want meals for
                            </p>
                            <div className="mt-3 flex flex-wrap gap-2">
                                {(Object.keys(MEAL_LABELS) as MealChoice[]).map((choice) => (
                                    <button
                                        key={choice}
                                        type="button"
                                        aria-pressed={meals === choice}
                                        onClick={(event) => pickMeals(event, choice)}
                                        className={cn(
                                            'min-h-11 cursor-pointer rounded-full px-5 text-sm font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-site-accent',
                                            meals === choice
                                                ? 'bg-site-accent text-site-on-accent'
                                                : 'border border-site-muted/30 bg-site-bg text-site-text hover:border-site-accent',
                                        )}
                                    >
                                        {MEAL_LABELS[choice]}
                                    </button>
                                ))}
                            </div>
                        </div>

                        {/* Calorie tier selection. */}
                        <div className="mt-6">
                            <p className="text-xs font-bold tracking-[0.2em] text-site-muted uppercase">
                                Daily {meals === 'both' ? 'total' : 'meal'} target
                            </p>
                            <div className="mt-3 flex flex-wrap gap-2">
                                {tiers.map((candidate) => (
                                    <button
                                        key={candidate.calories}
                                        type="button"
                                        aria-pressed={calories === candidate.calories}
                                        onClick={() => setCalories(candidate.calories)}
                                        className={cn(
                                            'min-h-11 min-w-16 cursor-pointer rounded-full px-4 text-sm font-bold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-site-accent',
                                            calories === candidate.calories
                                                ? 'bg-site-accent text-site-on-accent'
                                                : 'border border-site-muted/30 bg-site-bg text-site-text hover:border-site-accent',
                                        )}
                                    >
                                        {candidate.calories} kcal
                                    </button>
                                ))}
                            </div>
                        </div>
                    </div>

                    {/* Summary card with nutrition ring and protein bar. */}
                    <div className="rounded-2xl bg-site-cream p-6 md:p-8">
                        <p className="text-center text-xs font-bold tracking-[0.2em] text-site-muted uppercase">
                            Your daily targets
                        </p>

                        <div className="mt-6 flex items-center justify-center gap-6">
                            <div className="relative size-32 shrink-0">
                                <svg
                                    viewBox="0 0 120 120"
                                    className="size-full -rotate-90"
                                    role="img"
                                    aria-label={`Calorie target: ${tier.calories} of a 2000 calorie reference day`}
                                >
                                    <circle
                                        cx="60"
                                        cy="60"
                                        r="52"
                                        fill="none"
                                        strokeWidth="10"
                                        className="stroke-site-accent/15"
                                    />
                                    <circle
                                        cx="60"
                                        cy="60"
                                        r="52"
                                        fill="none"
                                        strokeWidth="10"
                                        strokeLinecap="round"
                                        className="stroke-site-accent transition-[stroke-dashoffset] duration-500"
                                        strokeDasharray={ringCircumference}
                                        strokeDashoffset={ringOffset}
                                    />
                                </svg>
                                <div className="absolute inset-0 flex flex-col items-center justify-center">
                                    <span className="text-2xl font-extrabold text-site-text">
                                        {tier.calories}
                                    </span>
                                    <span className="text-[10px] font-bold tracking-wider text-site-muted uppercase">
                                        kcal
                                    </span>
                                </div>
                            </div>

                            <dl className="space-y-4">
                                <div>
                                    <dt className="text-[11px] font-bold tracking-[0.15em] text-site-muted uppercase">
                                        Calories
                                    </dt>
                                    <dd className="text-xl font-extrabold text-site-text">
                                        {tier.calories} kcal
                                    </dd>
                                </div>
                                <div>
                                    <dt className="text-[11px] font-bold tracking-[0.15em] text-site-muted uppercase">
                                        Protein
                                    </dt>
                                    <dd className="text-xl font-extrabold text-site-text">
                                        {tier.protein} g
                                    </dd>
                                </div>
                                <div>
                                    <dt className="text-[11px] font-bold tracking-[0.15em] text-site-muted uppercase">
                                        Meals
                                    </dt>
                                    <dd className="text-sm font-semibold text-site-text">
                                        {MEAL_LABELS[meals]}
                                    </dd>
                                </div>
                            </dl>
                        </div>

                        <Link
                            href={planHref}
                            className="mt-8 flex min-h-11 w-full items-center justify-center gap-2 rounded-full bg-site-accent px-6 text-sm font-bold text-site-on-accent transition-colors hover:bg-site-accent-strong"
                        >
                            Start my plan
                            <ArrowRight className="size-4" aria-hidden="true" />
                        </Link>
                        <p className="mt-4 text-center text-xs leading-relaxed text-site-muted">
                            For convenience only — targets are a starting
                            point, not medical or dietary advice.
                        </p>
                    </div>
                </div>
            </div>
        </section>
    );
}
