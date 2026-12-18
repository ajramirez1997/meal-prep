import { Link } from '@inertiajs/react';
import DishImage from '@/components/public/dish-image';
import {
    DishMacroChips,
    DishTagChips,
} from '@/components/public/menu/dish-chips';
import type { MenuDish } from '@/components/public/menu/types';
import { useSite } from '@/hooks/use-site';
import { cn } from '@/lib/utils';

type DishCardProps = {
    dish: MenuDish;
    /** Above-the-fold position loads eagerly; everything else is lazy. */
    eager?: boolean;
    className?: string;
};

/**
 * Grid card for the dish catalog: uniform circular photo, name, price,
 * category chip, diet badges, macro chips and a "View details" cue. The
 * whole card is one link, so it is keyboard accessible as-is.
 */
export default function DishCard({ dish, eager = false, className }: DishCardProps) {
    const site = useSite();

    return (
        <Link
            href={`/${site.path}/dishes/${dish.slug}`}
            className={cn(
                'group flex h-full flex-col rounded-2xl bg-site-surface p-3 shadow-sm transition-shadow hover:shadow-md focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-site-accent md:p-4',
                className,
            )}
        >
            <DishImage
                dish={dish}
                shape="circle"
                eager={eager}
                className="aspect-square w-full"
            />

            <div className="mt-3 flex flex-1 flex-col gap-1.5">
                <div className="flex items-start justify-between gap-2">
                    <h3 className="text-sm leading-snug font-bold text-site-text md:text-base">
                        {dish.name}
                    </h3>
                    <p className="shrink-0 text-sm font-extrabold text-site-accent">
                        {dish.price}
                    </p>
                </div>

                <div className="flex flex-wrap items-center gap-1.5">
                    <DishTagChips dish={dish} />
                </div>

                <p className="line-clamp-2 text-xs leading-relaxed text-site-muted md:text-sm">
                    {dish.description}
                </p>

                <div className="mt-auto flex flex-wrap items-center gap-1.5 pt-1">
                    <DishMacroChips dish={dish} />
                </div>

                <span className="mt-1 text-xs font-semibold text-site-muted transition-colors group-hover:text-site-accent group-hover:underline">
                    View details
                </span>
            </div>
        </Link>
    );
}
