import { Star } from 'lucide-react';
import { cn } from '@/lib/utils';
import type { SiteTestimonial } from '@/types';

type StarsProps = { rating: number; className?: string };

function Stars({ rating, className }: StarsProps) {
    return (
        <div className={cn('flex gap-0.5', className)} role="img" aria-label={`Rated ${rating} out of 5 stars`}>
            {Array.from({ length: 5 }, (_, star) => (
                <Star
                    key={star}
                    aria-hidden="true"
                    className={cn(
                        'size-3.5',
                        star < rating ? 'fill-site-accent text-site-accent' : 'text-site-muted/30',
                    )}
                />
            ))}
        </div>
    );
}

/**
 * Onyx Table testimonials: a premium editorial composition — one large
 * serif pull-quote beside a quiet column of compact mentions, like a
 * magazine review page. Deliberately different from Leaf's card grid.
 */
export default function OnyxTestimonials({ testimonials }: { testimonials: SiteTestimonial[] }) {
    if (testimonials.length === 0) {
        return null;
    }

    const [featured, ...rest] = testimonials;
    const compact = rest.slice(0, 4);

    return (
        <div className="grid gap-6 lg:grid-cols-[1.35fr_1fr] lg:gap-10">
            {/* Featured pull-quote. */}
            <figure className="relative flex h-full flex-col justify-between overflow-hidden rounded-3xl border border-site-accent/25 bg-site-surface p-7 sm:p-10">
                <span
                    aria-hidden="true"
                    className="pointer-events-none absolute -top-6 right-4 font-site-display text-[7rem] leading-none font-black text-site-accent/15 select-none"
                >
                    ”
                </span>
                <div>
                    <Stars rating={featured.rating} />
                    <blockquote className="mt-5 font-site-display text-xl leading-snug font-medium text-site-text italic sm:text-2xl">
                        “{featured.quote}”
                    </blockquote>
                </div>
                <figcaption className="mt-8 flex items-end justify-between gap-3">
                    <div className="min-w-0">
                        <p className="truncate font-site-display text-base font-bold text-site-text">
                            {featured.name}
                        </p>
                        {featured.location && (
                            <p className="mt-0.5 text-[11px] tracking-[0.18em] text-site-muted uppercase">
                                {featured.location}
                            </p>
                        )}
                    </div>
                    {featured.is_sample && (
                        <span className="shrink-0 rounded-full border border-site-accent/40 px-2.5 py-1 text-[10px] font-bold tracking-wider text-site-accent uppercase">
                            Sample
                        </span>
                    )}
                </figcaption>
            </figure>

            {/* Compact mentions column. */}
            <div className="flex flex-col gap-4">
                {compact.map((testimonial) => (
                    <figure
                        key={testimonial.id}
                        className="flex-1 rounded-2xl border border-site-muted/15 bg-site-surface/60 p-5"
                    >
                        <Stars rating={testimonial.rating} />
                        <blockquote className="mt-2.5 line-clamp-3 text-sm leading-relaxed text-site-text/90">
                            “{testimonial.quote}”
                        </blockquote>
                        <figcaption className="mt-3 flex items-center justify-between gap-2">
                            <p className="truncate text-xs font-bold text-site-text">
                                {testimonial.name}
                                {testimonial.location && (
                                    <span className="font-normal text-site-muted">
                                        {' '}
                                        · {testimonial.location}
                                    </span>
                                )}
                            </p>
                            {testimonial.is_sample && (
                                <span className="shrink-0 rounded-full border border-site-muted/25 px-2 py-0.5 text-[9px] font-bold tracking-wider text-site-muted uppercase">
                                    Sample
                                </span>
                            )}
                        </figcaption>
                    </figure>
                ))}
            </div>
        </div>
    );
}
