import { Bike, ClipboardList, Clock, Timer, UtensilsCrossed, Wallet } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import SectionHeading from '@/components/public/section-heading';
import { formatCutoffTime } from '@/lib/format';
import type { SiteBusinessHours } from '@/types';

type Step = {
    icon: LucideIcon;
    title: string;
    description: string;
};

const steps: Step[] = [
    {
        icon: UtensilsCrossed,
        title: 'Choose food or a plan',
        description: 'Browse the menu or pick a calorie plan that fits your day.',
    },
    {
        icon: ClipboardList,
        title: 'Fill in your details',
        description: 'Tell us where and when to deliver, plus any allergies.',
    },
    {
        icon: Wallet,
        title: 'Confirm and pay',
        description: 'Check your order, then pay by GCash, bank transfer or COD.',
    },
    {
        icon: Bike,
        title: 'We deliver',
        description: 'Meals arrive fresh in your chosen delivery window.',
    },
];

/**
 * Ref 4 style "how it works": four equal step cards, then a line with the
 * delivery method, cut-off time and delivery windows from the settings.
 */
export default function HowItWorks({ businessHours }: { businessHours: SiteBusinessHours }) {
    return (
        <section aria-labelledby="how-it-works-heading" className="py-14 md:py-20">
            <div className="mx-auto w-full max-w-6xl px-4 sm:px-6">
                <SectionHeading
                    id="how-it-works-heading"
                    pre="How"
                    pill="ordering"
                    post="works"
                    subtitle="Four easy steps from craving to doorstep."
                />

                <ol className="mt-10 grid grid-cols-2 gap-4 md:mt-12 lg:grid-cols-4 lg:gap-6">
                    {steps.map((step, index) => {
                        const Icon = step.icon;

                        return (
                            <li
                                key={step.title}
                                className="flex flex-col items-center rounded-2xl bg-site-surface p-5 text-center shadow-sm md:p-6"
                            >
                                <span className="flex size-12 items-center justify-center rounded-full bg-site-accent/12 text-site-accent">
                                    <Icon className="size-6" aria-hidden="true" />
                                </span>
                                <p className="mt-3 text-[11px] font-bold tracking-[0.2em] text-site-muted uppercase">
                                    Step {index + 1}
                                </p>
                                <h3 className="mt-1 text-sm leading-snug font-bold text-site-text md:text-base">
                                    {step.title}
                                </h3>
                                <p className="mt-1.5 text-xs leading-relaxed text-site-muted md:text-sm">
                                    {step.description}
                                </p>
                            </li>
                        );
                    })}
                </ol>

                <div className="mt-8 flex flex-wrap items-center justify-center gap-x-6 gap-y-3 text-sm text-site-muted md:mt-10">
                    <span className="inline-flex items-center gap-2">
                        <Bike className="size-4 text-site-accent" aria-hidden="true" />
                        Delivered by Lalamove couriers
                    </span>
                    <span className="inline-flex items-center gap-2">
                        <Timer className="size-4 text-site-accent" aria-hidden="true" />
                        Order by {formatCutoffTime(businessHours.cutoff_time)} for next-day delivery
                    </span>
                    <span className="inline-flex items-center gap-2">
                        <Clock className="size-4 text-site-accent" aria-hidden="true" />
                        Windows: {businessHours.delivery_window_options.join(' · ')}
                    </span>
                </div>
            </div>
        </section>
    );
}
