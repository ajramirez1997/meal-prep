import { Megaphone } from 'lucide-react';
import type { SitePromotion } from '@/types';

/**
 * Top announcement bar for the active promotion. Hidden cleanly when no
 * promotion is running.
 */
export default function PromoBar({ promotion }: { promotion: SitePromotion }) {
    return (
        <aside
            aria-label="Current promotion"
            className="bg-site-accent text-site-on-accent"
        >
            <div className="mx-auto flex w-full max-w-6xl items-center justify-center gap-2 px-4 py-2 text-center sm:gap-3 sm:px-6">
                <Megaphone className="size-4 shrink-0" aria-hidden="true" />
                <p className="text-xs leading-snug font-semibold sm:text-sm">
                    {promotion.title}
                    <span
                        className="mx-2 hidden opacity-50 sm:inline"
                        aria-hidden="true"
                    >
                        |
                    </span>
                    <span className="block font-normal opacity-90 sm:inline">
                        {promotion.description}
                    </span>
                </p>
            </div>
        </aside>
    );
}
