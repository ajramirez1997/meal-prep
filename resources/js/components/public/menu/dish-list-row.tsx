import { Link } from '@inertiajs/react';
import DishImage from '@/components/public/dish-image';
import {
    DishMacroChips,
    DishTagChips,
} from '@/components/public/menu/dish-chips';
import type { MenuDish } from '@/components/public/menu/types';
import { useSite } from '@/hooks/use-site';
import { cn } from '@/lib/utils';

/**
 * Horizontal list row for the dish catalog: circular photo on the left,
 * details on the right. The whole row is one link, keyboard accessible.
 */
export default function DishListRow({
    dish,
    className,
}: {
    dish: MenuDish;
    className?: string;
}) {
    const site = useSite();

    return (
        <Link
            href={`/${site.path}/dishes/${dish.slug}`}
            className={cn(
                'group flex gap-3 rounded-2xl bg-site-surface p-3 shadow-sm transition-shadow hover:shadow-md focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-site-accent md:gap-4',
                className,
            )}
        >
            <DishImage
                dish={dish}
                shape="circle"
                className="size-20 shrink-0 md:size-24"
            />

            <div className="flex min-w-0 flex-1 flex-col">
                <div className="flex items-start justify-between gap-2">
                    <h3 className="text-sm leading-snug font-bold text-site-text md:text-base">
                        {dish.name}
                    </h3>
                    <p className="shrink-0 text-sm font-extrabold text-site-accent md:text-base">
                        {dish.price}
                    </p>
                </div>

                <p className="mt-1 line-clamp-2 text-xs leading-relaxed text-site-muted md:text-sm">
                    {dish.description}
                </p>

                <div className="mt-auto flex flex-wrap items-center gap-1.5 pt-1.5">
                    <DishTagChips dish={dish} />
                    <DishMacroChips dish={dish} />
                </div>
            </div>
        </Link>
    );
}
