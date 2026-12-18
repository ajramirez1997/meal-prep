import { Star } from 'lucide-react';
import { cn } from '@/lib/utils';
import type { SiteTestimonial } from '@/types';

/**
 * Sunny Crate testimonials: playful sticker cards — white bases with thick
 * brown outlines, hard offset shadows and alternating tilts, like notes
 * pinned to the fridge. Deliberately different from Leaf's card grid.
 */
export default function SunnyTestimonials({ testimonials }: { testimonials: SiteTestimonial[] }) {
    if (testimonials.length === 0) {
        return null;
    }

    return (
        <div className="grid gap-5 sm:grid-cols-2 lg:grid-cols-4 lg:gap-6">
            {testimonials.map((testimonial, index) => (
                <figure
                    key={testimonial.id}
                    className={cn(
                        'flex h-full flex-col rounded-2xl border-2 border-site-text/20 bg-white p-5 shadow-[4px_5px_0_0_rgba(58,36,16,0.14)] transition-transform duration-300',
                        index % 4 === 1 && 'sm:rotate-2',
                        index % 4 === 2 && 'sm:-rotate-2',
                        index % 4 === 3 && 'sm:rotate-1',
                        'hover:rotate-0',
                    )}
                >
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
                                    'size-4',
                                    star < testimonial.rating
                                        ? 'fill-site-accent text-site-accent'
                                        : 'text-site-muted/40',
                                )}
                            />
                        ))}
                    </div>

                    <blockquote className="mt-3 flex-1 text-sm leading-relaxed font-semibold text-site-text">
                        “{testimonial.quote}”
                    </blockquote>

                    <figcaption className="mt-4 flex items-end justify-between gap-2 border-t-2 border-dashed border-site-text/15 pt-3">
                        <div className="min-w-0">
                            <p className="truncate text-sm font-extrabold text-site-text">
                                {testimonial.name}
                            </p>
                            {testimonial.location && (
                                <p className="truncate text-xs font-semibold text-site-muted">
                                    {testimonial.location}
                                </p>
                            )}
                        </div>
                        {testimonial.is_sample && (
                            <span className="shrink-0 -rotate-3 rounded-full border-2 border-dashed border-site-text/40 bg-site-cream px-2 py-0.5 text-[10px] font-extrabold tracking-wider text-site-text uppercase">
                                Sample
                            </span>
                        )}
                    </figcaption>
                </figure>
            ))}
        </div>
    );
}
