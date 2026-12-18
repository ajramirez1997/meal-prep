import { ChefHat } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Link } from '@inertiajs/react';
import { formatCutoffTime } from '@/lib/format';
import { isDarkColor } from '@/lib/site-style';
import { useSite } from '@/hooks/use-site';
import type { SiteDish } from '@/types';

const MANILA_UTC_OFFSET_HOURS = 8; // Asia/Manila is UTC+8 year-round (no DST).

/**
 * The next 5:00 PM Asia/Manila order cut-off as a UTC timestamp. 17:00 in
 * Manila is 09:00 UTC, so the math can stay on UTC dates.
 */
function nextCutoffUtc(now: number): number {
    const date = new Date(now);
    const cutoffHourUtc = 17 - MANILA_UTC_OFFSET_HOURS; // 17:00 Manila == 09:00 UTC
    const cutoff = Date.UTC(
        date.getUTCFullYear(),
        date.getUTCMonth(),
        date.getUTCDate(),
        cutoffHourUtc,
    );

    return now < cutoff ? cutoff : cutoff + 86_400_000;
}

function formatRemaining(ms: number): string {
    const total = Math.max(0, Math.floor(ms / 1000));
    const hours = String(Math.floor(total / 3600)).padStart(2, '0');
    const minutes = String(Math.floor((total % 3600) / 60)).padStart(2, '0');
    const seconds = String(total % 60).padStart(2, '0');

    return `${hours}:${minutes}:${seconds}`;
}

type OnyxSelectionProps = {
    dishes: SiteDish[];
    cutoffTime: string;
    orderHref: string;
};

/**
 * Onyx Table signature: "Chef's Weekly Selection" — a dark editorial block
 * with the week's chef picks and a live countdown to the next order
 * cut-off. Time renders server-side as placeholders and ticks after mount,
 * so SSR and hydration always match.
 */
export default function OnyxSelection({ dishes, cutoffTime, orderHref }: OnyxSelectionProps) {
    const site = useSite();
    const dark = isDarkColor(site.palette.bg);
    const [remaining, setRemaining] = useState<string | null>(null);

    useEffect(() => {
        let cutoff = nextCutoffUtc(Date.now());

        const tick = () => {
            const now = Date.now();

            if (now >= cutoff) {
                cutoff = nextCutoffUtc(now);
            }

            setRemaining(formatRemaining(cutoff - now));
        };

        tick();
        const id = window.setInterval(tick, 1000);

        return () => window.clearInterval(id);
    }, []);

    const parts = (remaining ?? '--:--:--').split(':');

    return (
        <section aria-labelledby="onyx-selection-heading" className="px-4 py-14 sm:px-6 md:py-20">
            <div
                className="relative mx-auto w-full max-w-6xl overflow-hidden rounded-3xl border border-site-muted/15 bg-site-surface p-8 md:p-14"
            >
                {/* Subtle accent glow, stronger on dark storefronts. */}
                <div
                    aria-hidden="true"
                    className="pointer-events-none absolute -top-24 -right-24 size-80 rounded-full opacity-60"
                    style={{
                        background: `radial-gradient(circle, ${site.palette.accent}${dark ? '55' : '22'} 0%, transparent 70%)`,
                    }}
                />

                <div className="relative grid gap-10 lg:grid-cols-[1.2fr_1fr] lg:items-center">
                    <div>
                        <p className="flex items-center gap-2 text-[11px] font-bold tracking-[0.3em] text-site-accent uppercase">
                            <ChefHat className="size-4" aria-hidden="true" />
                            This week only
                        </p>
                        <h2
                            id="onyx-selection-heading"
                            className="mt-4 font-site-display text-3xl leading-tight font-black text-site-text md:text-5xl"
                        >
                            Chef&rsquo;s Weekly Selection
                        </h2>
                        <p className="mt-4 max-w-lg text-base leading-relaxed text-site-muted">
                            Each week our chefs choose a short list of signature
                            dishes, prep them to order and deliver them chilled
                            and ready to plate. When the kitchen closes, the
                            list closes with it.
                        </p>

                        <div className="mt-8 flex flex-wrap items-center gap-3">
                            <Link
                                href={orderHref}
                                className="inline-flex min-h-11 items-center rounded-full bg-site-accent px-6 text-sm font-bold tracking-wide text-site-on-accent transition-colors hover:bg-site-accent-strong"
                            >
                                RESERVE THIS WEEK&rsquo;S MENU
                            </Link>
                        </div>

                        {dishes.length > 0 && (
                            <ul className="mt-8 space-y-3">
                                {dishes.map((dish) => (
                                    <li
                                        key={dish.id}
                                        className="flex items-center justify-between gap-3 border-b border-site-muted/15 pb-3 text-sm last:border-b-0"
                                    >
                                        <span className="font-medium text-site-text">
                                            {dish.name}
                                        </span>
                                        <span className="shrink-0 font-semibold text-site-accent">
                                            {dish.price}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>

                    <div className="rounded-2xl border border-site-muted/15 bg-site-bg/60 p-6 md:p-8">
                        <p className="text-[11px] font-bold tracking-[0.3em] text-site-muted uppercase">
                            Order within
                        </p>
                        <div className="mt-4 flex items-end gap-2">
                            {parts.map((part, index) => (
                                <div key={index} className="flex items-end gap-2">
                                    {index > 0 && (
                                        <span
                                            aria-hidden="true"
                                            className="pb-3 font-site-display text-2xl font-bold text-site-muted"
                                        >
                                            :
                                        </span>
                                    )}
                                    <div className="text-center">
                                        <p className="font-site-display text-4xl font-black tabular-nums text-site-text md:text-5xl">
                                            {part}
                                        </p>
                                        <p className="mt-1 text-[10px] font-bold tracking-[0.2em] text-site-muted uppercase">
                                            {['hours', 'minutes', 'seconds'][index]}
                                        </p>
                                    </div>
                                </div>
                            ))}
                        </div>
                        <p className="mt-5 text-sm leading-relaxed text-site-muted">
                            Orders placed after{' '}
                            <span className="font-semibold text-site-text">
                                {formatCutoffTime(cutoffTime)}
                            </span>{' '}
                            (Asia/Manila) start the following day. Set your
                            table before the clock runs out.
                        </p>
                    </div>
                </div>
            </div>
        </section>
    );
}
