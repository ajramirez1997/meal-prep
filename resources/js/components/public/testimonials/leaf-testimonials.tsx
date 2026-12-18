import { Quote, Star } from 'lucide-react';
import { cn } from '@/lib/utils';
import type { SiteTestimonial } from '@/types';

/**
 * Leaf & Measure testimonials: the approved airy card grid. Kept exactly
 * as the client approved it — do not restyle.
 */
export default function LeafTestimonials({ testimonials }: { testimonials: SiteTestimonial[] }) {
    return (
        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4 lg:gap-6">
            {testimonials.map((testimonial) => (
                <figure
                    key={testimonial.id}
                    className="flex h-full flex-col rounded-2xl bg-site-surface p-5 shadow-sm"
                >
                    <div className="flex items-center justify-between">
                        <div
                            className="flex gap-0.5"
                            role="img"
                            aria-label={`Rated ${testimonial.rating} out of 5 stars`}
                        >
                            {Array.from({ length: 5 }, (_, star) => (
                                <Star
                                    key={star}
                                    aria-hidden="true"
                                    className={cn(
                                        'size-3.5',
                                        star < testimonial.rating
                                            ? 'fill-site-accent text-site-accent'
                                            : 'text-site-muted/40',
                                    )}
                                />
                            ))}
                        </div>
                        <Quote aria-hidden="true" className="size-5 text-site-accent/40" />
                    </div>

                    <blockquote className="mt-3 flex-1 text-sm leading-relaxed text-site-text">
                        “{testimonial.quote}”
                    </blockquote>

                    <figcaption className="mt-4 flex items-end justify-between gap-2">
                        <div className="min-w-0">
                            <p className="truncate text-sm font-bold text-site-text">
                                {testimonial.name}
                            </p>
                            {testimonial.location && (
                                <p className="truncate text-xs text-site-muted">
                                    {testimonial.location}
                                </p>
                            )}
                        </div>
                        {testimonial.is_sample && (
                            <span className="shrink-0 rounded-full border border-site-muted/30 px-2 py-0.5 text-[10px] font-bold tracking-wider text-site-muted uppercase">
                                Sample
                            </span>
                        )}
                    </figcaption>
                </figure>
            ))}
        </div>
    );
}
