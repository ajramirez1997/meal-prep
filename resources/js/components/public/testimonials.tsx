import LeafTestimonials from '@/components/public/testimonials/leaf-testimonials';
import OnyxTestimonials from '@/components/public/testimonials/onyx-testimonials';
import SunnyTestimonials from '@/components/public/testimonials/sunny-testimonials';
import SectionHeading from '@/components/public/section-heading';
import { useSite } from '@/hooks/use-site';
import type { SiteTestimonial } from '@/types';

type TestimonialsProps = {
    testimonials: SiteTestimonial[];
};

/**
 * Sample-labeled testimonials, styled uniquely per storefront: Leaf keeps
 * the approved airy card grid, Onyx uses an editorial pull-quote layout,
 * Sunny uses playful sticker cards. Every variant keeps the visible
 * "Sample" badge so invented reviews are never presented as real.
 */
export default function Testimonials({ testimonials }: TestimonialsProps) {
    const site = useSite();

    if (testimonials.length === 0) {
        return null;
    }

    return (
        <section aria-labelledby="testimonials-heading" className="py-14 md:py-20">
            <div className="mx-auto w-full max-w-6xl px-4 sm:px-6">
                <SectionHeading
                    id="testimonials-heading"
                    pre="What our"
                    pill="customers"
                    post="say"
                    subtitle="Feedback from meal prep customers across Cavite."
                />

                <div className="mt-10 md:mt-12">
                    {site.key === 'onyx' ? (
                        <OnyxTestimonials testimonials={testimonials} />
                    ) : site.key === 'sunny' ? (
                        <SunnyTestimonials testimonials={testimonials} />
                    ) : (
                        <LeafTestimonials testimonials={testimonials} />
                    )}
                </div>
            </div>
        </section>
    );
}
